/**
 * Builds the runtime into dist/:
 *   loader.js              the loader. A published project file is `self.crumbConfig=<config JSON>;` followed by it.
 *   loader-opt-in.js       the same for a project that is opt-in in every region, without the code for modes per region and GPC.
 *   loader-tcf.js          the same for a TCF project, also without it, and the only one with the code for TCF.
 *   crumb-ui.<hash>.js     the UI chunk. Publishing copies it next to the project files; the loader loads it from there.
 *   crumb-tcf.<hash>.js    the TCF layers, copied and loaded the same way with the banner, on TCF projects only.
 *   crumb-cookies.<hash>.js  the cookie information for privacy policy pages, copied the same way and loaded only
 *                          on pages with a data-crumb-cookies element.
 *   crumb-button.<hash>.js  the settings button, copied the same way and loaded only for visitors who chose, on
 *                          projects with one.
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
import { transform } from "esbuild";
import { minify } from "terser";
import type { Config } from "../src/contract.ts";

const at = (path: string) => new URL(`../${path}`, import.meta.url).pathname;

export interface Build {
  loaders: Record<"regions" | "optIn" | "tcf", string>;
  ui: { file: string; code: string };
  tcf: { file: string; code: string };
  cookies: { file: string; code: string };
  button: { file: string; code: string };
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
  // The tokens are the start of that layer, which the UI chunk puts into a placeholder's page too.
  const bannerCss = `${important(await minifyCss("src/ui/guard.css"))}}${await minifyCss("src/ui/banner.css")}`;

  const ui = await bundle("src/ui/index.ts", {
    __TOKENS_CSS__: JSON.stringify(`@layer{${important(tokens)}`),
    __BANNER_CSS__: JSON.stringify(bannerCss),
    __PLACEHOLDER_CSS__: JSON.stringify(await minifyCss("src/ui/placeholder.css")),
  });
  // A cascade layer of its own, before the banner's first one (see tcf.css).
  const tcf = await bundle("src/tcf/ui.ts", { __TCF_CSS__: JSON.stringify(`@layer{${important(await minifyCss("src/tcf/tcf.css"))}}`) });
  const cookies = await bundle("src/cookies/index.ts", { __COOKIES_CSS__: JSON.stringify(tokens + (await minifyCss("src/cookies/cookies.css"))) });
  const button = await bundle("src/button.ts", {
    __BUTTON_CSS__: JSON.stringify(`${important(`${tokens}:host{all:initial}`)}}${await minifyCss("src/ui/button.css")}`),
  });
  const file = hashed("crumb-ui", ui);
  const tcfFile = hashed("crumb-tcf", tcf);
  const cookiesFile = hashed("crumb-cookies", cookies);
  const buttonFile = hashed("crumb-button", button);
  const loader = (regions: boolean, tcf: boolean): Promise<string> =>
    bundle("src/loader.ts", {
      __UI_FILE__: JSON.stringify(file),
      __TCF_FILE__: JSON.stringify(tcfFile),
      __COOKIES_FILE__: JSON.stringify(cookiesFile),
      __BUTTON_FILE__: JSON.stringify(buttonFile),
      __REGIONS__: `${regions}`,
      __TCF__: `${tcf}`,
    });
  return {
    loaders: { regions: await loader(true, false), optIn: await loader(false, false), tcf: await loader(false, true) },
    ui: { file, code: ui },
    tcf: { file: tcfFile, code: tcf },
    cookies: { file: cookiesFile, code: cookies },
    core: await bundle("src/tcf/index.ts", {}),
    experiment: await bundle("src/experiment.ts", {}),
    button: { file: buttonFile, code: button },
    uet: await bundle("src/uet.ts", {}),
  };
}

/** The loader a project's file carries. The control plane picks the same one (app/Support/RuntimeBuild.php). */
export function loaderFor({ tcf, policy }: Config): keyof Build["loaders"] {
  return tcf ? "tcf" : [policy.default, ...Object.values(policy.regions)].includes("opt-out") ? "regions" : "optIn";
}

/**
 * The versioned project file the control plane publishes: the config inlined before the loader, between them the
 * TCF core on TCF projects and the experiment code during a banner experiment, and the UET code after the loader on
 * projects with UET services.
 */
export function projectFile(config: Config, { loaders, core, experiment, uet }: Pick<Build, "loaders" | "core" | "experiment" | "uet">): string {
  const loader = loaders[loaderFor(config)];
  const before = [config.tcf && core, config.experiment && experiment].filter(Boolean).join("\n");
  return `self.crumbConfig=${JSON.stringify(config)};\n${before && `${before}\n`}${loader}${config.uet ? `\n${uet}` : ""}`;
}

