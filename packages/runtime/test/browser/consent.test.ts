/** Modes, geo, GPC, re-ask, beacons and the public API, in Chromium against the fixture sites. */
import { afterAll, afterEach, beforeAll, describe, expect, test } from "bun:test";
import { type Browser, chromium, type Page } from "playwright";
import type { Beacon, Config, Experiment, LocaleFile } from "../../src/contract.ts";
import type { ConsentState } from "../../src/types.ts";
import { type FixtureServer, readFixture } from "../../../fixtures/src/index.ts";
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

async function visit(url: string, options: Parameters<typeof serve>[0] & { gpc?: boolean } = {}) {
  const { gpc, ...serverOptions } = options;
  const server = await serve(serverOptions);
  servers.push(server);
  const page = await open(browser, server.url(url), { gpc });
  pages.push(page);
  return { server, page };
}

const state = (page: Page) => page.evaluate(() => (window as unknown as { crumb: { state(): ConsentState } }).crumb.state());
const cookieNames = async (page: Page) => (await page.context().cookies()).map((cookie) => cookie.name);
const settle = (page: Page) => page.waitForTimeout(800);
const firstPartyCookie = (page: Page, name: string) => page.waitForFunction((name) => document.cookie.split("; ").some((cookie) => cookie.startsWith(`${name}=`)), name);

describe("opt-in", () => {
  test("Accept all runs the blocked tags and sends a valid beacon", async () => {
    const { server, page } = await visit("http://shop.localhost/");
    await banner(page).getByRole("button", { name: "Accept all" }).click();
    await firstPartyCookie(page, "_fbp");

    expect(await cookieNames(page)).toEqual(expect.arrayContaining(["crumb", "_ga", "_fbp"]));
    expect(await banner(page).count()).toBe(0);
    expect(server.beacons).toHaveLength(1);
    const [beacon] = server.beacons;
    expect(beacon?.valid).toBe(true);
    expect(beacon?.body).toMatchObject({ project: "fxshop", version: 3, mode: "opt-in", region: null, gpc: false, tcString: null, choices: { functional: true, analytics: true, marketing: true } });
    expect((beacon?.body as Beacon).consentId).toBe((await state(page)).consentId ?? "");
    expect(await page.evaluate(() => localStorage.getItem("crumb"))).toStartWith((beacon?.body as Beacon).consentId);
  });

  test("Reject all keeps everything blocked, also after a reload", async () => {
    const { server, page } = await visit("http://shop.localhost/");
    await banner(page).getByRole("button", { name: "Reject all" }).click();
    await page.reload({ waitUntil: "load" });
    await settle(page);

    expect(await cookieNames(page)).toEqual(["sid", "crumb"]);
    expect(await banner(page).count()).toBe(0);
    expect(server.beacons.map((beacon) => beacon.body)).toEqual([expect.objectContaining({ choices: { functional: false, analytics: false, marketing: false } })]);
  });

  test("the settings layer saves one category", async () => {
    const { server, page } = await visit("http://shop.localhost/");
    await banner(page).getByRole("button", { name: "Settings" }).click();
    const settings = page.getByRole("dialog");
    await settings.getByRole("switch", { name: "Analytics" }).check();
    await settings.getByRole("button", { name: "Save choices" }).click();
    await settle(page);

    expect(await cookieNames(page)).toContain("_ga");
    expect(await cookieNames(page)).not.toContain("_fbp");
    expect(server.beacons[0]?.body).toMatchObject({ choices: { functional: false, analytics: true, marketing: false } });
  });

  test("sets Consent Mode defaults before the Google tag and updates them after a choice", async () => {
    const { page } = await visit("http://shop.localhost/");
    const consent = () =>
      page.evaluate(() =>
        ((window as unknown as { dataLayer: IArguments[] }).dataLayer ?? []).map((entry) => Array.from(entry) as [string, string, Record<string, string>]),
      );
    expect(await consent()).toEqual([["consent", "default", expect.objectContaining({ analytics_storage: "denied", ad_storage: "denied" })]]);
    await page.evaluate(() => (window as unknown as { crumb: { accept(c: string[]): void } }).crumb.accept(["analytics"]));
    expect((await consent())[1]).toEqual(["consent", "update", expect.objectContaining({ analytics_storage: "granted", ad_storage: "denied" })]);
  });

  test("sets Microsoft UET consent mode on projects with ad services", async () => {
    const { page } = await visit("http://shop.localhost/");
    const uetq = () => page.evaluate(() => (window as unknown as { uetq?: unknown[] }).uetq);
    expect(await uetq()).toEqual(["consent", "default", { ad_storage: "denied" }]);
    await page.evaluate(() => (window as unknown as { crumb: { acceptAll(): void } }).crumb.acceptAll());
    expect((await uetq())?.slice(3)).toEqual(["consent", "update", { ad_storage: "granted" }]);

    const { page: blog } = await visit("http://blog.localhost/");
    expect(await blog.evaluate(() => "uetq" in window)).toBe(false);
  });

  test("ignores GPC, which changes nothing where nothing runs before a choice", async () => {
    const { server, page } = await visit("http://shop.localhost/", { gpc: true });
    await expect(banner(page).isVisible()).resolves.toBe(true);
    expect(server.beacons).toHaveLength(0);
    expect((await state(page)).gpc).toBe(true);
  });
});

