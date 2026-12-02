/** The cookie information a privacy policy page embeds with `<div data-crumb-cookies></div>`. */
import { afterAll, afterEach, beforeAll, describe, expect, test } from "bun:test";
import AxeBuilder from "@axe-core/playwright";
import { type Browser, type BrowserContextOptions, chromium, type Page } from "playwright";
import type { Config } from "../../src/contract.ts";
import type { ConsentState, CrumbApi } from "../../src/types.ts";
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
async function visit(
  path: string,
  options: BrowserContextOptions & { tokens?: Config["theme"]["tokens"]; lang?: string; region?: string; edit?: (config: Config) => Config } = {},
): Promise<Page> {
  const { tokens, lang, region, edit = (config) => config, ...contextOptions } = options;
  const server = await serve({ region, edit: (config) => edit(tokens ? { ...config, theme: { ...config.theme, tokens } } : config) });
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
  await (path === "/privacy" ? embed(page).locator(".consent") : banner(page)).waitFor();
  return page;
}

const embed = (page: Page) => page.locator("[data-crumb-cookies]");
const state = (page: Page) => page.evaluate(() => (window as unknown as { crumb: { state(): ConsentState } }).crumb.state());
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
  expect(await embed(page).getByRole("heading", { level: 4 }).allTextContents()).toEqual(["Your cookie choices", "Session", "Google Analytics 4", "Meta Pixel"]);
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

test("lists crumb's own storage first under Necessary, for as long as the project keeps a choice", async () => {
  const page = await visit("/privacy", { edit: (config) => ({ ...config, policy: { ...config.policy, reaskAfterAcceptDays: 200 } }) });
  const necessary = embed(page).locator("section").first();
  expect(await necessary.getByRole("heading", { level: 4 }).first().textContent()).toBe("Your cookie choices");
  expect(await rows(page, "Your cookie choices")).toEqual([
    ["crumb", "Cookie", "200 days"],
    ["crumb", "localStorage", "Until deleted"],
  ]);
});

