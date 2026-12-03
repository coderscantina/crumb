import type { Browser, BrowserContextOptions, Page } from "playwright";
import type { Config } from "../../src/contract.ts";
import { type FixtureServer, type FixtureServerOptions, startFixtureServer } from "../../../fixtures/src/index.ts";
import { type Build, build, projectFile } from "../../scripts/build.ts";

let built: Promise<Build> | undefined;

/**
 * The fixture server, publishing the real runtime: the built loader with the config inlined (and the TCF stub on TCF
 * configs), and the UI, TCF, cookie information and settings button chunks beside it.
 * `edit` changes a fixture config before it is published, for layouts and settings no fixture uses.
 */
export async function serve(
  options: Omit<FixtureServerOptions, "publish" | "assets"> & { edit?: (config: Config) => Config } = {},
): Promise<FixtureServer> {
  const runtime = await (built ??= build());
  const { edit = (config) => config, ...serverOptions } = options;
  return startFixtureServer({
    ...serverOptions,
    publish: (config) => projectFile(edit(config), runtime),
    assets: {
      [`/${runtime.ui.file}`]: runtime.ui.code,
      [`/${runtime.tcf.file}`]: runtime.tcf.code,
      [`/${runtime.cookies.file}`]: runtime.cookies.code,
      [`/${runtime.button.file}`]: runtime.button.code,
    },
  });
}

/** A fresh context and page. `gpc` makes the browser send a Global Privacy Control signal. */
export async function open(
  browser: Browser,
  url: string,
  options: BrowserContextOptions & { gpc?: boolean } = {},
): Promise<Page> {
  const { gpc, ...contextOptions } = options;
  const context = await browser.newContext(contextOptions);
  if (gpc) await context.addInitScript(() => Object.defineProperty(Navigator.prototype, "globalPrivacyControl", { get: () => true }));
  const page = await context.newPage();
  page.on("pageerror", (error) => {
    throw error;
  });
  await page.goto(url, { waitUntil: "load" });
  return page;
}

/** The banner's first layer or settings layer, inside its shadow root. */
export const banner = (page: Page) => page.locator("[data-crumb-banner] .layer").first();