describe("opt-out", () => {
  test("a CDN region signal runs the preselected categories before a choice", async () => {
    const { server, page } = await visit("http://blog.localhost/post", { region: "US-CA" });
    await settle(page);

    expect(await state(page)).toMatchObject({ consentId: null, mode: "opt-out", region: "US-CA", choices: { functional: true, analytics: true, marketing: false } });
    expect(await page.locator("iframe").getAttribute("src")).toBeNull();
    const notice = banner(page);
    await expect(notice.getByRole("button", { name: "Reject all" }).isVisible()).resolves.toBe(true);
    await notice.getByRole("button", { name: "Close" }).click();
    expect(server.beacons[0]?.body).toMatchObject({ mode: "opt-out", region: "US-CA", choices: { functional: true, analytics: true, marketing: false } });
  });

  test("GPC rejects every non-necessary category and records it without asking", async () => {
    const { server, page } = await visit("http://blog.localhost/", { region: "US-CA", gpc: true });
    await settle(page);

    expect(await cookieNames(page)).not.toContain("_ga");
    expect(await banner(page).count()).toBe(0);
    expect(server.beacons).toHaveLength(1);
    const expected = await readFixture("Beacon", "beacons/opt-out-us-ca-gpc.json");
    expect(server.beacons[0]).toEqual({ valid: true, body: { ...expected, consentId: expect.any(String) } });
  });

  test("without a CDN signal, the region lookup decides", async () => {
    const { page } = await visit("http://blog.localhost/", { lookupRegion: "US-CA" });
    await firstPartyCookie(page, "_ga");
    expect(await state(page)).toMatchObject({ mode: "opt-out", region: "US-CA" });
  });

  test("a region without an override uses the default mode", async () => {
    const { page } = await visit("http://blog.localhost/", { region: "AT" });
    await settle(page);
    expect(await state(page)).toMatchObject({ mode: "opt-in", region: "AT", choices: { analytics: false } });
    expect(await cookieNames(page)).not.toContain("_ga");
  });
});

