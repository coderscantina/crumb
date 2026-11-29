/**
 * Builds the runtime into dist/:
 *   loader.js              the loader. A published project file is `self.crumbConfig=<config JSON>;` followed by it.
 *   crumb-ui.<hash>.js     the UI chunk. Publishing copies it next to the project files; the loader loads it from there.
 *   crumb-tcf.<hash>.js    the TCF layers, copied and loaded the same way with the banner, on TCF projects only.
 *   crumb-cookies.<hash>.js  the cookie information for privacy policy pages, copied the same way and loaded only
 *                          on pages with a data-crumb-cookies element.
 *   tcf-core.js            the TCF core: the CMP API, the TC string and Consent Mode's ad signals. A TCF project's
 *                          file has it between the config and the loader, so no request is needed for it.
 *   experiment.js          a banner experiment's variant pick (decision 0024), inlined before the loader into the
 *                          file of a project that runs one.
 *   uet.js                 Microsoft UET Consent Mode, inlined after the loader into the file of a project with
 *                          UET services.
 *   manifest.json          the file names, for the publisher. `tcfStub` names the file a TCF project's file gets
 *                          before the loader, which is the core, and `tcf` the file published beside it.
 */
import { mkdir, rm } from "node:fs/promises";
import type { Config } from "../src/contract.ts";

const at = (path: string) => new URL(`../${path}`, import.meta.url).pathname;

export interface Build {
  loader: string;
  ui: { file: string; code: string };
  tcf: { file: string; code: string };
  cookies: { file: string; code: string };
  /** The TCF core, inlined into a TCF project's file. */
  core: string;
  /** Inlined into the file of a project that runs a banner experiment. */
  experiment: string;
  /** Inlined into the file of a project with Microsoft UET services. */
  uet: string;
}

export async function build(): Promise<Build> {
  const tokens = await minifyCss("src/ui/tokens.css");
  // The first, anonymous cascade layer: custom CSS cannot override an important declaration in it (see guard.css).
  const bannerCss = `@layer{${important(tokens + (await minifyCss("src/ui/guard.css")))}}${await minifyCss("src/ui/banner.css")}`;
  const placeholderCss =
    tokens.replaceAll(':host(:not([data-palette="fixed"]))', ':root:not([data-palette="fixed"])').replaceAll(":host", ":root") +
    (await minifyCss("src/ui/placeholder.css"));

  const ui = await bundle("src/ui/index.ts", {
    __BANNER_CSS__: JSON.stringify(bannerCss),
    __PLACEHOLDER_CSS__: JSON.stringify(placeholderCss),
  });
  // A cascade layer of its own, before the banner's first one (see tcf.css).
  const tcf = await bundle("src/tcf/ui.ts", { __TCF_CSS__: JSON.stringify(`@layer{${important(await minifyCss("src/tcf/tcf.css"))}}`) });
  const cookies = await bundle("src/cookies/index.ts", { __COOKIES_CSS__: JSON.stringify(tokens + (await minifyCss("src/cookies/cookies.css"))) });
  const file = hashed("crumb-ui", ui);
  const tcfFile = hashed("crumb-tcf", tcf);
  const cookiesFile = hashed("crumb-cookies", cookies);
  const loader = await bundle("src/loader.ts", {
    __UI_FILE__: JSON.stringify(file),
    __TCF_FILE__: JSON.stringify(tcfFile),
    __COOKIES_FILE__: JSON.stringify(cookiesFile),
  });
  return {
    loader,
    ui: { file, code: ui },
    tcf: { file: tcfFile, code: tcf },
    cookies: { file: cookiesFile, code: cookies },
    core: await bundle("src/tcf/index.ts", {}),
    experiment: await bundle("src/experiment.ts", {}),
    uet: await bundle("src/uet.ts", {}),
  };
}

/**
 * The versioned project file the control plane publishes: the config inlined before the loader, between them the
 * TCF core on TCF projects and the experiment code during a banner experiment, and the UET code after the loader on
 * projects with UET services.
 */
export function projectFile(config: Config, { loader, core, experiment, uet }: Pick<Build, "loader" | "core" | "experiment" | "uet">): string {
  const before = [config.tcf && core, config.experiment && experiment].filter(Boolean).join("\n");
  return `self.crumbConfig=${JSON.stringify(config)};\n${before && `${before}\n`}${loader}${config.uet ? `\n${uet}` : ""}`;
}

function hashed(name: string, code: string): string {
  return `${name}.${new Bun.CryptoHasher("sha256").update(code).digest("hex").slice(0, 10)}.js`;
}

async function bundle(entry: string, define: Record<string, string>): Promise<string> {
  const result = await Bun.build({ entrypoints: [at(entry)], target: "browser", format: "iife", minify: true, define });
  if (!result.success) throw new AggregateError(result.logs, `building ${entry} failed`);
  const [output] = result.outputs;
  if (!output) throw new Error(`building ${entry} produced nothing`);
  return (await output.text()).trim();
}

/** Makes every declaration of minified CSS important. Declarations end at `;` or `}`, selectors at `{`. */
function important(css: string): string {
  return css.replace(/([^{};]+:[^{};]+)(?=[;}])/g, "$1!important");
}

async function minifyCss(entry: string): Promise<string> {
  const result = await Bun.build({ entrypoints: [at(entry)], minify: true });
  if (!result.success) throw new AggregateError(result.logs, `building ${entry} failed`);
  const [output] = result.outputs;
  if (!output) throw new Error(`building ${entry} produced nothing`);
  return (await output.text()).replace(/\/\*[^]*?\*\//g, "").trim();
}

if (import.meta.main) {
  const { loader, ui, tcf, cookies, core, experiment, uet } = await build();
  await rm(at("dist"), { recursive: true, force: true });
  await mkdir(at("dist"));
  await Bun.write(at("dist/loader.js"), loader);
  await Bun.write(at(`dist/${ui.file}`), ui.code);
  await Bun.write(at(`dist/${tcf.file}`), tcf.code);
  await Bun.write(at(`dist/${cookies.file}`), cookies.code);
  await Bun.write(at("dist/tcf-core.js"), core);
  await Bun.write(at("dist/experiment.js"), experiment);
  await Bun.write(at("dist/uet.js"), uet);
  const manifest = { loader: "loader.js", ui: ui.file, tcf: tcf.file, cookies: cookies.file, tcfStub: "tcf-core.js", experiment: "experiment.js", uet: "uet.js" };
  await Bun.write(at("dist/manifest.json"), `${JSON.stringify(manifest, null, 2)}\n`);
  const gz = (code: string) => Bun.gzipSync(code, { level: 9 }).length;
  console.log(`loader.js ${loader.length} B, ${gz(loader)} B gzipped`);
  console.log(`${ui.file} ${ui.code.length} B, ${gz(ui.code)} B gzipped`);
  console.log(`${tcf.file} ${tcf.code.length} B, ${gz(tcf.code)} B gzipped`);
  console.log(`${cookies.file} ${cookies.code.length} B, ${gz(cookies.code)} B gzipped`);
  console.log(`tcf-core.js ${core.length} B, ${gz(core)} B gzipped`);
  console.log(`experiment.js ${experiment.length} B, ${gz(experiment)} B gzipped`);
  console.log(`uet.js ${uet.length} B, ${gz(uet)} B gzipped`);
}
