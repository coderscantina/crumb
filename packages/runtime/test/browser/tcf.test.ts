/**
 * The TCF core in Chromium: the CMP API, the TC and Additional Consent strings of each choice, what counts as a stored
 * choice, publisher restrictions, shared consent, limited ads and Consent Mode. Tests carry the requirement of
 * docs/tcf.md they prove and, where there is one, the check of IAB's controls catalogue for TCF Policies 5.0.b
 * ("CC tech" for its technical checks, "CC pol" for its policy checks).
 */
import { afterAll, afterEach, beforeAll, describe, expect, test } from "bun:test";
import { type Browser, chromium, type Page } from "playwright";
import type { PingReturn } from "../../src/tcf/api.ts";
import { day, encode, type TcModel } from "../../src/tcf/tcstring.ts";
import { readFixture } from "../../../fixtures/src/index.ts";
import { banner } from "./harness.ts";
import { call, cleanup, crumb, dataLayer, decoded, events, settingsLayer, tcData, until, visit } from "./tcf-harness.ts";

let browser: Browser;

beforeAll(async () => {
  browser = await chromium.launch();
});
afterEach(cleanup);
afterAll(() => browser.close());

const BLOG = "http://blog-tcf.localhost/";
/** The tcf-google fixture: restrictions on purposes 2 and 7, ad tech providers 70, 89 and 108, the ads tag left to TCF. */
const ADS = "http://ads-tcf.localhost/";
const stored = (page: Page) => page.evaluate(() => localStorage.getItem("crumb-tcf"));
const requested = (page: Page) => {
  const urls: string[] = [];
  page.on("request", (request) => urls.push(request.url()));
  return urls;
};
/** The TC string a visitor of the blog fixture would hold after Accept all, changed by `change`. */
const tcStringWith = (change: Partial<TcModel>): string =>
  encode({
    updated: day(new Date()),
    cmpId: 4095,
    cmpVersion: 1,
    consentScreen: 1,
    consentLanguage: "en",
    vendorListVersion: 172,
    policyVersion: 5,
    specialFeatureOptins: [1],
    purposeConsents: [1, 3, 4],
    purposeLegitimateInterests: [2, 7, 8, 9, 10],
    publisherCC: "AT",
    vendorConsents: [8, 21, 755],
    vendorLegitimateInterests: [8, 21, 755],
    restrictions: [],
    disclosedVendors: [8, 21, 755],
    ...change,
  });

