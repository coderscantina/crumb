/** Managed scripts: crumb adds a project's tags to a site that carries nothing but the crumb snippet, once their service may run. */
import { afterAll, afterEach, beforeAll, expect, test } from "bun:test";
import { type Browser, chromium, type Page } from "playwright";
import type { FixtureServer } from "../../../fixtures/src/index.ts";
import { banner, open, serve } from "./harness.ts";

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

async function visit(): Promise<Page> {
  const server = await serve();
  servers.push(server);
  const page = await open(browser, server.url("http://managed.localhost/"));
  pages.push(page);
  await banner(page).waitFor();
  return page;
}

type Crumb = { crumb: { acceptAll(): void; rejectAll(): void; accept(categories: string[]): void } };
const crumb = (page: Page, call: (crumb: Crumb["crumb"]) => void) => page.evaluate(`(${call})(window.crumb)`);
const cookieNames = async (page: Page) => (await page.context().cookies()).map((cookie) => cookie.name).sort();
/** Hosts the page fetched from, besides its own and crumb's. */
const vendorHosts = (page: Page) =>
  page.evaluate(() => [...new Set(performance.getEntriesByType("resource").map((entry) => new URL(entry.name).hostname))].filter((host) => !/^(managed|crumb)\./.test(host)).sort());
const managedScripts = (page: Page) => page.locator("head script[data-crumb]").evaluateAll((scripts) => scripts.map((script) => [script.getAttribute("data-crumb"), script.id, (script as HTMLScriptElement).src]));
const hasCookie = (page: Page, name: string) => page.waitForFunction((name) => document.cookie.split("; ").some((cookie) => cookie.startsWith(`${name}=`)), name);

test("before a choice no managed script is in the page and no vendor is contacted", async () => {
  const page = await visit();
  await page.waitForTimeout(800);

  expect(await managedScripts(page)).toEqual([]);
  expect(await vendorHosts(page)).toEqual([]);
  expect(await cookieNames(page)).toEqual(["sid"]);
});

test("Accept all adds every managed script once, in config order, after the Consent Mode update", async () => {
  const page = await visit();
  await banner(page).getByRole("button", { name: "Accept all" }).click();
  await hasCookie(page, "_fbp");
  await hasCookie(page, "_ga");
  // A second accept must not add them again.
  await crumb(page, (crumb) => crumb.acceptAll());

  const scripts = await managedScripts(page);
  expect(scripts.map(([service]) => service)).toEqual(["ga4", "ga4", "meta-pixel"]);
  expect(scripts[0]?.[1]).toBe("fixture-gtag");
  expect(scripts[0]?.[2]).toMatch(/^http:\/\/tags\.localhost:\d+\/gtag\.js$/);
  expect(await vendorHosts(page)).toEqual(["pixel.localhost", "tags.localhost"]);

  // What a Google tag reads from the dataLayer: denied by default, granted before the tag's own commands.
  const layer = await page.evaluate(() => (window as unknown as { dataLayer: ArrayLike<unknown>[] }).dataLayer.map((entry) => Array.from(entry)));
  const commands = layer.map(([command, argument]) => `${command} ${typeof argument === "string" ? argument : ""}`.trim());
  expect(commands.slice(0, 4)).toEqual(["consent default", "consent update", "js", "config G-FIXTURE"]);
  expect(layer[0]?.[2]).toMatchObject({ analytics_storage: "denied", ad_storage: "denied" });
  expect(layer[1]?.[2]).toMatchObject({ analytics_storage: "granted", ad_storage: "granted" });
});

test("accepting one category adds only that category's scripts", async () => {
  const page = await visit();
  await crumb(page, (crumb) => crumb.accept(["analytics"]));
  await hasCookie(page, "_ga");
  await page.waitForTimeout(500);

  expect((await managedScripts(page)).map(([service]) => service)).toEqual(["ga4", "ga4"]);
  expect(await vendorHosts(page)).toEqual(["tags.localhost"]);
  expect(await cookieNames(page)).toEqual(["_ga", "_ga_FIXTURE", "crumb", "sid"]);
});

test("a returning visitor gets the scripts on load, and revoking reloads the page without them", async () => {
  const page = await visit();
  await crumb(page, (crumb) => crumb.acceptAll());
  await hasCookie(page, "_fbp");
  await page.reload({ waitUntil: "load" });
  await hasCookie(page, "_fbp");
  expect(await banner(page).count()).toBe(0);
  expect((await managedScripts(page)).map(([service]) => service)).toEqual(["ga4", "ga4", "meta-pixel"]);

  await Promise.all([page.waitForEvent("load"), crumb(page, (crumb) => crumb.rejectAll())]);
  await page.waitForTimeout(800);
  expect(await managedScripts(page)).toEqual([]);
  expect(await vendorHosts(page)).toEqual([]);
  expect(await cookieNames(page)).toEqual(["crumb", "sid"]);
});

test("under a nonce-based policy the tag's nonce covers the banner, the managed scripts and blocked scripts that carry their own", async () => {
  const server = await serve();
  servers.push(server);
  const page = await (await browser.newContext()).newPage();
  pages.push(page);
  const blocked: string[] = [];
  await page.exposeFunction("report", (violation: string) => blocked.push(violation));
  await page.addInitScript(() =>
    addEventListener("securitypolicyviolation", (event) => (window as unknown as { report(violation: string): void }).report((event as SecurityPolicyViolationEvent).violatedDirective)),
  );
  await page.route("**/*", async (route) => {
    // Everything is fulfilled, not only the page: Chromium keeps a fulfilled page from the loopback hosts.
    const response = await route.fetch();
    if (route.request().resourceType() !== "document") return route.fulfill({ response });
    const own = '<script type="text/plain" data-crumb="ga4" nonce="abc">window.own = true</script><script type="text/plain" data-crumb="ga4">window.injected = true</script>';
    const body = (await response.text()).replaceAll("<script", '<script nonce="abc"').replace("</body>", `${own}</body>`);
    const policy = "script-src 'nonce-abc' http://pixel.localhost:* http://tags.localhost:*; style-src 'nonce-abc'";
    return route.fulfill({ response, body, headers: { ...response.headers(), "content-security-policy": policy } });
  });
  await page.goto(server.url("http://managed.localhost/"), { waitUntil: "load" });
  await banner(page).waitFor();
  expect(await banner(page).evaluate((layer) => getComputedStyle(layer).position)).toBe("fixed");
  expect(blocked).toEqual([]);

  await banner(page).getByRole("button", { name: "Accept all" }).click();
  await hasCookie(page, "_fbp");
  await hasCookie(page, "_ga");
  // A blocked script someone injected without the nonce stays out: crumb lends its own only to what it adds itself.
  await page.waitForTimeout(500);
  expect(await page.evaluate(() => [(window as unknown as { own?: boolean }).own, (window as unknown as { injected?: boolean }).injected])).toEqual([true, undefined]);
  expect(blocked).toHaveLength(1);
});
