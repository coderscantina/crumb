/**
 * Screenshots every banner layout, the settings layer, the opt-out notice and a click-to-load placeholder,
 * in light and dark, at 360 and 1280 px wide, into evidence/m03/. With `--tcf`, every TCF layer on the TCF
 * certification fixtures instead, into evidence/compliance/runtime/. With `--presets`, the theme editor's three looks in every layout, into
 * evidence/release/presets/. With `--embed`, the cookie information of a privacy policy page in the three looks, into
 * evidence/ux/embed/. With `--council`, what the council review's first round changed, into evidence/council/runtime/:
 * the settings layer's switches over the hidden first layer in the three looks, the settings button, and the privacy
 * policy page asking above the declaration and showing the choice afterwards. With `--banner`, the layers on a phone at
 * 320 and 360 px in light, dark and forced colours, into evidence/ux/banner/: the settings layer's footer with focus
 * deep in its scrolled body, switches on and off, the TCF first layer, the partner search and crumb's own cookies.
 */
import { mkdir } from "node:fs/promises";
import { chromium, type Page } from "playwright";
import type { Config } from "../src/contract.ts";
import { serve } from "../test/browser/harness.ts";

const tcf = process.argv.includes("--tcf");
const presets = process.argv.includes("--presets");
const embed = process.argv.includes("--embed");
const council = process.argv.includes("--council");
const phone = process.argv.includes("--banner");
const folder = tcf ? "compliance/runtime" : presets ? "release/presets" : embed ? "ux/embed" : council ? "council/runtime" : phone ? "ux/banner" : "m03";
const out = new URL(`../../../evidence/${folder}/`, import.meta.url).pathname;
const widths: Record<number, number> = phone ? { 320: 640, 360: 640 } : { 360: 740, 1280: 800 };
const schemes = phone ? (["light", "dark", "forced"] as const) : (["light", "dark"] as const);
type Theme = Config["theme"];

type Shot = { name: string; url: string; theme?: Partial<Theme>; region?: string; act?: (page: Page) => Promise<unknown>; fullPage?: boolean };

/** Opens the settings layer through one of the first layer's links, then the first `details` under each of `open`, and scrolls to `at`. */
const tcfSettings = (link: RegExp, at: string, ...open: string[]) => async (page: Page) => {
  await page.locator("[data-crumb-banner] .tcf").getByRole("button", { name: link }).click();
  for (const selector of open) {
    await page.locator(`[data-crumb-banner] dialog.settings ${selector}`).first().evaluate((details) => ((details as HTMLDetailsElement).open = true));
  }
  await page.locator(`[data-crumb-banner] dialog.settings ${at}`).first().evaluate((element) => element.scrollIntoView({ block: "start" }));
};