describe("loading", () => {
  test("a non-TCF site loads no TCF code: no core in the project file, no layers request, no locator frame", async () => {
    for (const url of ["http://shop.localhost/", "http://blog.localhost/"]) {
      const context = await browser.newContext();
      const page = await context.newPage();
      const urls = requested(page);
      const project = page.waitForResponse((response) => /\/p_\w+\.v\d+\.js/.test(response.url())).then((response) => response.text());
      await visit(browser, url, { page });
      await banner(page).waitFor();

      expect(urls.filter((request) => request.includes("crumb-tcf") || request.includes("tcf-core"))).toEqual([]);
      expect(await project).not.toContain("__tcfapi");
      expect(await page.evaluate(() => typeof (window as unknown as { __tcfapi?: unknown }).__tcfapi)).toBe("undefined");
      expect(await page.evaluate(() => document.querySelector("iframe[name=__tcfapiLocator]"))).toBeNull();
      await context.close();
    }
  });

  test("A1: the CMP API is loaded before any tag runs, with the locator frame, and needs no request of its own", async () => {
    const context = await browser.newContext();
    const page = await context.newPage();
    const urls = requested(page);
    // Pings as soon as the parser adds the element after the crumb tag, where a vendor tag in <head> would run.
    await page.addInitScript(() => {
      new MutationObserver((_records, observer) => {
        const api = (window as unknown as { __tcfapi?: (command: string, version: number, callback: (ping: unknown) => void) => void }).__tcfapi;
        if (!document.querySelector("script[src*='p_']") || !api) return;
        observer.disconnect();
        api("ping", 2, (ping) => ((window as unknown as { __firstPing: unknown }).__firstPing = ping));
      }).observe(document, { childList: true, subtree: true });
    });
    await visit(browser, BLOG, { page });
    await banner(page).waitFor();

    expect(await page.evaluate(() => (window as unknown as { __firstPing: PingReturn }).__firstPing)).toEqual({
      gdprApplies: true,
      cmpLoaded: true,
      cmpStatus: "loaded",
      displayStatus: "hidden",
      apiVersion: "2.2",
      cmpVersion: 1,
      cmpId: 4095,
      gvlVersion: 172,
      tcfPolicyVersion: 5,
    });
    expect(urls.filter((request) => request.includes("tcf-core"))).toEqual([]);
    expect(await page.evaluate(() => document.querySelector<HTMLIFrameElement>("iframe[name=__tcfapiLocator]")?.hidden)).toBe(true);
    expect((await call<PingReturn>(page, "ping"))[0]).toMatchObject({ cmpLoaded: true, displayStatus: "visible" });
    await context.close();
  });

  test("CC tech 4, A2: refuses version 1, unknown commands and unknown listeners", async () => {
    const { page } = await visit(browser, BLOG);
    await until(page, "cmpuishown");

    expect(await call(page, "ping", 1)).toEqual([null, false]);
    expect(await call(page, "getVendorList")).toEqual([null, false]);
    expect(await call(page, "removeEventListener", 2, 99)).toEqual([false, false]);
    expect(await call(page, "removeEventListener", 2, 1)).toEqual([true, true]);
  });

  test("A3: addEventListener calls back in the registration tick with its listener ID, before the layers have loaded", async () => {
    let release = (): void => undefined;
    const held = new Promise<void>((resolve) => (release = resolve));
    const { page } = await visit(browser, BLOG, {
      // The texts the layers need stay on the way, as on a slow connection.
      before: (page) => page.route("**/l/**/*.json", async (route) => (await held, route.continue())),
    });

    const registered = await page.evaluate(() => {
      let answer: unknown;
      (window as unknown as { __tcfapi: (command: string, version: number, callback: (data: unknown, success: boolean) => void) => void }).__tcfapi(
        "addEventListener",
        2,
        (data, success) => (answer ??= { data, success }),
      );
      // Read in the same tick as the call.
      return answer as { data: Record<string, unknown>; success: boolean } | undefined;
    });
    expect(registered?.success).toBe(true);
    expect(registered?.data).toMatchObject({
      listenerId: 2,
      eventStatus: "cmpuishown",
      cmpStatus: "loaded",
      gdprApplies: true,
      tcString: "",
      cmpId: 4095,
      cmpVersion: 1,
      tcfPolicyVersion: 5,
      publisherCC: "AT",
      purpose: { consents: {}, legitimateInterests: {} },
      vendor: { consents: {}, legitimateInterests: {}, disclosedVendors: {} },
    });
    expect((await call<PingReturn>(page, "ping"))[0]).toMatchObject({ cmpStatus: "loaded", displayStatus: "hidden" });
    expect(await events(page)).toEqual([{ eventStatus: "cmpuishown", tcString: "", listenerId: 1 }]);

    release();
    const shown = await until(page, "cmpuishown");
    expect(decoded(shown.tcString).vendorLegitimateInterests).toEqual([8, 21, 755]);
  });

  test("A3, E2: a TCF project asks no region lookup and is opt-in in an opt-out region, GPC or not", async () => {
    const context = await browser.newContext();
    const page = await context.newPage();
    const urls = requested(page);
    // The fixture's policy makes US-CA opt-out.
    await visit(browser, BLOG, { page, serve: { lookupRegion: "US-CA" } });
    await banner(page).waitFor();
    expect(urls.filter((request) => request.includes("/region"))).toEqual([]);
    await context.close();

    const { server, page: californian } = await visit(browser, BLOG, { serve: { region: "US-CA" } });
    await californian.addInitScript(() => Object.defineProperty(Navigator.prototype, "globalPrivacyControl", { get: () => true }));
    await californian.reload({ waitUntil: "load" });
    await until(californian, "cmpuishown");

    expect(await crumb(californian, (crumb) => crumb.state())).toMatchObject({ mode: "opt-in", region: "US-CA", consentId: null, choices: { marketing: false } });
    await expect(banner(californian).getByRole("button", { name: "Accept all" }).count()).resolves.toBe(1);
    await expect(banner(californian).getByRole("button", { name: "Close" }).count()).resolves.toBe(0);
    expect(server.beacons).toEqual([]);
    expect((await tcData(californian)).purpose.consents).toEqual({});
  });

  test("A5: the deprecated getTCData answers with the TC data, for the asked vendors only when given", async () => {
    const { page } = await visit(browser, BLOG);
    await banner(page).getByRole("button", { name: "Accept all" }).click();
    const done = await until(page, "useractioncomplete");

    const data = await tcData(page);
    expect(data).toMatchObject({ tcString: done.tcString, eventStatus: "useractioncomplete", cmpStatus: "loaded", isServiceSpecific: true });
    expect(data.listenerId).toBeUndefined();
    expect(data.vendor.consents).toEqual({ 8: true, 21: true, 755: true });
    const [some, success] = await call<typeof data>(page, "getTCData", 2, [755, 12]);
    expect(success).toBe(true);
    expect(some.vendor.consents).toEqual({ 755: true });
    expect(some.vendor.legitimateInterests).toEqual({ 755: true });
  });
});

