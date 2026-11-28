/**
 * Builds the runtime into dist/:
 *   loader.js              the loader. A published project file is `self.crumbConfig=<config JSON>;` followed by it.
 *   crumb-ui.<hash>.js     the UI chunk. Publishing copies it next to the project files; the loader loads it from there.
 *   manifest.json          both file names, for the publisher.
 */
import { mkdir, rm } from "node:fs/promises";
import type { Config } from "../src/contract.ts";

const at = (path: string) => new URL(`../${path}`, import.meta.url).pathname;

export interface Build {
  loader: string;
  ui: { file: string; code: string };
}

export async function build(): Promise<Build> {
  const tokens = await minifyCss("src/ui/tokens.css");
  const bannerCss = tokens + (await minifyCss("src/ui/banner.css"));
  const placeholderCss =
    tokens.replaceAll(':host(:not([data-palette="fixed"]))', ':root:not([data-palette="fixed"])').replaceAll(":host", ":root") +
    (await minifyCss("src/ui/placeholder.css"));

  const ui = await bundle("src/ui/index.ts", {
    __BANNER_CSS__: JSON.stringify(bannerCss),
    __PLACEHOLDER_CSS__: JSON.stringify(placeholderCss),
  });
  const file = `crumb-ui.${new Bun.CryptoHasher("sha256").update(ui).digest("hex").slice(0, 10)}.js`;
  const loader = await bundle("src/loader.ts", { __UI_FILE__: JSON.stringify(file) });
  return { loader, ui: { file, code: ui } };
}

/** The versioned project file the control plane publishes: the config inlined before the loader. */
export function projectFile(config: Config, loader: string): string {
  return `self.crumbConfig=${JSON.stringify(config)};\n${loader}`;
}

async function bundle(entry: string, define: Record<string, string>): Promise<string> {
  const result = await Bun.build({ entrypoints: [at(entry)], target: "browser", format: "iife", minify: true, define });
  if (!result.success) throw new AggregateError(result.logs, `building ${entry} failed`);
  const [output] = result.outputs;
  if (!output) throw new Error(`building ${entry} produced nothing`);
  return (await output.text()).trim();
}

async function minifyCss(entry: string): Promise<string> {
  const result = await Bun.build({ entrypoints: [at(entry)], minify: true });
  if (!result.success) throw new AggregateError(result.logs, `building ${entry} failed`);
  const [output] = result.outputs;
  if (!output) throw new Error(`building ${entry} produced nothing`);
  return (await output.text()).replace(/\/\*[^]*?\*\//g, "").trim();
}

if (import.meta.main) {
  const { loader, ui } = await build();
  await rm(at("dist"), { recursive: true, force: true });
  await mkdir(at("dist"));
  await Bun.write(at("dist/loader.js"), loader);
  await Bun.write(at(`dist/${ui.file}`), ui.code);
  await Bun.write(at("dist/manifest.json"), `${JSON.stringify({ loader: "loader.js", ui: ui.file }, null, 2)}\n`);
  const gz = (code: string) => Bun.gzipSync(code, { level: 9 }).length;
  console.log(`loader.js ${loader.length} B, ${gz(loader)} B gzipped`);
  console.log(`${ui.file} ${ui.code.length} B, ${gz(ui.code)} B gzipped`);
}
