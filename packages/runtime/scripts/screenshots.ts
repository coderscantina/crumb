/**
 * Screenshots every banner layout, the settings layer, the opt-out notice and a click-to-load placeholder,
 * in light and dark, at 360 and 1280 px wide, into evidence/m03/. With `--tcf`, the TCF layers on the TCF
 * fixture instead, into evidence/m07/.
 */
import { mkdir } from "node:fs/promises";
import { chromium, type Page } from "playwright";
import type { Config } from "../src/contract.ts";
import { serve } from "../test/browser/harness.ts";

const tcf = process.argv.includes("--tcf");
const out = new URL(`../../../evidence/${tcf ? "m07" : "m03"}/`, import.meta.url).pathname;
const widths = { 360: 740, 1280: 800 } as const;
type Theme = Config["theme"];

type Shot = { name: string; url: string; theme?: Partial<Theme>; region?: string; act?: (page: Page) => Promise<unknown> };

/** Opens the settings layer through the first layer's vendor link, and the first `details` under `selector`. */
const tcfSettings = (selector: string) => async (page: Page) => {
  await page.locator("[data-crumb-banner] .tcf .link").click();
  await page.locator(`[data-crumb-banner] ${selector}`).first().evaluate((details) => ((details as HTMLDetailsElement).open = true));
  await page.locator(`[data-crumb-banner] ${selector}`).first().scrollIntoViewIfNeeded();
};

const tcfShots: Shot[] = [
  { name: "tcf-modal", url: "http://blog-tcf.localhost/", theme: { layout: "modal", position: "center" } },
  { name: "tcf-box", url: "http://blog-tcf.localhost/", theme: { layout: "box", position: "bottom-right" } },
  { name: "tcf-bar", url: "http://blog-tcf.localhost/", theme: { layout: "bar", position: "bottom" } },
  { name: "tcf-purposes", url: "http://blog-tcf.localhost/", theme: { layout: "modal", position: "center" }, act: tcfSettings(".tcf details") },
  { name: "tcf-vendors", url: "http://blog-tcf.localhost/", theme: { layout: "modal", position: "center" }, act: tcfSettings("#crumb-tcf-vendors + ul details") },
];

const bannerShots: Shot[] = [
  { name: "bar", url: "http://shop.localhost/", theme: { layout: "bar", position: "bottom" } },
  { name: "bar-top", url: "http://shop.localhost/", theme: { layout: "bar", position: "top" } },
  { name: "box", url: "http://shop.localhost/", theme: { layout: "box", position: "bottom-right" } },
  { name: "modal", url: "http://shop.localhost/", theme: { layout: "modal", position: "center" } },
  { name: "inline", url: "http://shop.localhost/", theme: { layout: "inline", position: "center" } },
  {
    name: "settings",
    url: "http://shop.localhost/",
    theme: { layout: "box", position: "bottom-right" },
    act: async (page) => {
      await page.evaluate(() => (window as unknown as { crumb: { open(): void } }).crumb.open());
      await page.locator("[data-crumb-banner] details").first().evaluate((details) => ((details as HTMLDetailsElement).open = true));
    },
  },
  { name: "opt-out-notice", url: "http://blog.localhost/", region: "US-CA" },
  { name: "placeholder", url: "http://blog.localhost/post", act: (page) => page.evaluate(() => (window as unknown as { crumb: { rejectAll(): void } }).crumb.rejectAll()) },
];
const shots = tcf ? tcfShots : bannerShots;

await mkdir(out, { recursive: true });
const browser = await chromium.launch();
try {
  for (const shot of shots) {
    const server = await serve({
      region: shot.region,
      edit: (config) => (shot.theme ? { ...config, theme: { ...config.theme, ...shot.theme, tokens: {} } } : config),
    });
    try {
      for (const [width, height] of Object.entries(widths)) {
        for (const colorScheme of ["light", "dark"] as const) {
          const context = await browser.newContext({ viewport: { width: Number(width), height }, colorScheme, reducedMotion: "reduce" });
          const page = await context.newPage();
          await page.goto(server.url(shot.url), { waitUntil: "load" });
          await page.locator("[data-crumb-banner] .layer, iframe[srcdoc]").first().waitFor();
          await shot.act?.(page);
          await page.waitForTimeout(300);
          const file = `${out}${shot.name}-${width}-${colorScheme}.png`;
          await page.screenshot({ path: file });
          console.log(file.slice(out.length));
          await context.close();
        }
      }
    } finally {
      await server.stop();
    }
  }
} finally {
  await browser.close();
}
