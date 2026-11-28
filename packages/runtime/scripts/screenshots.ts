/**
 * Screenshots every banner layout, the settings layer, the opt-out notice and a click-to-load placeholder,
 * in light and dark, at 360 and 1280 px wide, into evidence/m03/. With `--tcf`, the TCF layers on the TCF
 * fixture instead, into evidence/m07/. With `--presets`, the theme editor's three looks in every layout, into
 * evidence/release/presets/. With `--embed`, the cookie information of a privacy policy page in the three looks, into
 * evidence/ux/embed/.
 */
import { mkdir } from "node:fs/promises";
import { chromium, type Page } from "playwright";
import type { Config } from "../src/contract.ts";
import { serve } from "../test/browser/harness.ts";

const tcf = process.argv.includes("--tcf");
const presets = process.argv.includes("--presets");
const embed = process.argv.includes("--embed");
const out = new URL(`../../../evidence/${tcf ? "m07" : presets ? "release/presets" : embed ? "ux/embed" : "m03"}/`, import.meta.url).pathname;
const widths = { 360: 740, 1280: 800 } as const;
type Theme = Config["theme"];

type Shot = { name: string; url: string; theme?: Partial<Theme>; region?: string; act?: (page: Page) => Promise<unknown>; fullPage?: boolean };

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
/** The tokens of each preset, as resources/js/components/projects/ThemeEditor.vue sets them. */
const looks: Record<string, Theme["tokens"]> = {
  ink: {},
  outline: { buttons: "outline" },
  accent: { primary: "#0f6b5c", dark: { primary: "#63c7b2" } },
};
const presetShots: Shot[] = Object.entries(looks).flatMap(([look, tokens]) =>
  (
    [
      ["bar", "bottom"],
      ["box", "bottom-right"],
      ["modal", "center"],
      ["inline", "center"],
    ] as const
  ).map(([layout, position]) => ({ name: `${look}-${layout}`, url: "http://shop.localhost/", theme: { layout, position, tokens } })),
);
/** The whole privacy policy page after a choice, so the consent ID and its date show. */
const embedShots: Shot[] = Object.entries(looks).map(([look, tokens]) => ({
  name: look,
  url: "http://managed.localhost/privacy",
  theme: { tokens },
  fullPage: true,
  act: async (page) => {
    await page.evaluate(() => (window as unknown as { crumb: { acceptAll(): void } }).crumb.acceptAll());
    await page.locator("[data-crumb-cookies] time").waitFor();
  },
}));
const shots = tcf ? tcfShots : presets ? presetShots : embed ? embedShots : bannerShots;

await mkdir(out, { recursive: true });
const browser = await chromium.launch();
try {
  for (const shot of shots) {
    const server = await serve({
      region: shot.region,
      edit: (config) => (shot.theme ? { ...config, theme: { ...config.theme, tokens: {}, ...shot.theme } } : config),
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
          await page.screenshot({ path: file, fullPage: shot.fullPage });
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