function hashed(name: string, code: string): string {
  return `${name}.${new Bun.CryptoHasher("sha256").update(code).digest("hex").slice(0, 10)}.js`;
}

/** The CSS uses :has(), which Firefox has since 121, so nothing older needs prefixes or fallbacks. */
const CSS_TARGET = ["chrome111", "firefox121", "safari16.4"];

/**
 * Bun bundles, Terser minifies: it inlines functions used once and folds more, 2 to 5 % gzipped. The code ends with a
 * semicolon, which a project file needs where the core, the loader and the rest follow each other.
 */
async function bundle(entry: string, define: Record<string, string>): Promise<string> {
  const result = await Bun.build({ entrypoints: [at(entry)], target: "browser", format: "iife", minify: { syntax: true }, define });
  if (!result.success) throw new AggregateError(result.logs, `building ${entry} failed`);
  const [output] = result.outputs;
  if (!output) throw new Error(`building ${entry} produced nothing`);
  const { code } = await minify(await output.text(), { ecma: 2020, compress: { ecma: 2020, passes: 4, hoist_funs: true, unsafe_arrows: true, unsafe_methods: true }, format: { ecma: 2020, wrap_func_args: false } });
  if (!code) throw new Error(`minifying ${entry} produced nothing`);
  return code;
}

/** Makes every declaration of minified CSS important. Declarations end at `;` or `}`, selectors at `{`. */
function important(css: string): string {
  return css.replace(/([^{};]+:[^{};]+)(?=[;}])/g, "$1!important");
}

/** esbuild keeps every value as written. Bun's CSS minifier rounds the z-indexes and rewrites selectors. The spaces it leaves are not needed. */
async function minifyCss(entry: string): Promise<string> {
  const { code } = await transform(await Bun.file(at(entry)).text(), { loader: "css", minify: true, target: CSS_TARGET });
  return code.trim().replace(/ ([*/]) |(:) |(\)) (?=[\d(])/g, "$1$2$3");
}

if (import.meta.main) {
  const { loaders, ui, tcf, cookies, core, experiment, button, uet } = await build();
  await rm(at("dist"), { recursive: true, force: true });
  await mkdir(at("dist"));
  await Bun.write(at("dist/loader.js"), loaders.regions);
  await Bun.write(at("dist/loader-opt-in.js"), loaders.optIn);
  await Bun.write(at("dist/loader-tcf.js"), loaders.tcf);
  await Bun.write(at(`dist/${ui.file}`), ui.code);
  await Bun.write(at(`dist/${tcf.file}`), tcf.code);
  await Bun.write(at(`dist/${cookies.file}`), cookies.code);
  await Bun.write(at("dist/tcf-core.js"), core);
  await Bun.write(at("dist/experiment.js"), experiment);
  await Bun.write(at(`dist/${button.file}`), button.code);
  await Bun.write(at("dist/uet.js"), uet);
  const manifest = { loader: "loader.js", loaderOptIn: "loader-opt-in.js", loaderTcf: "loader-tcf.js", ui: ui.file, tcf: tcf.file, cookies: cookies.file, tcfStub: "tcf-core.js", experiment: "experiment.js", button: button.file, uet: "uet.js" };
  await Bun.write(at("dist/manifest.json"), `${JSON.stringify(manifest, null, 2)}\n`);
  const gz = (code: string) => Bun.gzipSync(code, { level: 9 }).length;
  for (const [name, code] of Object.entries(loaders)) console.log(`loader (${name}) ${code.length} B, ${gz(code)} B gzipped`);
  console.log(`${ui.file} ${ui.code.length} B, ${gz(ui.code)} B gzipped`);
  console.log(`${tcf.file} ${tcf.code.length} B, ${gz(tcf.code)} B gzipped`);
  console.log(`${cookies.file} ${cookies.code.length} B, ${gz(cookies.code)} B gzipped`);
  console.log(`tcf-core.js ${core.length} B, ${gz(core)} B gzipped`);
  console.log(`experiment.js ${experiment.length} B, ${gz(experiment)} B gzipped`);
  console.log(`${button.file} ${button.code.length} B, ${gz(button.code)} B gzipped`);
  console.log(`uet.js ${uet.length} B, ${gz(uet)} B gzipped`);
}
