/** Modes, geo, GPC, re-ask, beacons and the public API, in Chromium against the fixture sites. */
import { afterAll, afterEach, beforeAll, describe, expect, test } from "bun:test";
import { type Browser, chromium, type Locator, type Page } from "playwright";
import type { Beacon, Config, Experiment, LocaleFile } from "../../src/contract.ts";
import type { ConsentState, CrumbApi } from "../../src/types.ts";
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

/** Google Analytics 4 and the Meta Pixel in one category. */
const oneCategory = (config: Config): Config => ({
  ...config,
  services: config.services.map((service) => (service.key === "meta-pixel" ? { ...service, category: "analytics" } : service)),
});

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
    await banner(page).getByRole("button", { name: "Choose what to allow" }).click();
    const settings = page.getByRole("dialog");
    await settings.getByRole("switch", { name: "Analytics" }).check();
    await settings.getByRole("button", { name: "Save choices" }).click();
    await settle(page);

    expect(await cookieNames(page)).toContain("_ga");
    expect(await cookieNames(page)).not.toContain("_fbp");
    expect(server.beacons[0]?.body).toMatchObject({ choices: { functional: false, analytics: true, marketing: false } });
  });

  test("the settings layer allows one service of a category, and the choice holds after a reload", async () => {
    const { server, page } = await visit("http://shop.localhost/", { edit: oneCategory });
    await banner(page).getByRole("button", { name: "Choose what to allow" }).click();
    const settings = page.getByRole("dialog");
    const [category, ga4, pixel] = [/^Analytics/, /^Google Analytics 4/, /^Meta Pixel/].map((name) => settings.getByRole("switch", { name })) as [Locator, Locator, Locator];
    await settings.getByText("Google Analytics 4, Meta Pixel").click();

    // The category's switch sets its services, and stands in the middle while only some are on.
    await category.check();
    expect([await ga4.isChecked(), await pixel.isChecked()]).toEqual([true, true]);
    await pixel.uncheck();
    expect([await category.isChecked(), await category.evaluate((input: HTMLInputElement) => input.indeterminate)]).toEqual([false, true]);
    await settings.getByRole("button", { name: "Save choices" }).click();
    await firstPartyCookie(page, "_ga");
    expect(server.beacons).toEqual([{ valid: true, status: 204, body: expect.objectContaining({ choices: { functional: false, analytics: false, marketing: false }, services: ["ga4"] }) }]);

    await page.reload({ waitUntil: "load" });
    await settle(page);
    expect(await banner(page).count()).toBe(0);
    expect(await state(page)).toMatchObject({ choices: { analytics: false }, services: { session: true, ga4: true, "meta-pixel": false } });
    expect(await cookieNames(page)).not.toContain("_fbp");
    expect(await page.evaluate(() => (window as unknown as { dataLayer: IArguments[] }).dataLayer[0]?.[2].analytics_storage)).toBe("granted");

    // Switching it off again revokes that service alone.
    await page.evaluate(() => (window as unknown as { crumb: { open(): void } }).crumb.open());
    await settings.getByText("Google Analytics 4, Meta Pixel").click();
    expect(await ga4.isChecked()).toBe(true);
    await ga4.uncheck();
    await Promise.all([page.waitForEvent("load"), settings.getByRole("button", { name: "Save choices" }).click()]);
    expect(await cookieNames(page)).not.toContain("_ga");
  });

  test("without service switches the visitor chooses by category, and a service allowed before stays allowed", async () => {
    const { page } = await visit("http://shop.localhost/", {
      edit: (config) => ({ ...oneCategory(config), theme: { ...config.theme, serviceSwitches: false } }),
    });
    await page.evaluate(() => (window as unknown as { crumb: CrumbApi }).crumb.accept([], ["ga4"]));
    await page.evaluate(() => (window as unknown as { crumb: CrumbApi }).crumb.open());
    const settings = page.getByRole("dialog");
    await settings.getByText("Google Analytics 4, Meta Pixel").click();
    await settings.getByText("Meta Pixel ·").waitFor();
    expect(await settings.getByRole("switch", { name: /^(Google Analytics 4|Meta Pixel)/ }).count()).toBe(0);
    const category = settings.getByRole("switch", { name: /^Analytics/ });
    expect(await category.evaluate((input: HTMLInputElement) => input.indeterminate)).toBe(true);

    await settings.getByRole("button", { name: "Save choices" }).click();
    expect((await state(page)).services).toMatchObject({ ga4: true, "meta-pixel": false });

    await settle(page);
    await page.evaluate(() => (window as unknown as { crumb: CrumbApi }).crumb.open());
    await category.check();
    await settings.getByRole("button", { name: "Save choices" }).click();
    expect((await state(page)).choices).toMatchObject({ analytics: true });
  });

  test("a category whose services are all allowed one by one counts as accepted", async () => {
    const { server, page } = await visit("http://shop.localhost/", { edit: oneCategory });
    await page.evaluate(() => (window as unknown as { crumb: CrumbApi }).crumb.accept([], ["ga4", "meta-pixel", "unknown"]));
    for (let tries = 0; tries < 50 && !server.beacons.length; tries++) await page.waitForTimeout(100);
    expect(server.beacons[0]?.valid).toBe(true);
    expect(server.beacons[0]?.body).toMatchObject({ choices: { functional: false, analytics: true, marketing: false } });
    expect(server.beacons[0]?.body).not.toHaveProperty("services");
  });

  test("a page marked data-crumb-quiet shows no first layer, until a client-side route change leaves it", async () => {
    const { page } = await visit("http://shop.localhost/");
    await banner(page).waitFor();
    await page.evaluate(() => document.body.insertAdjacentHTML("beforeend", "<main data-crumb-quiet>Imprint</main>"));
    await banner(page).waitFor({ state: "detached" });
    // The visitor can still open the settings, and other changes to the page leave them open.
    await page.evaluate(() => (window as unknown as { crumb: CrumbApi }).crumb.open());
    await page.getByRole("dialog").waitFor();
    await page.evaluate(() => document.body.append("more"));
    await settle(page);
    expect(await page.getByRole("dialog").count()).toBe(1);
    expect(await cookieNames(page)).toEqual(["sid"]);

    await page.evaluate(() => document.querySelector("main")?.remove());
    await banner(page).getByRole("button", { name: "Reject all" }).waitFor();
    expect(await page.getByRole("dialog").count()).toBe(0);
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
    expect(await page.getByRole("button", { name: "Reject all" }).count()).toBe(0);
    expect(server.beacons).toHaveLength(1);
    const expected = await readFixture("Beacon", "beacons/opt-out-us-ca-gpc.json");
    expect(server.beacons[0]).toEqual({ valid: true, status: 204, body: { ...expected, consentId: expect.any(String) } });
  });

  describe("a returning visitor with GPC (0006)", () => {
    const now = () => Math.floor(Date.now() / 1000);
    const returning = async (gpcWhenChosen: boolean, options: Parameters<typeof serve>[0]) => {
      const server = await serve(options);
      servers.push(server);
      const page = await open(browser, server.url("http://blog.localhost/robots.txt"), { gpc: true });
      pages.push(page);
      const value = `3f2b8c1e-7a4d-4e9b-9c2a-5d6e7f8a9b0c.1.2.${now()}.functional+analytics+marketing.fxblog.${+gpcWhenChosen}`;
      await page.context().addCookies([{ name: "crumb", value, url: server.url("http://blog.localhost/") }]);
      const requested: string[] = [];
      page.on("request", (request) => requested.push(new URL(request.url()).hostname));
      await page.goto(server.url("http://blog.localhost/post"), { waitUntil: "load" });
      await settle(page);
      return { server, page, requested };
    };

    test("in an opt-out region, a choice made without GPC becomes a reject before anything runs", async () => {
      const { server, page, requested } = await returning(false, { region: "US-CA" });
      expect(await state(page)).toMatchObject({ mode: "opt-out", choices: { functional: false, analytics: false, marketing: false } });
      expect(requested).not.toContain("video.localhost");
      expect(await cookieNames(page)).not.toContain("_ga");
      expect(server.beacons.map(({ body }) => body)).toEqual([expect.objectContaining({ gpc: true, mode: "opt-out", choices: { functional: false, analytics: false, marketing: false } })]);
    });

    test("the region lookup decides for a held choice: opt-out rejects, opt-in keeps it", async () => {
      const optOut = await returning(false, { lookupRegion: "US-CA" });
      expect(await state(optOut.page)).toMatchObject({ mode: "opt-out", choices: { analytics: false } });
      expect(optOut.requested).not.toContain("video.localhost");

      const optIn = await returning(false, { lookupRegion: "AT" });
      expect(await state(optIn.page)).toMatchObject({ mode: "opt-in", choices: { analytics: true } });
      expect(optIn.server.beacons).toEqual([]);
    });

    test("a choice made with GPC on holds in an opt-out region", async () => {
      const { server, page } = await returning(true, { region: "US-CA" });
      expect(await state(page)).toMatchObject({ mode: "opt-out", choices: { functional: true, analytics: true, marketing: true } });
      expect(server.beacons).toEqual([]);
    });
  });

  test("a notice says once that GPC was honoured", async () => {
    const { page } = await visit("http://blog.localhost/", { region: "US-CA", gpc: true });
    const notice = page.getByRole("status");
    await notice.getByText("Global Privacy Control").waitFor();
    await notice.getByRole("button", { name: "Close" }).click();
    expect(await notice.count()).toBe(0);
    await page.reload({ waitUntil: "load" });
    await settle(page);
    expect(await notice.count()).toBe(0);
  });

  test("without a CDN signal, the region lookup decides", async () => {
    const { page } = await visit("http://blog.localhost/", { lookupRegion: "US-CA" });
    await firstPartyCookie(page, "_ga");
    expect(await state(page)).toMatchObject({ mode: "opt-out", region: "US-CA" });
  });

  test("the region lookup fills the record also where every region is opt-in", async () => {
    const { server, page } = await visit("http://shop.localhost/", {
      lookupRegion: "AT",
      edit: (config) => ({ ...config, policy: { ...config.policy, default: "opt-in", regions: { EEA: "opt-in" } } }),
    });
    await banner(page).getByRole("button", { name: "Reject all" }).click();
    await settle(page);
    expect(server.beacons[0]?.body).toMatchObject({ mode: "opt-in", region: "AT" });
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

  test("D1: after an accepted choice, once the policy's wait for it has passed, 365 days unless the project says otherwise", async () => {
    const { server, page } = await visit("http://shop.localhost/");
    await banner(page).getByRole("button", { name: "Accept all" }).click();
    const age = async (days: number) => {
      // Rewrites the stored choice as if it had been made `days` ago.
      await page.evaluate((seconds) => {
        const parts = (document.cookie.match(/(?:^|; )crumb=([^;]*)/)?.[1] ?? "").split(".");
        parts[3] = String(Number(parts[3]) - seconds);
        document.cookie = `crumb=${parts.join(".")}; path=/; max-age=31536000`;
        localStorage.setItem("crumb", parts.join("."));
      }, days * 86400);
      await page.reload({ waitUntil: "load" });
      await settle(page);
    };
    await age(364);
    expect(await banner(page).count()).toBe(0);
    expect((await state(page)).choices).toEqual({ functional: true, analytics: true, marketing: true });

    await age(1);
    expect(await banner(page).getByRole("button", { name: "Accept all" }).count()).toBe(1);
    expect((await state(page)).choices).toEqual({ functional: false, analytics: false, marketing: false });
    expect(server.beacons).toHaveLength(1);
  });

  test("D1: the browser keeps the choice as long as the wait after an accepted choice", async () => {
    for (const [days, policy] of [[365, {}], [396, { reaskAfterAcceptDays: 396 }]] as const) {
      const { page } = await visit("http://shop.localhost/", { edit: (config) => ({ ...config, policy: { ...config.policy, ...policy } }) });
      await banner(page).getByRole("button", { name: "Reject all" }).click();
      const expires = (await page.context().cookies()).find((cookie) => cookie.name === "crumb")?.expires ?? 0;
      expect(Math.round((expires - Date.now() / 1000) / 86400)).toBe(days);
    }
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

describe("advanced Consent Mode (0023)", () => {
  const SHOP = "http://advanced.localhost/";
  const consentMode = (page: Page) =>
    page.evaluate(() => ((window as unknown as { dataLayer?: IArguments[] }).dataLayer ?? []).map((entry) => Array.from(entry) as [string, string, unknown]));
  const allDenied = Object.fromEntries(
    ["ad_storage", "ad_user_data", "ad_personalization", "analytics_storage", "functionality_storage", "personalization_storage", "security_storage"].map((signal) => [signal, "denied"]),
  );

  test("F5: services with Consent Mode signals run from the start with every signal denied and ads_data_redaction on", async () => {
    const server = await serve();
    servers.push(server);
    const context = await browser.newContext();
    const page = await context.newPage();
    pages.push(page);
    const tags: string[] = [];
    page.on("request", (request) => /(tags|pixel)\.localhost/.test(request.url()) && tags.push(new URL(request.url()).pathname));
    await page.goto(server.url(SHOP), { waitUntil: "load" });
    await firstPartyCookie(page, "_fbp");

    // Before a choice: the banner asks, both tags have run, and what they were told is denied.
    expect(await banner(page).getByRole("button", { name: "Accept all" }).count()).toBe(1);
    expect(tags).toEqual(expect.arrayContaining(["/gtag.js", "/fbevents.js"]));
    expect(await consentMode(page)).toEqual([
      ["consent", "default", allDenied],
      ["set", "ads_data_redaction", true],
    ]);
    expect((await state(page)).choices).toEqual({ functional: false, analytics: false, marketing: false });
    expect(server.beacons).toEqual([]);

    await banner(page).getByRole("button", { name: "Accept all" }).click();
    expect((await consentMode(page)).at(-1)).toEqual(["consent", "update", { ...allDenied, ad_storage: "granted", ad_user_data: "granted", ad_personalization: "granted", analytics_storage: "granted" }]);
    // crumb never passes consent state through URLs.
    expect(JSON.stringify(await consentMode(page))).not.toContain("url_passthrough");
  });

  test("F5: a reject keeps the tags running with their signals denied, deletes their cookies and does not reload", async () => {
    const { server, page } = await visit(SHOP);
    await banner(page).getByRole("button", { name: "Accept all" }).click();
    // Both tags have run: the fixture's pixel is injected half a second after load.
    await firstPartyCookie(page, "_ga");
    await firstPartyCookie(page, "_fbp");
    await page.evaluate(() => ((window as unknown as { __kept: boolean }).__kept = true));
    await page.evaluate(() => (window as unknown as { crumb: { rejectAll(): void } }).crumb.rejectAll());
    await settle(page);

    expect(await page.evaluate(() => (window as unknown as { __kept?: boolean }).__kept)).toBe(true);
    expect((await consentMode(page)).at(-1)).toEqual(["consent", "update", allDenied]);
    expect(await cookieNames(page)).toEqual(["sid", "crumb"]);
    expect(server.beacons.map((beacon) => beacon.valid)).toEqual([true, true]);
  });

  test("F5: basic mode, the default, sets no ads_data_redaction and runs nothing before a choice", async () => {
    const { page } = await visit("http://shop.localhost/");
    await banner(page).waitFor();
    await settle(page);
    expect((await consentMode(page)).map(([command]) => command)).toEqual(["consent"]);
    expect(await cookieNames(page)).toEqual(["sid"]);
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

  test("Always allow on a placeholder accepts the service, and with it a category that holds no other", async () => {
    const { server, page } = await visit("http://blog.localhost/post");
    await banner(page).waitFor();
    await page.frameLocator("iframe").getByRole("button", { name: "Always allow YouTube" }).click();
    await page.waitForFunction(() => document.querySelector("iframe")?.getAttribute("src"));
    await settle(page);

    expect(await page.locator("iframe").getAttribute("src")).toMatch(/^http:\/\/video\.localhost:\d+\/embed\/fixture$/);
    expect(await banner(page).count()).toBe(0);
    expect(server.beacons).toHaveLength(1);
    expect(server.beacons[0]?.valid).toBe(true);
    expect(server.beacons[0]?.body).toMatchObject({ choices: { functional: false, analytics: false, marketing: true }, tcString: null });
    expect((await state(page)).choices).toEqual({ functional: false, analytics: false, marketing: true });
    const dataLayer = await page.evaluate(() => ((window as unknown as { dataLayer?: IArguments[] }).dataLayer ?? []).map((entry) => Array.from(entry)));
    expect(dataLayer.filter(([command, type]) => command === "consent" && type === "update")).toHaveLength(1);
  });

  test("Always allow on a placeholder leaves the rest of its category off", async () => {
    const { server, page } = await visit("http://blog.localhost/post", {
      edit: (config) => ({ ...config, services: config.services.map((service) => (service.key === "ga4" ? { ...service, category: "marketing" } : service)) }),
    });
    await page.frameLocator("iframe").getByRole("button", { name: "Always allow YouTube" }).click();
    await page.waitForFunction(() => document.querySelector("iframe")?.getAttribute("src"));
    expect(server.beacons[0]).toMatchObject({ valid: true, body: { choices: { marketing: false }, services: ["youtube"] } });
    expect((await state(page)).services).toEqual({ session: true, ga4: false, youtube: true });
  });

  test("a placeholder offers no Always allow without service switches", async () => {
    const { page } = await visit("http://blog.localhost/post", { edit: (config) => ({ ...config, theme: { ...config.theme, serviceSwitches: false } }) });
    const placeholder = page.frameLocator("iframe[data-crumb]");
    await placeholder.getByRole("button", { name: "Load content" }).waitFor();
    expect(await placeholder.getByRole("button").allTextContents()).toEqual(["Load content"]);
  });

  test("a TCF project's placeholder offers no Always allow, which would rewrite the TC string outside a TCF layer", async () => {
    const { page } = await visit("http://blog-tcf.localhost/post");
    const placeholder = page.frameLocator("iframe[data-crumb]");
    await placeholder.getByRole("button", { name: "Load content" }).waitFor();
    expect(await placeholder.getByRole("button").allTextContents()).toEqual(["Load content"]);
  });

  test("a returning visitor's allowed iframes load, those the parser adds and those added later", async () => {
    const { server, page } = await visit("http://blog.localhost/");
    await page.evaluate(() => (window as unknown as { crumb: { acceptAll(): void } }).crumb.acceptAll());

    const returning = await page.context().newPage();
    const frames: string[] = [];
    returning.on("request", (request) => {
      const { hostname, pathname } = new URL(request.url());
      if (hostname === "video.localhost") frames.push(pathname);
    });
    await returning.goto(server.url("http://blog.localhost/"), { waitUntil: "load" });
    await settle(returning);
    expect(frames).toEqual(["/embed/fixture"]);

    // innerHTML goes past the wrapped DOM methods, so only the MutationObserver sees this one, as it does the parser's.
    await returning.evaluate(() => {
      const holder = document.body.appendChild(document.createElement("div"));
      holder.innerHTML = '<iframe data-crumb="youtube" data-src="http://video.localhost/embed/later"></iframe>';
    });
    await settle(returning);
    expect(frames).toEqual(["/embed/fixture", "/embed/later"]);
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

  test("an address that is not valid does not break the page's own insertion", async () => {
    const { page } = await visit("http://shop.localhost/");
    const inserted = await page.evaluate(() =>
      ["script", "iframe"].map((tag) => {
        const element = document.createElement(tag);
        element.setAttribute("src", "https://");
        return document.body.appendChild(element).isConnected;
      }),
    );
    expect(inserted).toEqual([true, true]);
  });

  test("a placeholder is dark in dark mode with the default colours", async () => {
    const { page } = await visit("http://blog.localhost/post", { edit: (config) => ({ ...config, theme: { ...config.theme, tokens: {} } }) });
    const background = () => page.frameLocator("iframe").locator("body").evaluate((body) => getComputedStyle(body).backgroundColor);
    const light = await background();
    await page.emulateMedia({ colorScheme: "dark" });
    expect([light, await background()]).toEqual(["rgb(255, 255, 255)", "rgb(27, 27, 31)"]);
  });

  test("a revoke stops a loaded iframe of the revoked service and shows its placeholder, without a reload", async () => {
    const { page } = await visit("http://blog.localhost/post");
    await page.evaluate(() => (window as unknown as { crumb: { acceptAll(): void } }).crumb.acceptAll());
    await page.waitForFunction(() => document.querySelector("iframe")?.getAttribute("src"));
    await page.evaluate(() => {
      (window as unknown as { kept: boolean }).kept = true;
      (window as unknown as { crumb: { accept(categories: string[]): void } }).crumb.accept(["functional", "analytics"]);
    });
    await settle(page);

    expect(await page.evaluate(() => (window as unknown as { kept?: boolean }).kept)).toBe(true);
    const frame = page.locator("iframe");
    expect(await frame.getAttribute("src")).toBeNull();
    expect(await frame.getAttribute("data-src")).toMatch(/^http:\/\/video\.localhost:\d+\/embed\/fixture$/);
    await expect(page.frameLocator("iframe").getByRole("button", { name: "Load content" }).isVisible()).resolves.toBe(true);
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

describe("project-bound state", () => {
  test("another project's choice on the origin, or one stored without a project, is no choice here", async () => {
    for (const value of [
      `3f2b8c1e-7a4d-4e9b-9c2a-5d6e7f8a9b0c.3.3.${Math.floor(Date.now() / 1000)}.functional+analytics+marketing.fxother.0`,
      `3f2b8c1e-7a4d-4e9b-9c2a-5d6e7f8a9b0c.3.3.${Math.floor(Date.now() / 1000)}.functional+analytics+marketing`,
    ]) {
      const server = await serve();
      servers.push(server);
      const context = await browser.newContext();
      await context.addCookies([{ name: "crumb", value, url: server.url("http://shop.localhost/") }]);
      const page = await context.newPage();
      pages.push(page);
      await page.goto(server.url("http://shop.localhost/"), { waitUntil: "load" });
      await settle(page);
      expect(await state(page)).toMatchObject({ consentId: null, choices: { functional: false, analytics: false, marketing: false } });
      await expect(banner(page).getByRole("button", { name: "Accept all" }).isVisible()).resolves.toBe(true);
      expect(await cookieNames(page)).not.toContain("_ga");
    }
  });

  test("another open tab takes over a new choice", async () => {
    const { page } = await visit("http://shop.localhost/");
    const other = await page.context().newPage();
    await other.goto(page.url(), { waitUntil: "load" });
    await settle(other);
    await banner(other).getByRole("button", { name: "Accept all" }).click();

    await page.waitForFunction(() => (window as unknown as { crumb: { state(): ConsentState } }).crumb.state().choices.analytics);
    await firstPartyCookie(page, "_fbp");
    expect(await banner(page).isVisible()).toBe(false);
    expect((await state(page)).consentId).toBe((await state(other)).consentId);
  });
});

describe("beacon delivery", () => {
  test("a beacon the endpoint did not record is sent again, and the console says so when it never is", async () => {
    const { server, page } = await visit("http://shop.localhost/", { failBeacons: 1 });
    await banner(page).getByRole("button", { name: "Reject all" }).click();
    for (let tries = 0; tries < 50 && server.beacons.length < 2; tries++) await page.waitForTimeout(100);
    expect(server.beacons.map(({ status }) => status)).toEqual([503, 204]);
    expect(server.beacons[1]?.body).toEqual(server.beacons[0]?.body);

    const failing = await visit("http://shop.localhost/", { failBeacons: 3 });
    const warnings: string[] = [];
    failing.page.on("console", (message) => message.type() === "warning" && warnings.push(message.text()));
    await banner(failing.page).getByRole("button", { name: "Reject all" }).click();
    for (let tries = 0; tries < 100 && !warnings.length; tries++) await failing.page.waitForTimeout(100);
    expect(failing.server.beacons.map(({ status }) => status)).toEqual([503, 503, 503]);
    expect(warnings).toEqual(["crumb: choice not recorded"]);
  });

  test("a beacon is not sent again once the visitor chose something else", async () => {
    const { server, page } = await visit("http://shop.localhost/", { failBeacons: 1 });
    await banner(page).getByRole("button", { name: "Reject all" }).click();
    for (let tries = 0; tries < 50 && !server.beacons.length; tries++) await page.waitForTimeout(100);
    await page.evaluate(() => (window as unknown as { crumb: { accept(categories: string[]): void } }).crumb.accept(["functional"]));
    await page.waitForTimeout(2500);
    expect(server.beacons.map(({ status, body }) => [status, (body as { choices: Record<string, boolean> }).choices.functional])).toEqual([
      [503, false],
      [204, true],
    ]);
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

  test("onChange() calls its listener with the new state, for callers without window events", async () => {
    const { page } = await visit("http://shop.localhost/product");
    const change = page.evaluate(
      () =>
        new Promise<ConsentState>((resolve) =>
          (window as unknown as { crumb: { onChange(listener: (state: ConsentState) => void): void } }).crumb.onChange(resolve),
        ),
    );
    await banner(page).getByRole("button", { name: "Accept all" }).click();
    expect((await change).choices).toEqual({ functional: true, analytics: true, marketing: true });
  });
});

describe("shared consent across subdomains (0021)", () => {
  const crumbCookies = async (page: Page) => (await page.context().cookies()).filter((cookie) => cookie.name === "crumb").map(({ domain }) => domain);

  test("a choice on one subdomain holds on the other, in one cookie for the shared domain", async () => {
    const { server, page } = await visit("http://www.shared.localhost/");
    await banner(page).getByRole("button", { name: "Accept all" }).click();
    const { consentId } = await state(page);

    expect(await crumbCookies(page)).toEqual([".shared.localhost"]);
    expect(await page.evaluate(() => localStorage.getItem("crumb"))).toBeNull();
    await page.goto(server.url("http://shop.shared.localhost/product"), { waitUntil: "load" });
    await firstPartyCookie(page, "_ga");
    await settle(page);
    expect(await banner(page).count()).toBe(0);
    expect(await state(page)).toMatchObject({ consentId, choices: { functional: true, analytics: true, marketing: true } });
    expect(server.beacons).toHaveLength(1);
  });

  test("the newest choice wins over a host's own cookie from before sharing", async () => {
    const server = await serve();
    servers.push(server);
    const context = await browser.newContext();
    const page = await context.newPage();
    pages.push(page);
    // A month old: an accepted choice is asked again after a year.
    const old = `3f2b8c1e-7a4d-4e9b-9c2a-5d6e7f8a9b0c.1.1.${Math.floor(Date.now() / 1000) - 30 * 86400}.functional+analytics+marketing.fxshared.0`;
    await context.addCookies([{ name: "crumb", value: old, url: server.url("http://www.shared.localhost/") }]);
    await page.goto(server.url("http://www.shared.localhost/"), { waitUntil: "load" });
    expect((await state(page)).choices).toEqual({ functional: true, analytics: true, marketing: true });

    // The old choice ran the tags, so revoking them reloads the page.
    await Promise.all([page.waitForEvent("load"), page.evaluate(() => (window as unknown as { crumb: { rejectAll(): void } }).crumb.rejectAll())]);
    expect((await state(page)).choices).toEqual({ functional: false, analytics: false, marketing: false });
    await page.goto(server.url("http://shop.shared.localhost/"), { waitUntil: "load" });
    expect((await state(page)).choices).toEqual({ functional: false, analytics: false, marketing: false });
  });

  test("a test environment's choice and production's never meet, though production shares its cookie (0026)", async () => {
    // Cookies ignore ports, so two fixture servers share the browser's cookies: production on one, on the other the
    // test environment the control plane publishes, with a state name of its own and no cookieDomain.
    const production = await serve();
    const test = await serve({ edit: ({ cookieDomain: _, ...config }) => ({ ...config, state: "crumb-fxsharedtest" }) });
    servers.push(production, test);
    const page = await (await browser.newContext()).newPage();
    pages.push(page);
    const choices = async () => (await state(page)).choices;
    const none = { functional: false, analytics: false, marketing: false };
    const all = { functional: true, analytics: true, marketing: true };

    await page.goto(test.url("http://shop.shared.localhost/"), { waitUntil: "load" });
    await banner(page).getByRole("button", { name: "Reject all" }).click();
    await page.goto(production.url("http://www.shared.localhost/"), { waitUntil: "load" });
    await banner(page).waitFor();
    await banner(page).getByRole("button", { name: "Accept all" }).click();

    await page.goto(test.url("http://shop.shared.localhost/"), { waitUntil: "load" });
    await settle(page);
    expect(await banner(page).count()).toBe(0);
    expect(await choices()).toEqual(none);
    await page.goto(production.url("http://shop.shared.localhost/"), { waitUntil: "load" });
    expect(await choices()).toEqual(all);
    const cookies = (await page.context().cookies()).filter(({ name }) => name.startsWith("crumb"));
    expect(cookies.map(({ name, domain }) => `${name} ${domain}`).sort()).toEqual(["crumb .shared.localhost", "crumb-fxsharedtest shop.shared.localhost"]);
  });

  test("a page outside the shared domain keeps a cookie of its own", async () => {
    const { page } = await visit("http://shop.localhost/", { edit: (config) => ({ ...config, cookieDomain: "shared.localhost" }) });
    await banner(page).getByRole("button", { name: "Reject all" }).click();

    expect(await crumbCookies(page)).toEqual(["shop.localhost"]);
    expect(await page.evaluate(() => localStorage.getItem("crumb"))).not.toBeNull();
  });
});

describe("settings button", () => {
  const button = (page: Page) => page.locator("[data-crumb-button]").getByRole("button", { name: "Change cookie choices" });

  test("shows after a choice, in its corner, and opens the settings layer", async () => {
    const { server, page } = await visit("http://www.shared.localhost/");
    await settle(page);
    expect(await page.locator("[data-crumb-button]").count()).toBe(0);

    await banner(page).getByRole("button", { name: "Reject all" }).click();
    const box = await button(page).boundingBox();
    expect(box && box.x < 40 && box.y > 600 && box.width >= 44 && box.height >= 44).toBe(true);
    await button(page).click();
    await page.getByRole("dialog").getByRole("switch", { name: "Analytics" }).check();
    await page.getByRole("dialog").getByRole("button", { name: "Save choices" }).click();
    expect((await state(page)).choices).toEqual({ functional: false, analytics: true, marketing: false });
    expect(await button(page).isVisible()).toBe(true);

    await page.goto(server.url("http://shop.shared.localhost/product"), { waitUntil: "load" });
    await button(page).waitFor();
  });

  test("loads without the UI chunk for a visitor who chose", async () => {
    const { page } = await visit("http://shop.localhost/", { edit: (config) => ({ ...config, theme: { ...config.theme, settingsButton: "bottom-left" } }) });
    await banner(page).getByRole("button", { name: "Reject all" }).click();
    await page.reload({ waitUntil: "load" });
    await button(page).waitFor();
    const chunks = () => page.evaluate(() => performance.getEntriesByType("resource").flatMap(({ name }) => /crumb-(\w+)\./.exec(name)?.[1] ?? []));
    expect(await chunks()).toEqual(["button"]);
    await button(page).click();
    await page.getByRole("dialog").waitFor();
    expect(await chunks()).toEqual(["button", "ui"]);
  });

  test("sits flush against an edge, or at its margins from the side and the bottom", async () => {
    const place = async (theme: Pick<Config["theme"], "settingsButton" | "settingsButtonMargin">) => {
      const { page } = await visit("http://www.shared.localhost/", { edit: (config) => ({ ...config, theme: { ...config.theme, ...theme } }) });
      await banner(page).getByRole("button", { name: "Reject all" }).click();
      const box = await button(page).boundingBox();
      const view = page.viewportSize();
      if (!box || !view) throw new Error("no settings button");
      return { left: box.x, right: view.width - box.x - box.width, bottom: view.height - box.y - box.height };
    };

    expect(await place({ settingsButton: "edge-left" })).toMatchObject({ left: 0, bottom: 12 });
    expect(await place({ settingsButton: "edge-right", settingsButtonMargin: [40, 200] })).toMatchObject({ right: 0, bottom: 200 });
    expect(await place({ settingsButton: "bottom-right", settingsButtonMargin: [40, 24] })).toMatchObject({ right: 40, bottom: 24 });
  });

  test("shows the crumb mark, or a cookie when the theme asks for it", async () => {
    const path = async (icon?: "cookie") => {
      const { page } = await visit("http://www.shared.localhost/", {
        edit: (config) => ({ ...config, theme: { ...config.theme, settingsButton: "bottom-left", ...(icon && { settingsButtonIcon: icon }) } }),
      });
      await banner(page).getByRole("button", { name: "Reject all" }).click();
      return button(page).locator("path").getAttribute("stroke-width");
    };
    expect([await path(), await path("cookie")]).toEqual(["4.5", "6"]);
  });

  test("lies one level under the banner", async () => {
    const { page } = await visit("http://shop.localhost/", { edit: (config) => ({ ...config, theme: { ...config.theme, settingsButton: "bottom-left" } }) });
    const level = (element: Element) => Number(getComputedStyle(element).zIndex);
    const layer = await banner(page).evaluate(level);
    await banner(page).getByRole("button", { name: "Reject all" }).click();
    expect(layer - (await button(page).evaluate(level))).toBe(1);
  });

  test("is not shown on a page with the cookie information, nor without the theme option", async () => {
    const { server, page } = await visit("http://managed.localhost/", {
      edit: (config) => (config.project === "fxmanaged" ? { ...config, theme: { ...config.theme, settingsButton: "bottom-right" } } : config),
    });
    await banner(page).getByRole("button", { name: "Accept all" }).click();
    await button(page).waitFor();
    await page.goto(server.url("http://managed.localhost/privacy"), { waitUntil: "load" });
    await page.locator("[data-crumb-cookies] time").waitFor();
    await settle(page);
    expect(await page.locator("[data-crumb-button]").count()).toBe(0);

    await page.goto(server.url("http://shop.localhost/"), { waitUntil: "load" });
    await banner(page).getByRole("button", { name: "Accept all" }).click();
    await settle(page);
    expect(await page.locator("[data-crumb-button]").count()).toBe(0);
  });
});

describe("language switcher", () => {
  test("is a globe that draws the banner again in the picked language and keeps focus on the switcher", async () => {
    const { page } = await visit("http://shop.localhost/", { edit: (config) => ({ ...config, theme: { ...config.theme, languageSwitcher: true } }) });
    const switcher = banner(page).getByRole("combobox", { name: "Language" });
    expect(await switcher.locator("option").allTextContents()).toEqual(["Deutsch", "English"]);
    expect(await banner(page).locator(".language svg").isVisible()).toBe(true);

    await switcher.selectOption("de");
    await banner(page).getByRole("button", { name: "Alle ablehnen" }).waitFor();
    expect(await banner(page).getByRole("combobox", { name: "Sprache" }).evaluate((select) => select === (select.getRootNode() as ShadowRoot).activeElement)).toBe(true);
    expect(await banner(page).getByRole("button", { name: "Reject all" }).count()).toBe(0);
  });

  test("in the settings layer on its own, keeps that layer open", async () => {
    const { page } = await visit("http://shop.localhost/", { edit: (config) => ({ ...config, theme: { ...config.theme, languageSwitcher: true } }) });
    await banner(page).getByRole("button", { name: "Reject all" }).click();
    await page.evaluate(() => (window as unknown as { crumb: CrumbApi }).crumb.open());
    await page.getByRole("dialog").getByRole("combobox").selectOption("de");
    await settle(page);
    expect(await page.getByRole("dialog").getAttribute("lang")).toBe("de");
  });

  test("is not shown without the theme option", async () => {
    const { page } = await visit("http://shop.localhost/");
    await banner(page).getByRole("button", { name: "Reject all" }).waitFor();
    expect(await banner(page).getByRole("combobox").count()).toBe(0);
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
    await context.route("**/l/fxshop.v3/b/en.json", (route) => {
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
    const { server, page, texts, variantTexts } = await visitVariant(`${id}.2.2.${Math.floor(Date.now() / 1000)}.functional+analytics+marketing.fxshop.0`);
    await settle(page);
    expect(await banner(page).count()).toBe(0);
    await page.evaluate(() => (window as unknown as { crumb: { open(): void } }).crumb.open());
    await settle(page);
    const settings = page.getByRole("dialog");
    await expect(settings.locator(".title").textContent()).resolves.toBe(texts.banner.settings);
    await settings.getByRole("button", { name: "Save choices" }).click();
    await settle(page);
    expect(server.beacons).toHaveLength(1);
    expect(server.beacons[0]?.body).not.toHaveProperty("variant");
    expect(variantTexts).toEqual([]);
  });
});

describe("Microsoft UET Consent Mode", () => {
  const edit = (config: Config): Config => (config.project === "fxshop" ? { ...config, uet: ["meta-pixel"] } : config);
  const uetq = (page: Page) => page.evaluate(() => (window as unknown as { uetq?: unknown[] }).uetq);
  const denied = ["consent", "default", { ad_storage: "denied" }];

  test("denies ad_storage by default and mirrors the UET service's category on every choice", async () => {
    const { server, page } = await visit("http://shop.localhost/", { edit });
    await banner(page).waitFor();
    expect(await uetq(page)).toEqual(denied);

    await banner(page).getByRole("button", { name: "Reject all" }).click();
    expect(await uetq(page)).toEqual([...denied, "consent", "update", { ad_storage: "denied" }]);
    await page.evaluate(() => (window as unknown as { crumb: { accept(categories: string[]): void } }).crumb.accept(["marketing"]));
    expect((await uetq(page))?.slice(-3)).toEqual(["consent", "update", { ad_storage: "granted" }]);

    // A returning visitor whose choice allows it gets the update right after the default.
    await page.goto(server.url("http://shop.localhost/product"), { waitUntil: "load" });
    expect(await uetq(page)).toEqual([...denied, "consent", "update", { ad_storage: "granted" }]);
  });

  test("a project without UET services gets no UET code", async () => {
    const { page } = await visit("http://shop.localhost/");
    await banner(page).waitFor();
    expect(await uetq(page)).toBeUndefined();
  });
});
