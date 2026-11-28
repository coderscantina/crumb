/**
 * Builds the runtime into dist/:
 *   loader.js              the loader. A published project file is `self.crumbConfig=<config JSON>;` followed by it.
 *   crumb-ui.<hash>.js     the UI chunk. Publishing copies it next to the project files; the loader loads it from there.
 *   crumb-tcf.<hash>.js    the TCF module, copied and loaded the same way, on TCF projects only.
 *   crumb-cookies.<hash>.js  the cookie information for privacy policy pages, copied the same way and loaded only
 *                          on pages with a data-crumb-cookies element.
 *   tcf-stub.js            the __tcfapi stub. A TCF project's file has it between the config and the loader.
 *   manifest.json          the file names, for the publisher.
 */
import { mkdir, rm } from "node:fs/promises";
import type { Config } from "../src/contract.ts";

const at = (path: string) => new URL(`../${path}`, import.meta.url).pathname;

export interface Build {
  loader: string;
  ui: { file: string; code: string };
  tcf: { file: string; code: string };
  cookies: { file: string; code: string };
  stub: string;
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
  const tcf = await bundle("src/tcf/index.ts", { __TCF_CSS__: JSON.stringify(await minifyCss("src/tcf/tcf.css")) });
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
    stub: await bundle("src/tcf/stub.ts", {}),
  };
}

/** The versioned project file the control plane publishes: the config inlined before the loader, and on TCF projects the stub between them. */
export function projectFile(config: Config, { loader, stub }: Pick<Build, "loader" | "stub">): string {
  return `self.crumbConfig=${JSON.stringify(config)};\n${config.tcf ? `${stub}\n` : ""}${loader}`;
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
  const { loader, ui, tcf, cookies, stub } = await build();
  await rm(at("dist"), { recursive: true, force: true });
  await mkdir(at("dist"));
  await Bun.write(at("dist/loader.js"), loader);
  await Bun.write(at(`dist/${ui.file}`), ui.code);
  await Bun.write(at(`dist/${tcf.file}`), tcf.code);
  await Bun.write(at(`dist/${cookies.file}`), cookies.code);
  await Bun.write(at("dist/tcf-stub.js"), stub);
  const manifest = { loader: "loader.js", ui: ui.file, tcf: tcf.file, cookies: cookies.file, tcfStub: "tcf-stub.js" };
  await Bun.write(at("dist/manifest.json"), `${JSON.stringify(manifest, null, 2)}\n`);
  const gz = (code: string) => Bun.gzipSync(code, { level: 9 }).length;
  console.log(`loader.js ${loader.length} B, ${gz(loader)} B gzipped`);
  console.log(`${ui.file} ${ui.code.length} B, ${gz(ui.code)} B gzipped`);
  console.log(`${tcf.file} ${tcf.code.length} B, ${gz(tcf.code)} B gzipped`);
  console.log(`${cookies.file} ${cookies.code.length} B, ${gz(cookies.code)} B gzipped`);
  console.log(`tcf-stub.js ${stub.length} B, ${gz(stub)} B gzipped`);
}