test("with consent shared across subdomains crumb's choice is a cookie only, as the runtime keeps it", async () => {
  const page = await visit("/privacy", { edit: (config) => ({ ...config, cookieDomain: "localhost" }) });
  expect(await rows(page, "Your cookie choices")).toEqual([["crumb", "Cookie", "1 year"]]);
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

test("asks above the declaration instead of covering it, with the first layer's choices in its order", async () => {
  const page = await visit("/privacy");
  await page.waitForTimeout(500);
  expect(await banner(page).count()).toBe(0);
  const ask = embed(page).locator(".ask");
  expect(await ask.getByRole("button").allTextContents()).toEqual(["Reject all", "Accept all", "Choose what to allow"]);
  const [reject, accept] = await Promise.all(["Reject all", "Accept all"].map((name) => ask.getByRole("button", { name, exact: true }).boundingBox()));
  expect([reject?.width, reject?.height]).toEqual([accept?.width, accept?.height]);
  // The ask comes before the first category of the declaration.
  expect(await embed(page).evaluate((element) => element.shadowRoot?.querySelector(".consent + section") !== null)).toBe(true);

  await ask.getByRole("button", { name: "Accept all" }).click();
  expect((await state(page)).choices).toEqual({ functional: true, analytics: true, marketing: true });
  expect(await ask.count()).toBe(0);
});

test("in opt-out the embed offers Close, which keeps what runs", async () => {
  // The region signal makes the default mode apply; without one the runtime asks opt-in.
  const page = await visit("/privacy", {
    region: "AT",
    edit: (config) => {
      const optOut = structuredClone(config);
      optOut.policy.default = "opt-out";
      for (const category of optOut.categories) category.preselected = category.key !== "marketing";
      return optOut;
    },
  });
  const ask = embed(page).locator(".ask");
  expect(await ask.getByRole("button").allTextContents()).toEqual(["Reject all", "Close", "Choose what to allow"]);
  await ask.getByRole("button", { name: "Close" }).click();
  expect((await state(page)).choices).toEqual({ functional: true, analytics: true, marketing: false });
});

test("shows the consent ID, the date and the allowed categories once the visitor chose", async () => {
  const page = await visit("/privacy");
  await embed(page).getByText("You have not made a choice yet.").waitFor();
  const before = Date.now();

  await embed(page).getByRole("button", { name: "Reject all" }).click();
  expect(await embed(page).locator("dd").first().textContent()).toBe((await state(page)).consentId ?? "");
  const chosen = Date.parse((await embed(page).locator("time").getAttribute("datetime")) ?? "");
  expect(Math.abs(chosen - before)).toBeLessThan(5000);
  expect(await embed(page).locator("dt").allTextContents()).toEqual(["Your consent ID", "Chosen on", "Allowed categories"]);
  expect(await embed(page).locator("dd").last().textContent()).toBe("Necessary");
  expect(await embed(page).getByText("You have not made a choice yet.").count()).toBe(0);
});

test("Change cookie choices opens the settings layer, and the allowed categories follow", async () => {
  const page = await visit("/privacy");
  await embed(page).getByRole("button", { name: "Reject all" }).click();
  await embed(page).getByRole("button", { name: "Change cookie choices" }).click();

  const settings = page.getByRole("dialog");
  await settings.getByRole("switch", { name: "Analytics" }).check();
  await settings.getByRole("button", { name: "Save choices" }).click();
  expect((await state(page)).choices).toEqual({ functional: false, analytics: true, marketing: false });
  expect(await embed(page).locator("dd").last().textContent()).toBe("Necessary, Analytics");
});

test("names the services allowed on their own beside their category", async () => {
  const page = await visit("/privacy", {
    edit: (config) => ({ ...config, services: config.services.map((service) => (service.key === "meta-pixel" ? { ...service, category: "analytics" } : service)) }),
  });
  await page.evaluate(() => (window as unknown as { crumb: CrumbApi }).crumb.accept(["functional"], ["ga4"]));
  expect(await embed(page).locator("dd").last().textContent()).toBe("Necessary, Functional, Analytics (Google Analytics 4)");
});

test("renders on a client-side route change and takes over asking there", async () => {
  const page = await visit("/");
  await page.evaluate(() => document.body.insertAdjacentHTML("beforeend", "<main><h2>Cookies</h2><div data-crumb-cookies></div></main>"));
  await embed(page).locator(".ask").waitFor();
  await banner(page).waitFor({ state: "detached" });

  await page.evaluate(() => document.querySelector("main")?.remove());
  await banner(page).waitFor();

  await page.evaluate(() => document.body.insertAdjacentHTML("beforeend", "<main><h2>Cookies</h2><div data-crumb-cookies></div></main>"));
  await embed(page).getByRole("button", { name: "Accept all" }).click();
  expect((await state(page)).choices).toEqual({ functional: true, analytics: true, marketing: true });
});

async function axe(page: Page): Promise<string[]> {
  const { violations } = await new AxeBuilder({ page }).withTags(WCAG).analyze();
  return violations.flatMap((violation) => violation.nodes.map((node) => `${violation.id} ${node.target.join(" ")}: ${node.failureSummary}`));
}

describe("axe and layout", () => {
  for (const [name, tokens] of Object.entries(presets)) {
    for (const colorScheme of ["light", "dark"] as const) {
      test(`${name}, ${colorScheme}: no WCAG 2.2 AA violations and no overflow at 360 px`, async () => {
        const page = await visit("/privacy", { tokens, colorScheme, viewport: { width: 360, height: 740 } });
        // Asking and after the choice.
        expect(await axe(page)).toEqual([]);
        await embed(page).getByRole("button", { name: "Accept all" }).click();
        await embed(page).locator("time").waitFor();

        expect(await axe(page)).toEqual([]);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        expect(await embed(page).evaluate((element) => [...(element.shadowRoot?.querySelectorAll("table") ?? [])].every((table) => table.scrollWidth <= table.clientWidth + 1))).toBe(true);
      });
    }
  }
});