describe("asking again", () => {
  test("after a reject, once the re-ask wait has passed", async () => {
    const start = new Date("2026-01-01T12:00:00Z");
    const server = await serve();
    servers.push(server);
    const context = await browser.newContext();
    const page = await context.newPage();
    pages.push(page);
    await page.clock.install({ time: start });
    await page.goto(server.url("http://shop.localhost/"));
    await banner(page).getByRole("button", { name: "Reject all" }).click();

    await page.clock.setSystemTime(new Date(start.getTime() + 181 * 86400_000));
    await page.reload({ waitUntil: "load" });
    await settle(page);
    expect(await banner(page).count()).toBe(0);

    await page.clock.setSystemTime(new Date(start.getTime() + 182 * 86400_000));
    await page.reload({ waitUntil: "load" });
    await expect(banner(page).isVisible()).resolves.toBe(true);
  });

  test("after an accept, once the consent lifetime has passed, with the cookie living as long", async () => {
    const start = new Date("2026-01-01T12:00:00Z");
    const server = await serve({ edit: (config) => ({ ...config, policy: { ...config.policy, consentLifetimeDays: 30 } }) });
    servers.push(server);
    const context = await browser.newContext();
    const page = await context.newPage();
    pages.push(page);
    await page.clock.install({ time: start });
    await page.goto(server.url("http://shop.localhost/"));
    await banner(page).getByRole("button", { name: "Accept all" }).click();
    const cookie = (await context.cookies()).find((cookie) => cookie.name === "crumb");
    expect((cookie?.expires ?? 0) - Date.now() / 1000).toBeWithin(30 * 86400 - 60, 30 * 86400 + 1);

    await page.clock.setSystemTime(new Date(start.getTime() + 29 * 86400_000));
    await page.reload({ waitUntil: "load" });
    await settle(page);
    expect(await banner(page).count()).toBe(0);

    await page.clock.setSystemTime(new Date(start.getTime() + 30 * 86400_000));
    await page.reload({ waitUntil: "load" });
    await expect(banner(page).isVisible()).resolves.toBe(true);
  });

  test("when the consent scope changed since the choice", async () => {
    const { page } = await visit("http://shop.localhost/");
    await banner(page).getByRole("button", { name: "Accept all" }).click();
    const value = await page.evaluate(() => localStorage.getItem("crumb") ?? "");
    const older = value.replace(/^([^.]+)\.2\./, "$1.1.");
    await page.evaluate((stored) => {
      document.cookie = `crumb=${stored}; path=/`;
      localStorage.setItem("crumb", stored);
    }, older);
    await page.reload({ waitUntil: "load" });
    await expect(banner(page).isVisible()).resolves.toBe(true);
    expect((await state(page)).choices).toEqual({ functional: false, analytics: false, marketing: false });
  });
});

describe("blocking", () => {
  test("a click-to-load placeholder loads one iframe without storing a choice", async () => {
    const { server, page } = await visit("http://blog.localhost/post");
    const frame = page.locator("iframe");
    await page.frameLocator("iframe").getByRole("button", { name: "Load content" }).click();
    const videoCookies = async () => (await page.context().cookies("http://video.localhost/")).map((cookie) => cookie.name);
    for (let tries = 0; tries < 50 && !(await videoCookies()).includes("YSC"); tries++) await page.waitForTimeout(100);

    expect(await frame.getAttribute("src")).toMatch(/^http:\/\/video\.localhost:\d+\/embed\/fixture$/);
    expect(await videoCookies()).toContain("YSC");
    expect(await cookieNames(page)).not.toContain("crumb");
    expect(server.beacons).toHaveLength(0);
  });

  test("blocks an iframe added later without markup, by its host", async () => {
    const { page } = await visit("http://blog.localhost/post");
    const requested: string[] = [];
    page.on("request", (request) => requested.push(request.url()));
    await page.evaluate(() => {
      const frame = document.createElement("iframe");
      frame.src = "http://video.localhost/embed/fixture";
      document.body.append(frame);
    });
    await settle(page);
    expect(requested.filter((url) => url.includes("video.localhost"))).toEqual([]);
    expect(await page.locator("iframe").last().getAttribute("data-crumb")).toBe("youtube");
  });

  test("a revoke deletes the service's cookies and reloads the page", async () => {
    const { page } = await visit("http://shop.localhost/product");
    await banner(page).getByRole("button", { name: "Accept all" }).click();
    await firstPartyCookie(page, "_ga");

    await Promise.all([
      page.waitForEvent("load"),
      page.evaluate(() => (window as unknown as { crumb: { rejectAll(): void } }).crumb.rejectAll()),
    ]);
    await settle(page);
    expect(await cookieNames(page)).not.toContain("_ga");
    expect(await cookieNames(page)).not.toContain("_ga_FIXTURE");
  });
});