describe("choices", () => {
  test("CC tech 1, A9: before a choice no TC string, then legitimate interests only; Accept all: everything the vendors declare", async () => {
    const { server, page } = await visit(browser, BLOG);
    const shown = await until(page, "cmpuishown");
    expect((await events(page)).map((event) => [event.eventStatus, event.tcString && "a TC string"])).toEqual([
      ["cmpuishown", ""],
      ["cmpuishown", "a TC string"],
    ]);
    expect(decoded(shown.tcString)).toEqual({
      cmpId: 4095,
      vendorListVersion: 172,
      policyVersion: 5,
      isServiceSpecific: true,
      publisherCountryCode: "AT",
      purposeConsents: [],
      purposeLegitimateInterests: [2, 7, 8, 9, 10],
      specialFeatureOptins: [],
      vendorConsents: [],
      vendorLegitimateInterests: [8, 21, 755],
      vendorsDisclosed: [8, 21, 755],
      restrictions: {},
    });
    // Showing the banner stores nothing: only a choice does.
    expect(await stored(page)).toBeNull();

    await banner(page).getByRole("button", { name: "Accept all" }).click();
    const done = await until(page, "useractioncomplete");
    expect(decoded(done.tcString)).toMatchObject({
      purposeConsents: [1, 3, 4],
      purposeLegitimateInterests: [2, 7, 8, 9, 10],
      specialFeatureOptins: [1],
      vendorConsents: [8, 21, 755],
      vendorLegitimateInterests: [8, 21, 755],
      vendorsDisclosed: [8, 21, 755],
    });
    expect(await stored(page)).toBe(done.tcString);
    expect(server.beacons.map((beacon) => [beacon.valid, beacon.body])).toEqual([[true, expect.objectContaining({ tcString: done.tcString })]]);
    expect(server.beacons[0]?.body).not.toHaveProperty("acString");
  });

  test("a returning visitor gets tcloaded with the stored TC string, no banner and no request for the layers", async () => {
    const { server, page } = await visit(browser, BLOG);
    await banner(page).getByRole("button", { name: "Accept all" }).click();
    await until(page, "useractioncomplete");
    const kept = await stored(page);
    const urls = requested(page);
    await visit(browser, "http://blog-tcf.localhost/post", { server, page });
    await page.waitForTimeout(500);

    expect(await events(page)).toEqual([{ eventStatus: "tcloaded", tcString: kept ?? "", listenerId: 1 }]);
    expect(await banner(page).count()).toBe(0);
    expect((await call<PingReturn>(page, "ping"))[0]).toMatchObject({ displayStatus: "hidden" });
    expect(urls.filter((request) => request.includes("crumb-tcf"))).toEqual([]);
    // The ad signals are there before any tag runs: the default, then the TCF choices for Google.
    expect((await dataLayer(page)).slice(0, 2)).toEqual([
      ["consent", "default", expect.objectContaining({ ad_storage: "denied", analytics_storage: "granted" })],
      ["consent", "update", { ad_storage: "granted", ad_user_data: "granted", ad_personalization: "granted" }],
    ]);
  });

  test("CC tech 2, A11: Reject all withholds every consent and objects to every legitimate interest", async () => {
    const { page } = await visit(browser, BLOG);
    await banner(page).getByRole("button", { name: "Reject all" }).click();
    const done = await until(page, "useractioncomplete");

    expect(decoded(done.tcString)).toMatchObject({
      purposeConsents: [],
      purposeLegitimateInterests: [],
      specialFeatureOptins: [],
      vendorConsents: [],
      vendorLegitimateInterests: [],
      vendorsDisclosed: [8, 21, 755],
    });
  });

  test("CC tech 3: the API returns an updated TC string that matches the choices saved in the settings layer", async () => {
    const { page } = await visit(browser, BLOG);
    await banner(page).getByRole("button", { name: /^Partners \(3\)$/ }).click();
    const settings = settingsLayer(page);
    await settings.getByRole("switch", { name: "Store and/or access information on a device: Consent" }).check();
    await settings.getByRole("switch", { name: "Google Advertising Products: Consent" }).check();
    await settings.getByRole("switch", { name: "Emerse Sverige AB: Legitimate interest" }).uncheck();
    await settings.getByRole("button", { name: "Save choices" }).click();
    const done = await until(page, "useractioncomplete");

    expect(decoded(done.tcString)).toMatchObject({
      purposeConsents: [1],
      purposeLegitimateInterests: [2, 7, 8, 9, 10],
      specialFeatureOptins: [],
      vendorConsents: [755],
      vendorLegitimateInterests: [21, 755],
    });
    const data = await tcData(page);
    expect(data.tcString).toBe(done.tcString);
    expect(data.purpose.consents).toEqual({ 1: true });
    expect(data.vendor.consents).toEqual({ 8: false, 21: false, 755: true });
    expect(data.vendor.legitimateInterests).toEqual({ 8: false, 21: true, 755: true });
  });
});