/** Every TCF layer: tcf-google has every disclosure of 0023, tcf-shared-domain the group scope. A TCF project's layout is always modal. */
const ADS = "http://ads-tcf.localhost/";
const tcfShots: Shot[] = [
  { name: "tcf-first", url: ADS, theme: {} },
  { name: "tcf-first-end", url: ADS, theme: {}, act: (page) => page.locator("[data-crumb-banner] .tcf .more").last().scrollIntoViewIfNeeded() },
  { name: "tcf-first-group-scope", url: "http://news.shared.localhost/", theme: {} },
  { name: "tcf-settings", url: ADS, theme: {}, act: tcfSettings(/^Partners/, ".title") },
  { name: "tcf-purposes", url: ADS, theme: {}, act: tcfSettings(/^Partners/, ".tcf h3", ".tcf .category > details", ".tcf .category > details + details") },
  { name: "tcf-legitimate-interest", url: ADS, theme: {}, act: tcfSettings(/^Object/, "[data-tcf=l7]") },
  { name: "tcf-features", url: ADS, theme: {}, act: tcfSettings(/^Partners/, ".tcf h3:nth-of-type(4)", ".tcf h3:nth-of-type(4) + ul details") },
  { name: "tcf-data-categories", url: ADS, theme: {}, act: tcfSettings(/^Partners/, ".tcf h3:nth-of-type(5)", ".tcf h3:nth-of-type(5) + ul details") },
  { name: "tcf-vendors", url: ADS, theme: {}, act: tcfSettings(/^Partners/, "#crumb-tcf-vendors", "#crumb-tcf-vendors + ul li:nth-child(2) details") },
  { name: "tcf-ad-tech-providers", url: ADS, theme: {}, act: tcfSettings(/^Ad partners/, "#crumb-tcf-atps") },
  {
    name: "tcf-settings-button",
    url: ADS,
    theme: {},
    act: async (page) => {
      await page.locator("[data-crumb-banner] .layer").getByRole("button", { name: "Reject all" }).click();
      await page.locator("[data-crumb-button] button").focus();
    },
  },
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
const councilShots: Shot[] = [
  ...Object.entries(looks).map(([look, tokens]) => ({
    name: `settings-${look}`,
    url: "http://shop.localhost/",
    theme: { layout: "box" as const, position: "bottom-right" as const, tokens },
    act: async (page: Page) => {
      await page.locator("[data-crumb-banner] .layer .choose").click();
      await page.locator("dialog.settings").getByRole("switch", { name: "Analytics" }).check();
    },
  })),
  {
    name: "settings-button",
    url: "http://shop.localhost/",
    theme: { settingsButton: "bottom-right" },
    act: async (page) => {
      await page.locator("[data-crumb-banner] .layer").getByRole("button", { name: "Reject all" }).click();
      await page.locator("[data-crumb-button] button").focus();
    },
  },
  { name: "privacy-asking", url: "http://managed.localhost/privacy", act: (page) => page.locator("[data-crumb-cookies] .ask").waitFor() },
  {
    name: "privacy-chosen",
    url: "http://managed.localhost/privacy",
    act: async (page) => {
      await page.locator("[data-crumb-cookies] .ask").getByRole("button", { name: "Reject all" }).click();
      await page.locator("[data-crumb-cookies] time").waitFor();
    },
  },
];
/** Tabs to the `count`th stop of the open settings layer, so the shot shows where focus is after scrolling by keyboard. */
const tabs = (count: number) => async (page: Page) => {
  for (let stop = 0; stop < count; stop++) await page.keyboard.press("Tab");
};
const phoneShots: Shot[] = [
  {
    name: "settings-focus",
    url: "http://shop.localhost/",
    theme: { layout: "box", position: "bottom-right" },
    act: async (page) => {
      await page.locator("[data-crumb-banner] .layer .choose").click();
      const dialog = page.locator("dialog.settings");
      await dialog.locator("details").evaluateAll((all) => all.forEach((details) => ((details as HTMLDetailsElement).open = true)));
      await dialog.getByRole("switch", { name: "Analytics" }).check();
      await tabs(3)(page);
    },
  },
  {
    name: "settings-switches",
    url: "http://shop.localhost/",
    theme: { layout: "box", position: "bottom-right" },
    act: async (page) => {
      await page.locator("[data-crumb-banner] .layer .choose").click();
      await page.locator("dialog.settings").getByRole("switch", { name: "Analytics" }).check();
    },
  },
  { name: "tcf-first", url: ADS, theme: {} },
  {
    name: "tcf-search",
    url: ADS,
    theme: {},
    act: async (page) => {
      await tcfSettings(/^Partners/, "#crumb-tcf-vendors")(page);
      await page.locator("[data-crumb-banner] .tcf .search").fill("trade");
      await page.locator("[data-crumb-banner] .tcf [data-tcf=v21]").check();
    },
  },
  { name: "tcf-switches", url: ADS, theme: {}, act: tcfSettings(/^Object/, "[data-tcf=l7]") },
  {
    name: "privacy-own-cookies",
    url: "http://managed.localhost/privacy",
    fullPage: true,
    act: (page) => page.locator("[data-crumb-cookies] .ask").waitFor(),
  },
];
const shots = tcf ? tcfShots : presets ? presetShots : embed ? embedShots : council ? councilShots : phone ? phoneShots : bannerShots;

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
        for (const scheme of schemes) {
          const colorScheme = scheme === "forced" ? "dark" : scheme;
          const forcedColors = scheme === "forced" ? "active" : "none";
          const context = await browser.newContext({ viewport: { width: Number(width), height }, colorScheme, forcedColors, reducedMotion: "reduce" });
          const page = await context.newPage();
          await page.goto(server.url(shot.url), { waitUntil: "load" });
          await page.locator("[data-crumb-banner] .layer, iframe[srcdoc], [data-crumb-cookies] .consent").first().waitFor();
          await shot.act?.(page);
          await page.waitForTimeout(300);
          const file = `${out}${shot.name}-${width}-${scheme}.png`;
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