describe("public API", () => {
  test("open() shows the settings layer to a visitor who already chose, and crumb:change reports choices", async () => {
    const { page } = await visit("http://shop.localhost/product");
    await banner(page).getByRole("button", { name: "Reject all" }).click();
    const change = page.evaluate(
      () => new Promise<ConsentState>((resolve) => addEventListener("crumb:change", (event) => resolve((event as CustomEvent<ConsentState>).detail))),
    );
    await page.evaluate(() => (window as unknown as { crumb: { open(): void } }).crumb.open());
    const settings = page.getByRole("dialog");
    await settings.getByRole("switch", { name: "Marketing" }).check();
    await settings.getByRole("button", { name: "Save choices" }).click();
    expect((await change).choices).toEqual({ functional: false, analytics: false, marketing: true });
  });
});

describe("floating button", () => {
  const withButton = { edit: (config: Config): Config => ({ ...config, theme: { ...config.theme, floatingButton: "bottom-left" } }) };
  const floating = (page: Page) => page.getByRole("button", { name: "Cookie settings" });

  test("shows after a choice and on the next page view, and reopens the settings layer", async () => {
    const { page } = await visit("http://shop.localhost/", withButton);
    expect(await floating(page).count()).toBe(0);
    await banner(page).getByRole("button", { name: "Reject all" }).click();
    await floating(page).waitFor();

    await page.goto(page.url().replace(/\/$/, "/product"), { waitUntil: "load" });
    await floating(page).waitFor();
    const box = await floating(page).boundingBox();
    expect(box).toMatchObject({ x: 12, width: 44, height: 44 });
    await floating(page).click();
    await page.getByRole("dialog").getByRole("button", { name: "Accept all" }).click();
    await settle(page);
    expect((await state(page)).choices).toEqual({ functional: true, analytics: true, marketing: true });
    await expect(floating(page).isVisible()).resolves.toBe(true);
  });

  test("is absent unless the project turns it on", async () => {
    const { page } = await visit("http://shop.localhost/");
    await banner(page).getByRole("button", { name: "Reject all" }).click();
    await page.reload({ waitUntil: "load" });
    await settle(page);
    expect(await page.locator("[data-crumb-banner]").count()).toBe(0);
  });
});

describe("shared consent", () => {
  test("stores the cookie on the shared parent domain", async () => {
    const { page } = await visit("http://shop.localhost/", { edit: (config) => ({ ...config, sharing: { cookieDomain: "shop.localhost" } }) });
    await banner(page).getByRole("button", { name: "Reject all" }).click();
    const cookies = (await page.context().cookies()).filter((cookie) => cookie.name === "crumb");
    expect(cookies.map((cookie) => cookie.domain)).toEqual([".shop.localhost"]);
  });

  test("hands the choice to another listed domain through a link, which adopts it and strips the parameter", async () => {
    const handoff = ["shop.localhost", "blog.localhost"];
    const { server, page } = await visit("http://shop.localhost/", { edit: (config) => ({ ...config, scopeVersion: 9, sharing: { handoff } }) });
    await banner(page).getByRole("button", { name: "Accept all" }).click();
    const { consentId } = await state(page);
    await page.evaluate((href) => {
      const link = document.createElement("a");
      link.href = href;
      link.textContent = "Blog";
      document.body.append(link);
    }, server.url("http://blog.localhost/"));
    await Promise.all([page.waitForEvent("load"), page.getByRole("link", { name: "Blog" }).click()]);
    await settle(page);

    expect(new URL(page.url()).search).toBe("");
    expect(await banner(page).count()).toBe(0);
    expect(await state(page)).toMatchObject({ consentId, choices: { analytics: true, marketing: true } });
    expect(server.beacons).toHaveLength(1);
  });

  test("ignores a handed choice that does not come from a listed domain", async () => {
    const value = `3f2b8c1e-7a4d-4e9b-9c2a-5d6e7f8a9b0c.9.3.${Math.floor(Date.now() / 1000)}.functional+analytics+marketing`;
    const { page } = await visit(`http://blog.localhost/?crumb=${value}`, {
      edit: (config) => ({ ...config, scopeVersion: 9, sharing: { handoff: ["shop.localhost", "blog.localhost"] } }),
    });
    expect(new URL(page.url()).search).toBe("");
    expect((await state(page)).consentId).toBeNull();
    await expect(banner(page).isVisible()).resolves.toBe(true);
  });
});