describe("signal integrity", () => {
  test("A10: the crumb API cannot grant consent on a TCF project: acceptAll and accept open the banner, rejectAll works", async () => {
    const { server, page } = await visit(browser, BLOG);
    await until(page, "cmpuishown");
    await crumb(page, (crumb) => crumb.acceptAll());
    await crumb(page, (crumb) => crumb.accept(["functional", "analytics", "marketing"]));
    // The second argument is the banner's own, for a save of the settings layer.
    await crumb(page, (crumb) => crumb.accept(["functional", "analytics", "marketing"], true));
    await page.waitForTimeout(300);

    expect(await banner(page).getByRole("button", { name: "Accept all" }).isVisible()).toBe(true);
    expect(server.beacons).toEqual([]);
    expect(await stored(page)).toBeNull();
    expect(await crumb(page, (crumb) => crumb.state())).toMatchObject({ consentId: null, choices: { functional: false, analytics: false, marketing: false } });
    expect((await events(page)).map((event) => event.eventStatus)).toEqual(["cmpuishown", "cmpuishown"]);

    await crumb(page, (crumb) => crumb.rejectAll());
    const rejected = await until(page, "useractioncomplete");
    expect(decoded(rejected.tcString)).toMatchObject({ purposeConsents: [], vendorConsents: [], purposeLegitimateInterests: [], vendorLegitimateInterests: [] });
    expect(server.beacons).toHaveLength(1);

    // After a choice they open the settings layer, and still grant nothing.
    await crumb(page, (crumb) => crumb.acceptAll());
    await settingsLayer(page).waitFor();
    expect(server.beacons).toHaveLength(1);
    expect((await tcData(page)).tcString).toBe(rejected.tcString);
    expect(await crumb(page, (crumb) => crumb.state().choices)).toEqual({ functional: false, analytics: false, marketing: false });
  });

  test("A10: a lost TC string asks again instead of being rebuilt from the categories", async () => {
    const { server, page } = await visit(browser, BLOG);
    await banner(page).getByRole("button", { name: "Accept all" }).click();
    await until(page, "useractioncomplete");
    await page.evaluate(() => localStorage.removeItem("crumb-tcf"));
    await visit(browser, BLOG, { server, page });
    const shown = await until(page, "cmpuishown");

    expect(await banner(page).getByRole("button", { name: "Accept all" }).isVisible()).toBe(true);
    expect((await events(page)).map((event) => event.eventStatus)).toEqual(["cmpuishown", "cmpuishown"]);
    expect(decoded(shown.tcString)).toMatchObject({ purposeConsents: [], vendorConsents: [] });
    expect(await stored(page)).toBeNull();
    // The categories stored with the lost string do not count either: nothing runs and nothing is granted.
    expect(await crumb(page, (crumb) => crumb.state().choices)).toEqual({ functional: false, analytics: false, marketing: false });
    expect(await page.locator('script[data-crumb="ga4"]').getAttribute("type")).toBe("text/plain");
    expect((await dataLayer(page)).every(([, , signals]) => Object.values(signals as Record<string, string>).every((value) => value === "denied"))).toBe(true);
    expect(server.beacons).toHaveLength(1);
  });

  const invalid: [string, Partial<TcModel>][] = [
    ["A12: a TC string of another CMP", { cmpId: 10 }],
    ["A12: a TC string of another policy version", { policyVersion: 4 }],
    ["A12, CC tech 12: a TC string with a signal for a vendor the project no longer has", { vendorConsents: [8, 21, 52, 755], disclosedVendors: [8, 21, 52, 755] }],
    ["D1: a TC string older than the wait after an accepted choice, 365 days", { updated: day(new Date(Date.now() - 365 * 86400_000)) }],
    ["A13, CC tech 7: a TC string from a vendor list before the penultimate", { vendorListVersion: 170 }],
  ];
  for (const [name, change] of invalid) {
    test(`${name} asks again`, async () => {
      const { server, page } = await visit(browser, BLOG);
      await banner(page).getByRole("button", { name: "Accept all" }).click();
      await until(page, "useractioncomplete");
      await page.evaluate((value) => localStorage.setItem("crumb-tcf", value), tcStringWith(change));
      await visit(browser, BLOG, { server, page });
      const shown = await until(page, "cmpuishown");

      expect(await banner(page).getByRole("button", { name: "Accept all" }).isVisible()).toBe(true);
      expect((await events(page)).some((event) => event.eventStatus === "tcloaded")).toBe(false);
      expect(decoded(shown.tcString)).toMatchObject({ cmpId: 4095, policyVersion: 5, purposeConsents: [], vendorConsents: [], vendorsDisclosed: [8, 21, 755] });
    });
  }

  test("A13, CC tech 7: a TC string from the penultimate vendor list is kept", async () => {
    const { server, page } = await visit(browser, BLOG);
    await banner(page).getByRole("button", { name: "Accept all" }).click();
    await until(page, "useractioncomplete");
    const penultimate = tcStringWith({ vendorListVersion: 171 });
    await page.evaluate((value) => localStorage.setItem("crumb-tcf", value), penultimate);
    await visit(browser, BLOG, { server, page });
    await page.waitForTimeout(300);

    expect(await events(page)).toEqual([{ eventStatus: "tcloaded", tcString: penultimate, listenerId: 1 }]);
  });

  test("D1: a TC string one day inside the wait is kept", async () => {
    const { server, page } = await visit(browser, BLOG);
    await banner(page).getByRole("button", { name: "Accept all" }).click();
    await until(page, "useractioncomplete");
    const aged = tcStringWith({ updated: day(new Date(Date.now() - 364 * 86400_000)) });
    await page.evaluate((value) => localStorage.setItem("crumb-tcf", value), aged);
    await visit(browser, BLOG, { server, page });
    await page.waitForTimeout(300);

    expect(await events(page)).toEqual([{ eventStatus: "tcloaded", tcString: aged, listenerId: 1 }]);
    expect(await banner(page).count()).toBe(0);
  });

  test("A4: displayStatus follows the layers, and a layer closed without a choice goes back to the standing one", async () => {
    const { server, page } = await visit(browser, BLOG);
    const display = async () => (await call<PingReturn>(page, "ping"))[0].displayStatus;
    await until(page, "cmpuishown");
    expect(await display()).toBe("visible");
    // The settings layer closes over the first layer, which still asks.
    await banner(page).getByRole("button", { name: "Choose what to allow" }).click();
    await settingsLayer(page).getByRole("button", { name: "Close" }).click();
    await banner(page).getByRole("button", { name: "Accept all" }).waitFor();
    expect(await display()).toBe("visible");

    await banner(page).getByRole("button", { name: "Accept all" }).click();
    const done = await until(page, "useractioncomplete");
    expect(await display()).toBe("hidden");

    await visit(browser, BLOG, { server, page });
    await page.locator("[data-crumb-button] button").click();
    await settingsLayer(page).waitFor();
    expect(await display()).toBe("visible");
    expect((await tcData(page)).eventStatus).toBe("cmpuishown");
    await page.keyboard.press("Escape");
    await page.waitForFunction(() => !document.querySelector("[data-crumb-banner]"));

    expect(await display()).toBe("hidden");
    expect((await events(page)).map((event) => [event.eventStatus, event.tcString === done.tcString])).toEqual([
      ["tcloaded", true],
      ["cmpuishown", true],
      ["tcloaded", true],
    ]);
  });
});

