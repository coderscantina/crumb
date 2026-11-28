/** The cookie information a privacy policy page embeds with `<div data-crumb-cookies></div>`. */
import { afterAll, afterEach, beforeAll, describe, expect, test } from "bun:test";
import AxeBuilder from "@axe-core/playwright";
import { type Browser, type BrowserContextOptions, chromium, type Page } from "playwright";
import type { Config } from "../../src/contract.ts";
import type { ConsentState } from "../../src/types.ts";
import type { FixtureServer } from "../../../fixtures/src/index.ts";
import { banner, serve } from "./harness.ts";

const WCAG = ["wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "wcag22aa"];
/** The theme editor's three presets. */
const presets: Record<string, Config["theme"]["tokens"]> = {
  ink: {},
  outline: { buttons: "outline" },
  accent: { primary: "#0f6b5c", dark: { primary: "#63c7b2" } },
};

let browser: Browser;
const servers: FixtureServer[] = [];
const pages: Page[] = [];

beforeAll(async () => {
  browser = await chromium.launch();
});

afterEach(async () => {
  await Promise.all(pages.splice(0).map((page) => page.context().close()));
  await Promise.all(servers.splice(0).map((server) => server.stop()));
});

afterAll(() => browser.close());

/** Opens a page of the managed fixture site. `lang` sets the page's language, which picks the locale. */
async function visit(path: string, options: BrowserContextOptions & { tokens?: Config["theme"]["tokens"]; lang?: string } = {}): Promise<Page> {
  const { tokens, lang, ...contextOptions } = options;
  const server = await serve({ edit: (config) => (tokens ? { ...config, theme: { ...config.theme, tokens } } : config) });
  servers.push(server);
  const context = await browser.newContext(contextOptions);
  const page = await context.newPage();
  pages.push(page);
  page.on("pageerror", (error) => {
    throw error;
  });
  if (lang) {
    // The fixture page is English: set its language as soon as the root element exists, before the runtime reads it.
    await page.addInitScript((lang) => {
      new MutationObserver((_, observer) => {
        if (!document.documentElement) return;
        document.documentElement.lang = lang;
        observer.disconnect();
      }).observe(document, { childList: true });
    }, lang);
  }
  await page.goto(server.url(`http://managed.localhost${path}`), { waitUntil: "load" });
  await banner(page).waitFor();
  return page;
}

const embed = (page: Page) => page.locator("[data-crumb-cookies]");
const loadedChunk = (page: Page) => page.evaluate(() => performance.getEntriesByType("resource").some((entry) => entry.name.includes("/crumb-cookies.")));
const rows = (page: Page, service: string) =>
  embed(page).getByRole("table", { name: service }).locator("tbody tr").evaluateAll((rows) => rows.map((row) => Array.from(row.children, (cell) => cell.textContent)));

test("a page without the element loads no cookie information", async () => {
  const page = await visit("/");
  await page.waitForTimeout(500);
  expect(await loadedChunk(page)).toBe(false);
});

test("lists categories, services, vendors and cookies with their retention", async () => {
  const page = await visit("/privacy");
  await embed(page).getByRole("table").first().waitFor();

  expect(await loadedChunk(page)).toBe(true);
  expect(await embed(page).getByRole("heading", { level: 3 }).allTextContents()).toEqual(["Necessary", "Functional", "Analytics", "Marketing"]);
  expect(await embed(page).getByRole("heading", { level: 4 }).allTextContents()).toEqual(["Session", "Google Analytics 4", "Meta Pixel"]);
  expect(await embed(page).getByRole("columnheader").first().locator("xpath=..").locator("th").allTextContents()).toEqual(["Name", "Type", "Retention"]);
  expect(await rows(page, "Session")).toEqual([
    ["sid", "Cookie", "Session"],
    ["cart", "sessionStorage", "Session"],
    ["theme", "localStorage", "Until deleted"],
  ]);
  expect(await rows(page, "Google Analytics 4")).toEqual([
    ["_ga", "Cookie", "2 years"],
    ["_ga_*", "Cookie", "2 years"],
  ]);
  expect(await rows(page, "Meta Pixel")).toEqual([["_fbp", "Cookie", "90 days"]]);
  expect(await embed(page).getByText("Provider: Google Ireland Limited").count()).toBe(1);
  const policy = embed(page).getByRole("link", { name: "privacy policy: Meta Pixel" });
  expect(await policy.getAttribute("href")).toMatch(/\/fixture\/privacy$/);
});

test("renders in the page's language", async () => {
  const page = await visit("/privacy", { lang: "de" });
  await embed(page).getByRole("table").first().waitFor();

  expect(await embed(page).locator(".cookies").getAttribute("lang")).toBe("de");
  expect(await embed(page).getByText("Sie haben noch keine Auswahl getroffen.").count()).toBe(1);
  expect(await rows(page, "Google Analytics 4")).toEqual([
    ["_ga", "Cookie", "2 Jahre"],
    ["_ga_*", "Cookie", "2 Jahre"],
  ]);
  expect((await rows(page, "Session")).map((row) => row[2])).toEqual(["Sitzung", "Sitzung", "Bis zur Löschung"]);
});

test("shows the consent ID and the date of the choice once the visitor chose", async () => {
  const page = await visit("/privacy");
  await embed(page).getByText("You have not made a choice yet.").waitFor();
  const before = Date.now();

  await banner(page).getByRole("button", { name: "Reject all" }).click();
  const state = await page.evaluate(() => (window as unknown as { crumb: { state(): ConsentState } }).crumb.state());
  expect(await embed(page).locator("dd").first().textContent()).toBe(state.consentId ?? "");
  const chosen = Date.parse((await embed(page).locator("time").getAttribute("datetime")) ?? "");
  expect(Math.abs(chosen - before)).toBeLessThan(5000);
  expect(await embed(page).getByText("You have not made a choice yet.").count()).toBe(0);
});

test("the button opens the settings layer", async () => {
  const page = await visit("/privacy");
  await banner(page).getByRole("button", { name: "Reject all" }).click();
  await embed(page).getByRole("button", { name: "Settings" }).click();

  const settings = page.getByRole("dialog");
  await settings.getByRole("switch", { name: "Analytics" }).check();
  await settings.getByRole("button", { name: "Save choices" }).click();
  const state = await page.evaluate(() => (window as unknown as { crumb: { state(): ConsentState } }).crumb.state());
  expect(state.choices).toEqual({ functional: false, analytics: true, marketing: false });
});

describe("axe and layout", () => {
  for (const [name, tokens] of Object.entries(presets)) {
    for (const colorScheme of ["light", "dark"] as const) {
      test(`${name}, ${colorScheme}: no WCAG 2.2 AA violations and no overflow at 360 px`, async () => {
        const page = await visit("/privacy", { tokens, colorScheme, viewport: { width: 360, height: 740 } });
        // The banner has its own axe tests; here the page is checked with the embed alone.
        await banner(page).getByRole("button", { name: "Accept all" }).click();
        await embed(page).locator("time").waitFor();

        const { violations } = await new AxeBuilder({ page }).withTags(WCAG).analyze();
        expect(violations.flatMap((violation) => violation.nodes.map((node) => `${violation.id} ${node.target.join(" ")}: ${node.failureSummary}`))).toEqual([]);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        expect(await embed(page).evaluate((element) => [...(element.shadowRoot?.querySelectorAll("table") ?? [])].every((table) => table.scrollWidth <= table.clientWidth + 1))).toBe(true);
      });
    }
  }
});
