/**
 * Screenshots every banner layout, the settings layer, the opt-out notice and a click-to-load placeholder,
 * in light and dark, at 360 and 1280 px wide, into evidence/m03/.
 */
import { mkdir } from "node:fs/promises";
import { chromium, type Page } from "playwright";
import type { Config } from "../src/contract.ts";
import { serve } from "../test/browser/harness.ts";

const out = new URL("../../../evidence/m03/", import.meta.url).pathname;
const widths = { 360: 740, 1280: 800 } as const;
type Theme = Config["theme"];

const shots: { name: string; url: string; theme?: Partial<Theme>; region?: string; act?: (page: Page) => Promise<unknown> }[] = [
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