describe("publisher restrictions", () => {
  test("A17: purposes the publisher requires consent for are restricted for the flexible vendors, in the TC string, in TCData and in the layers", async () => {
    const { server, page } = await visit(browser, ADS);
    const shown = await until(page, "cmpuishown");
    const restrictions = { "2:1": [8, 21, 755], "7:1": [21, 755] };

    // Purpose 2 has no vendor left on legitimate interest; vendor 8 does not declare purpose 7 flexible and keeps it.
    expect(decoded(shown.tcString)).toMatchObject({ purposeConsents: [], purposeLegitimateInterests: [7, 8, 9, 10], restrictions });
    expect((await tcData(page)).publisher.restrictions).toEqual({ 2: { 8: 1, 21: 1, 755: 1 }, 7: { 21: 1, 755: 1 } });

    await banner(page).getByRole("button", { name: /^Partners \(3\)$/ }).click();
    const settings = settingsLayer(page);
    const limited = "Use limited data to select advertising";
    expect(await settings.getByRole("switch", { name: `${limited}: Consent` }).isChecked()).toBe(false);
    expect(await settings.getByRole("switch", { name: `${limited}: Legitimate interest` }).count()).toBe(0);
    expect(await settings.getByRole("switch", { name: "Measure advertising performance: Legitimate interest" }).isChecked()).toBe(true);
    const tradeDesk = settings.locator("#crumb-tcf-vendors + ul > li", { hasText: "The UK Trade Desk Ltd" });
    await tradeDesk.locator("summary").first().click();
    expect(await tradeDesk.locator("details p").first().textContent()).toContain(`Consent: Store and/or access information on a device (99 days), ${limited} (365 days)`);
    expect(await tradeDesk.locator("details p").nth(1).textContent()).toBe("Legitimate interest: Develop and improve services (99 days)");

    await settings.getByRole("button", { name: "Accept all" }).click();
    const done = await until(page, "useractioncomplete");
    const reference = await readFixture("Beacon", "beacons/tcf-google-accept.json");
    const ours = decoded(done.tcString);
    const theirs = decoded(reference.tcString ?? "");
    expect(ours).toMatchObject({ purposeConsents: theirs.purposeConsents, purposeLegitimateInterests: theirs.purposeLegitimateInterests, vendorConsents: theirs.vendorConsents, restrictions });
    // The reference wrote purpose 2's vendors as the range 8 to 21; limited to the project's vendors they are the same.
    expect(Object.fromEntries(Object.entries(theirs.restrictions).map(([key, vendors]) => [key, vendors.filter((id) => [8, 21, 755].includes(id))]))).toEqual(restrictions);
    expect(server.beacons.map((beacon) => beacon.valid)).toEqual([true]);
  });

  test("A17, F2: Google's ad signals need consent for a purpose the publisher restricted, whatever its legitimate interest says", async () => {
    const { page } = await visit(browser, ADS);
    await banner(page).getByRole("button", { name: /^Partners \(3\)$/ }).click();
    const settings = settingsLayer(page);
    for (const toggle of await settings.locator("[data-tcf]").all()) {
      // Everything on but consent to purpose 7; its legitimate interest stays on for the vendor that keeps it.
      await ((await toggle.getAttribute("data-tcf")) === "p7" ? toggle.uncheck() : toggle.check());
    }
    await settings.getByRole("button", { name: "Save choices" }).click();
    const done = await until(page, "useractioncomplete");

    expect(decoded(done.tcString)).toMatchObject({ purposeConsents: [1, 2, 3, 4], purposeLegitimateInterests: [7, 8, 9, 10], vendorConsents: [8, 21, 755] });
    expect((await dataLayer(page)).at(-1)).toEqual(["consent", "update", { ad_storage: "granted", ad_user_data: "denied", ad_personalization: "granted" }]);
  });
});