describe("experiments", () => {
  const experiment: Experiment = {
    id: "01jdx7q3m4n5p6r7s8t9v0w1x4",
    since: 3,
    split: 50,
    theme: { layout: "bar", position: "top", tokens: {}, css: "" },
  };
  const edit = (config: Config): Config => (config.project === "fxshop" ? { ...config, experiment } : config);
  // The runtime's random bytes are all 7s, so the consent ID is fixed; this experiment puts it in variant b.
  const id = "07070707-0707-4707-8707-070707070707";

  async function visitVariant(stored?: string) {
    const server = await serve({ edit });
    servers.push(server);
    const context = await browser.newContext();
    await context.addInitScript(() => {
      Object.defineProperty(crypto, "getRandomValues", { value: (array: Uint8Array) => array.fill(7) });
    });
    if (stored) await context.addCookies([{ name: "crumb", value: stored, url: server.url("http://shop.localhost/") }]);
    const texts: LocaleFile = await readFixture("LocaleFile", "locales/opt-in-eu/en.json");
    const variantTexts: string[] = [];
    await context.route("**/l/fxshop.v3/en.b.json", (route) => {
      variantTexts.push(route.request().url());
      return route.fulfill({ json: { ...texts, banner: { ...texts.banner, title: "Variant b" } }, headers: { "access-control-allow-origin": "*" } });
    });
    const page = await context.newPage();
    pages.push(page);
    await page.goto(server.url("http://shop.localhost/"), { waitUntil: "load" });
    return { server, page, texts, variantTexts };
  }

  test("a new visitor in variant b sees its layout and texts, and only the first choice carries the variant", async () => {
    const { server, page } = await visitVariant();
    await expect(banner(page).getAttribute("data-layout")).resolves.toBe("bar");
    await expect(banner(page).locator(".title").textContent()).resolves.toBe("Variant b");
    await banner(page).getByRole("button", { name: "Accept all" }).click();
    await page.evaluate(() => (window as unknown as { crumb: { rejectAll(): void } }).crumb.rejectAll());
    await settle(page);
    expect(server.beacons).toHaveLength(2);
    expect(server.beacons.map((beacon) => beacon.valid)).toEqual([true, true]);
    expect(server.beacons[0]?.body).toMatchObject({ consentId: id, variant: "b" });
    expect(server.beacons[1]?.body).not.toHaveProperty("variant");
  });

  test("a visitor who chose before the experiment keeps the main banner", async () => {
    const { server, page, texts, variantTexts } = await visitVariant(`${id}.2.2.${Math.floor(Date.now() / 1000)}.functional+analytics+marketing`);
    await settle(page);
    expect(await banner(page).count()).toBe(0);
    await page.evaluate(() => (window as unknown as { crumb: { open(): void } }).crumb.open());
    await settle(page);
    const settings = page.getByRole("dialog");
    await expect(settings.locator(".title").textContent()).resolves.toBe(texts.banner.title);
    await settings.getByRole("button", { name: "Save choices" }).click();
    await settle(page);
    expect(server.beacons).toHaveLength(1);
    expect(server.beacons[0]?.body).not.toHaveProperty("variant");
    expect(variantTexts).toEqual([]);
  });
});