describe("Additional Consent", () => {
  test("B1, B3: TCData carries the AC string beside the TC string, disclosed before a choice and consented after Accept all", async () => {
    const { server, page } = await visit(browser, ADS);
    const shown = await until(page, "cmpuishown");
    expect((await events(page))[0]).toEqual({ eventStatus: "cmpuishown", tcString: "", listenerId: 1 });
    expect(shown.addtlConsent).toBe("2~~dv.70.89.108");

    await banner(page).getByRole("button", { name: "Accept all" }).click();
    const done = await until(page, "useractioncomplete");
    expect(done.addtlConsent).toBe("2~70.89.108~dv.");
    expect((await tcData(page)).addtlConsent).toBe("2~70.89.108~dv.");
    const reference = await readFixture("Beacon", "beacons/tcf-google-accept.json");
    expect(server.beacons.map((beacon) => [beacon.valid, beacon.body])).toEqual([[true, expect.objectContaining({ tcString: done.tcString, acString: reference.acString })]]);
    expect(await stored(page)).toBe(`${done.tcString}~2~70.89.108~dv.`);
  });

  test("B1, B6: single providers are saved, sent and kept; Reject all discloses them all and consents to none", async () => {
    const { server, page } = await visit(browser, ADS);
    await banner(page).getByRole("button", { name: /^Ad partners outside the IAB framework \(3\)$/ }).click();
    const settings = settingsLayer(page);
    await settings.getByRole("switch", { name: "Meta: Consent" }).check();
    await settings.getByRole("button", { name: "Save choices" }).click();
    const done = await until(page, "useractioncomplete");
    expect(done.addtlConsent).toBe("2~89~dv.70.108");
    expect((server.beacons[0]?.body as { acString?: string }).acString).toBe("2~89~dv.70.108");

    await visit(browser, ADS, { server, page });
    await page.waitForTimeout(300);
    expect(await events(page)).toEqual([{ eventStatus: "tcloaded", tcString: done.tcString, listenerId: 1, addtlConsent: "2~89~dv.70.108" }]);
    // The settings layer shows the stored choice again.
    await page.locator("[data-crumb-button] button").click();
    expect(await settingsLayer(page).getByRole("switch", { name: "Meta: Consent" }).isChecked()).toBe(true);
    expect(await settingsLayer(page).getByRole("switch", { name: "Akamai: Consent" }).isChecked()).toBe(false);

    await settingsLayer(page).getByRole("button", { name: "Reject all" }).click();
    await page.waitForFunction(() => (window as unknown as { __events: { eventStatus: string }[] }).__events.at(-1)?.eventStatus === "useractioncomplete");
    expect((await events(page)).at(-1)?.addtlConsent).toBe("2~~dv.70.89.108");
    expect(server.beacons.map((beacon) => beacon.valid)).toEqual([true, true]);
  });
});

describe("limited ads and Consent Mode", () => {
  test("F4: a service left to TCF does not run before a choice and runs after a reject, with no consent signal and the ad signals denied", async () => {
    const context = await browser.newContext();
    const page = await context.newPage();
    const urls = requested(page);
    const tags = () => urls.filter((request) => /(ads|tags|video)\.localhost/.test(request)).map((request) => new URL(request).hostname);
    const { server } = await visit(browser, ADS, { page });
    await banner(page).waitFor();
    await page.waitForTimeout(300);
    expect(tags()).toEqual([]);

    await banner(page).getByRole("button", { name: "Reject all" }).click();
    await page.waitForFunction(() => document.cookie.includes("__gads"));
    await page.waitForTimeout(300);
    // The ads tag runs, and reads from the CMP API that it has no consent. Analytics and the video stay blocked.
    expect([...new Set(tags())]).toEqual(["ads.localhost"]);
    const data = await tcData(page);
    expect(data.eventStatus).toBe("useractioncomplete");
    expect(Object.values(data.purpose.consents)).not.toContain(true);
    expect(data.vendor.consents).toEqual({ 8: false, 21: false, 755: false });
    expect(await crumb(page, (crumb) => crumb.state().choices)).toEqual({ functional: false, analytics: false, marketing: false });
    expect((await dataLayer(page)).filter(([, type]) => type === "update").map(([, , signals]) => Object.values(signals as Record<string, string>)).flat()).not.toContain("granted");

    // The next page view of the same visitor runs it from the start.
    urls.length = 0;
    await visit(browser, ADS, { server, page });
    await page.waitForTimeout(500);
    expect([...new Set(tags())]).toEqual(["ads.localhost"]);
    await context.close();
  });

  test("F4: a service left to TCF gets its ad signals from the TCF choices alone, whatever its category says", async () => {
    const { page } = await visit(browser, ADS);
    await banner(page).getByRole("button", { name: /^Partners \(3\)$/ }).click();
    const settings = settingsLayer(page);
    // Every TCF switch on, every category off.
    for (const toggle of await settings.locator("[data-tcf]").all()) await toggle.check();
    await settings.getByRole("button", { name: "Save choices" }).click();
    await until(page, "useractioncomplete");

    expect(await crumb(page, (crumb) => crumb.state().choices)).toEqual({ functional: false, analytics: false, marketing: false });
    expect((await dataLayer(page)).at(-1)).toEqual(["consent", "update", { ad_storage: "granted", ad_user_data: "granted", ad_personalization: "granted" }]);
  });

  test("F1, F2: ad signals stay denied by default and follow the TCF choices for Google", async () => {
    const { page } = await visit(browser, BLOG);
    expect((await dataLayer(page))[0]).toEqual([
      "consent",
      "default",
      expect.objectContaining({ ad_storage: "denied", ad_user_data: "denied", ad_personalization: "denied", analytics_storage: "denied" }),
    ]);

    await banner(page).getByRole("button", { name: "Accept all" }).click();
    await until(page, "useractioncomplete");
    expect((await dataLayer(page)).at(-1)).toEqual(["consent", "update", { ad_storage: "granted", ad_user_data: "granted", ad_personalization: "granted" }]);
  });

  // Google's table: purpose 1 for ad_storage, 1 and 7 for ad_user_data, 3 and 4 for ad_personalization; 7 may rest on
  // legitimate interest (developers.google.com/tag-platform/security/guides/implement-TCF-strings).
  test("F2: each ad signal follows its own TCF purposes, and purpose 7 may rest on legitimate interest", async () => {
    const { page } = await visit(browser, BLOG);
    await banner(page).getByRole("button", { name: /^Partners \(3\)$/ }).click();
    const settings = settingsLayer(page);
    for (const name of ["Functional", "Analytics", "Marketing"]) await settings.getByRole("switch", { name, exact: true }).check();
    const off = ["p3", "p7"];
    expect(await settings.locator('[data-tcf="l7"]').count()).toBe(1);
    for (const toggle of await settings.locator("[data-tcf]").all()) {
      const key = await toggle.getAttribute("data-tcf");
      await (off.includes(key ?? "") ? toggle.uncheck() : toggle.check());
    }
    await settings.getByRole("button", { name: "Save choices" }).click();
    await until(page, "useractioncomplete");

    expect((await dataLayer(page)).at(-1)).toEqual(["consent", "update", { ad_storage: "granted", ad_user_data: "granted", ad_personalization: "denied" }]);
  });

  test("F2: an objection to Google's legitimate interest denies ad_user_data, though purpose 7's stays on", async () => {
    const { page } = await visit(browser, BLOG);
    await banner(page).getByRole("button", { name: /^Partners \(3\)$/ }).click();
    const settings = settingsLayer(page);
    for (const name of ["Functional", "Analytics", "Marketing"]) await settings.getByRole("switch", { name, exact: true }).check();
    const off = ["p7", "w755"];
    for (const toggle of await settings.locator("[data-tcf]").all()) {
      const key = await toggle.getAttribute("data-tcf");
      await (off.includes(key ?? "") ? toggle.uncheck() : toggle.check());
    }
    await settings.getByRole("button", { name: "Save choices" }).click();
    const done = await until(page, "useractioncomplete");

    const model = decoded(done.tcString);
    expect(model.purposeLegitimateInterests).toContain(7);
    expect(model.vendorLegitimateInterests).not.toContain(755);
    expect(model.vendorConsents).toContain(755);
    expect((await dataLayer(page)).at(-1)).toEqual(["consent", "update", { ad_storage: "granted", ad_user_data: "denied", ad_personalization: "granted" }]);
  });

  test("F2: ad signals stay denied when Google has no consent", async () => {
    const { page } = await visit(browser, BLOG);
    await banner(page).getByRole("button", { name: /^Partners \(3\)$/ }).click();
    const settings = settingsLayer(page);
    for (const name of ["Functional", "Analytics", "Marketing"]) await settings.getByRole("switch", { name, exact: true }).check();
    await settings.getByRole("button", { name: "Save choices" }).click();
    await until(page, "useractioncomplete");

    expect((await dataLayer(page)).at(-1)).toEqual(["consent", "update", { ad_storage: "denied", ad_user_data: "denied", ad_personalization: "denied" }]);
  });
});

describe("test environments (0026)", () => {
  test("a test environment keeps its TC string beside its own state name, apart from production's on the same origin", async () => {
    const { page } = await visit(browser, BLOG, { serve: { edit: (config) => ({ ...config, state: "crumb-fxblogtcftest" }) } });
    await page.evaluate(() => localStorage.setItem("crumb-tcf", "production"));
    await banner(page).getByRole("button", { name: "Accept all" }).click();
    const done = await until(page, "useractioncomplete");

    expect(await page.evaluate(() => localStorage.getItem("crumb-fxblogtcftest-tcf"))).toBe(done.tcString);
    expect(await stored(page)).toBe("production");
  });
});

describe("shared consent", () => {
  const NEWS = "http://news.shared.localhost/";
  const TV = "http://tv.shared.localhost/";

  test("E3: with cookieDomain the TC string lives in the shared cookie, and every subdomain reads and changes the same choice", async () => {
    const { server, page } = await visit(browser, NEWS);
    await banner(page).getByRole("button", { name: "Accept all" }).click();
    const done = await until(page, "useractioncomplete");
    const cookies = () => page.context().cookies();
    const shared = (await cookies()).find((cookie) => cookie.name === "crumb-tcf");

    expect(shared).toMatchObject({ value: done.tcString, domain: ".shared.localhost", path: "/", sameSite: "Lax" });
    // 365 days, like the choice itself.
    expect(Math.round(((shared?.expires ?? 0) - Date.now() / 1000) / 86400)).toBe(365);
    expect(await stored(page)).toBeNull();

    // The other subdomain has the choice without asking, and no storage of its own.
    await visit(browser, TV, { server, page });
    await page.waitForTimeout(300);
    expect(await events(page)).toEqual([{ eventStatus: "tcloaded", tcString: done.tcString, listenerId: 1 }]);
    expect(await banner(page).count()).toBe(0);
    expect(await stored(page)).toBeNull();

    // It can change the choice for the whole group. Revoking reloads the page, since analytics already ran on it.
    await page.locator("[data-crumb-button] button").click();
    await Promise.all([page.waitForEvent("load"), settingsLayer(page).getByRole("button", { name: "Reject all" }).click()]);
    await page.waitForFunction(() => (window as unknown as { __events: unknown[] }).__events.length > 0);
    const rejected = (await events(page)).at(-1)?.tcString ?? "";
    expect((await events(page)).map((event) => event.eventStatus)).toEqual(["tcloaded"]);
    expect(decoded(rejected)).toMatchObject({ vendorConsents: [], purposeConsents: [], vendorLegitimateInterests: [] });
    expect((await cookies()).filter((cookie) => cookie.name === "crumb-tcf").map((cookie) => cookie.value)).toEqual([rejected]);

    await visit(browser, NEWS, { server, page });
    await page.waitForTimeout(300);
    expect(await events(page)).toEqual([{ eventStatus: "tcloaded", tcString: rejected, listenerId: 1 }]);
    expect(server.beacons.map((beacon) => beacon.valid)).toEqual([true, true]);
  });

  test("E3, C2, CC pol 8, CC pol 22: the first layer's scope sentence and the legitimate interest controls name the group and link to the page about the group", async () => {
    const { page } = await visit(browser, NEWS);
    await until(page, "cmpuishown");
    const notice = "Here, this website means shared.localhost and all its subdomains: your choices apply to all of them.";
    const first = banner(page).locator(".tcf");
    const intro = await first.locator(".text").first().textContent();
    expect(intro).toStartWith("We and our 3 partners store and access information on your device");
    expect(intro).toContain("Your choices apply to shared.localhost and all its subdomains, and you can change them at any time in the settings on any of these websites. Sites that share these choices");
    expect(intro).not.toContain("this website only");
    expect(await first.getByText(notice).count()).toBe(0);
    expect(await first.getByRole("link", { name: "Sites that share these choices" }).getAttribute("href")).toMatch(/^http:\/\/crumb\.localhost:\d+\/fixture\/group$/);

    await banner(page).getByRole("button", { name: /^Partners \(3\)$/ }).click();
    const section = settingsLayer(page).locator(".tcf");
    expect(await section.getByText(notice).count()).toBe(1);
    expect(await section.getByRole("link", { name: "Sites that share these choices" }).count()).toBe(1);
  });
});

describe("frames", () => {
  test("A1: a cross-origin frame reaches __tcfapi through postMessage and the locator frame", async () => {
    const { page } = await visit(browser, BLOG);
    await until(page, "cmpuishown");
    const answer = await page.evaluate(
      () =>
        new Promise((resolve) => {
          addEventListener("message", (event) => {
            if (typeof event.data === "string" && event.data.includes("pong")) resolve(JSON.parse(event.data));
          });
          const frame = document.createElement("iframe");
          frame.sandbox.add("allow-scripts");
          frame.srcdoc = `<script>
            let target = window;
            while (!target.frames.__tcfapiLocator && target !== top) target = target.parent;
            addEventListener("message", (event) => {
              if (event.data.__tcfapiReturn) parent.postMessage(JSON.stringify({ pong: event.data.__tcfapiReturn }), "*");
            });
            target.postMessage({ __tcfapiCall: { command: "ping", version: 2, callId: "c1" } }, "*");
          </script>`;
          document.body.append(frame);
        }),
    );

    expect(answer).toMatchObject({ pong: { callId: "c1", success: true, returnValue: { cmpLoaded: true, cmpId: 4095 } } });
  });
});
