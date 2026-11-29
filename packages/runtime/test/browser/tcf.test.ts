/** The TCF module in Chromium: the stub, __tcfapi events, the TC strings of each choice, storage, frames and Consent Mode. */
import { afterAll, afterEach, beforeAll, describe, expect, test } from "bun:test";
import AxeBuilder from "@axe-core/playwright";
import { TCString } from "@iabtechlabtcf/core";
import { type Browser, chromium, type Page } from "playwright";
import type { TcfApi } from "../../src/tcf/api.ts";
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

/** Records every __tcfapi event and the stub's ping in window.__events and window.__stubPing, from before the project file runs. */
async function visit(url: string) {
  const server = await serve();
  servers.push(server);
  const context = await browser.newContext();
  await context.addInitScript(() => {
    const recorder = window as unknown as { __events: unknown[]; __stubPing: unknown };
    recorder.__events = [];
    let api: TcfApi | undefined;
    Object.defineProperty(window, "__tcfapi", {
      configurable: true,
      get: () => api,
      set(value: TcfApi) {
        if (!api) {
          value("ping", 2, (ping) => (recorder.__stubPing = ping));
          value("addEventListener", 2, (data, success) => {
            const { eventStatus, tcString } = data as { eventStatus: string; tcString: string };
            recorder.__events.push({ status: eventStatus, tcString, success });
          });
        }
        api = value;
      },
    });
  });
  const page = await context.newPage();
  page.on("pageerror", (error) => {
    throw error;
  });
  await page.goto(server.url(url), { waitUntil: "load" });
  pages.push(page);
  return { server, page };
}

const events = (page: Page) => page.evaluate(() => (window as unknown as { __events: { status: string; tcString: string; success: boolean }[] }).__events);
const call = (page: Page, command: string, version: unknown = 2, parameter?: unknown) =>
  page.evaluate(
    ([command, version, parameter]) =>
      new Promise<[unknown, boolean]>((resolve) =>
        (window as unknown as { __tcfapi: TcfApi }).__tcfapi(command, version, (value, success) => resolve([value, success]), parameter),
      ),
    [command, version, parameter] as const,
  );
const until = (page: Page, status: string) =>
  page.waitForFunction((status) => (window as unknown as { __events: { status: string }[] }).__events.some((event) => event.status === status), status);

/** The reference decoder's reading of a TC string, as plain ID lists. */
function decoded(tcString: string) {
  const model = TCString.decode(tcString);
  const ids = (vector: { forEach(each: (value: boolean, id: number) => void): void }) => {
    const set: number[] = [];
    vector.forEach((value, id) => value && set.push(id));
    return set;
  };
  return {
    cmpId: model.cmpId,
    vendorListVersion: model.vendorListVersion,
    policyVersion: model.policyVersion,
    isServiceSpecific: model.isServiceSpecific,
    publisherCountryCode: model.publisherCountryCode,
    purposeConsents: ids(model.purposeConsents),
    purposeLegitimateInterests: ids(model.purposeLegitimateInterests),
    specialFeatureOptins: ids(model.specialFeatureOptins),
    vendorConsents: ids(model.vendorConsents),
    vendorLegitimateInterests: ids(model.vendorLegitimateInterests),
    vendorsDisclosed: ids(model.vendorsDisclosed),
  };
}

describe("loading", () => {
  test("a non-TCF site loads no TCF code: no stub, no module request, no locator frame", async () => {
    for (const url of ["http://shop.localhost/", "http://blog.localhost/"]) {
      const server = await serve();
      servers.push(server);
      const context = await browser.newContext();
      const page = await context.newPage();
      pages.push(page);
      const requests: string[] = [];
      page.on("request", (request) => requests.push(request.url()));
      await page.goto(server.url(url), { waitUntil: "load" });
      await page.waitForTimeout(800);

      expect(requests.filter((request) => request.includes("crumb-tcf") || request.includes("tcf-stub"))).toEqual([]);
      expect(await page.evaluate(() => typeof (window as unknown as { __tcfapi?: unknown }).__tcfapi)).toBe("undefined");
      expect(await page.evaluate(() => document.querySelector("iframe[name=__tcfapiLocator]"))).toBeNull();
    }
  });

  test("the stub answers ping before the module and the module replaces it", async () => {
    const { page } = await visit("http://blog-tcf.localhost/");
    await banner(page).waitFor();

    expect(await page.evaluate(() => (window as unknown as { __stubPing: unknown }).__stubPing)).toEqual({
      gdprApplies: true,
      cmpLoaded: false,
      cmpStatus: "stub",
      displayStatus: "hidden",
      apiVersion: "2.2",
    });
    expect(await call(page, "ping")).toEqual([
      { gdprApplies: true, cmpLoaded: true, cmpStatus: "loaded", displayStatus: "visible", apiVersion: "2.2", cmpVersion: 1, cmpId: 4095, gvlVersion: 172, tcfPolicyVersion: 5 },
      true,
    ]);
    expect(await page.evaluate(() => document.querySelector<HTMLIFrameElement>("iframe[name=__tcfapiLocator]")?.hidden)).toBe(true);
  });

  test("refuses version 1, unknown commands and unknown listeners", async () => {
    const { page } = await visit("http://blog-tcf.localhost/");
    await until(page, "cmpuishown");

    expect(await call(page, "ping", 1)).toEqual([null, false]);
    expect(await call(page, "getVendorList")).toEqual([null, false]);
    expect(await call(page, "removeEventListener", 2, 99)).toEqual([false, false]);
    expect(await call(page, "removeEventListener", 2, 1)).toEqual([true, true]);
  });
});

describe("choices", () => {
  test("before a choice: legitimate interests only; Accept all: everything the vendors declare", async () => {
    const { server, page } = await visit("http://blog-tcf.localhost/");
    await until(page, "cmpuishown");
    const [shown] = await events(page);
    expect(decoded(shown?.tcString ?? "")).toEqual({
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
    });

    await banner(page).getByRole("button", { name: "Accept all" }).click();
    await until(page, "useractioncomplete");
    const done = (await events(page)).at(-1);
    expect(decoded(done?.tcString ?? "")).toMatchObject({
      purposeConsents: [1, 3, 4],
      purposeLegitimateInterests: [2, 7, 8, 9, 10],
      specialFeatureOptins: [1],
      vendorConsents: [8, 21, 755],
      vendorLegitimateInterests: [8, 21, 755],
      vendorsDisclosed: [8, 21, 755],
    });
    await page.waitForFunction(() => localStorage.getItem("crumb-tcf"));
    expect(await page.evaluate(() => localStorage.getItem("crumb-tcf"))).toBe(done?.tcString ?? "");
    expect(server.beacons.map((beacon) => [beacon.valid, (beacon.body as { tcString: string }).tcString])).toEqual([[true, done?.tcString ?? ""]]);
  });

  test("a returning visitor gets tcloaded with the stored TC string and no banner", async () => {
    const { page } = await visit("http://blog-tcf.localhost/");
    await banner(page).getByRole("button", { name: "Accept all" }).click();
    await until(page, "useractioncomplete");
    const stored = await page.evaluate(() => localStorage.getItem("crumb-tcf"));
    await page.reload({ waitUntil: "load" });
    await until(page, "tcloaded");

    expect(await events(page)).toEqual([{ status: "tcloaded", tcString: stored ?? "", success: true }]);
    expect(await banner(page).count()).toBe(0);
    expect((await call(page, "ping"))[0]).toMatchObject({ displayStatus: "hidden" });
  });

  test("Reject all withholds every consent and objects to every legitimate interest", async () => {
    const { page } = await visit("http://blog-tcf.localhost/");
    await banner(page).getByRole("button", { name: "Reject all" }).click();
    await until(page, "useractioncomplete");

    expect(decoded((await events(page)).at(-1)?.tcString ?? "")).toMatchObject({
      purposeConsents: [],
      purposeLegitimateInterests: [],
      specialFeatureOptins: [],
      vendorConsents: [],
      vendorLegitimateInterests: [],
      vendorsDisclosed: [8, 21, 755],
    });
  });

  test("the settings layer saves single purposes, an objection and single vendors", async () => {
    const { page } = await visit("http://blog-tcf.localhost/");
    await banner(page).getByRole("button", { name: /^Partners \(3\)$/ }).click();
    const settings = page.getByRole("dialog", { name: "Privacy settings" });
    await settings.getByRole("switch", { name: "Store and/or access information on a device: Consent" }).check();
    await settings.getByRole("switch", { name: "Google Advertising Products: Consent" }).check();
    await settings.getByRole("switch", { name: "Emerse Sverige AB: Legitimate interest" }).uncheck();
    await settings.getByRole("button", { name: "Save choices" }).click();
    await until(page, "useractioncomplete");

    expect(decoded((await events(page)).at(-1)?.tcString ?? "")).toMatchObject({
      purposeConsents: [1],
      purposeLegitimateInterests: [2, 7, 8, 9, 10],
      specialFeatureOptins: [],
      vendorConsents: [755],
      vendorLegitimateInterests: [21, 755],
    });
  });

  test("the crumb API's acceptAll makes a full TC string without the banner", async () => {
    const { server, page } = await visit("http://blog-tcf.localhost/");
    await page.evaluate(() => (window as unknown as { crumb: { acceptAll(): void } }).crumb.acceptAll());
    await until(page, "useractioncomplete");

    expect(decoded((await events(page)).at(-1)?.tcString ?? "").vendorConsents).toEqual([8, 21, 755]);
    expect(server.beacons).toHaveLength(1);
  });
});

describe("frames and Consent Mode", () => {
  test("a cross-origin frame reaches __tcfapi through postMessage and the locator frame", async () => {
    const { page } = await visit("http://blog-tcf.localhost/");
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

  test("ad signals stay denied by default and follow the TCF choices for Google", async () => {
    const { page } = await visit("http://blog-tcf.localhost/");
    const consent = () =>
      page.evaluate(() =>
        ((window as unknown as { dataLayer: IArguments[] }).dataLayer ?? [])
          .map((entry) => Array.from(entry))
          .filter(([command]) => command === "consent")
          .map(([, type, signals]) => [type, signals]),
      );
    expect((await consent())[0]).toEqual([
      "default",
      expect.objectContaining({ ad_storage: "denied", ad_user_data: "denied", ad_personalization: "denied", analytics_storage: "denied" }),
    ]);

    await banner(page).getByRole("button", { name: "Accept all" }).click();
    await until(page, "useractioncomplete");
    expect((await consent()).at(-1)).toEqual(["update", { ad_storage: "granted", ad_user_data: "granted", ad_personalization: "granted" }]);
  });

  // Google's table: purpose 1 for ad_storage, 1 and 7 for ad_user_data, 3 and 4 for ad_personalization; 7 may rest on
  // legitimate interest (developers.google.com/tag-platform/security/guides/implement-TCF-strings).
  test("each ad signal follows its own TCF purposes, and purpose 7 may rest on legitimate interest", async () => {
    const { page } = await visit("http://blog-tcf.localhost/");
    await banner(page).getByRole("button", { name: /^Partners \(3\)$/ }).click();
    const settings = page.getByRole("dialog", { name: "Privacy settings" });
    for (const name of ["Functional", "Analytics", "Marketing"]) await settings.getByRole("switch", { name, exact: true }).check();
    const off = ["p3", "p7"];
    expect(await settings.locator('[data-tcf="l7"]').count()).toBe(1);
    for (const toggle of await settings.locator("[data-tcf]").all()) {
      const key = await toggle.getAttribute("data-tcf");
      await (off.includes(key ?? "") ? toggle.uncheck() : toggle.check());
    }
    await settings.getByRole("button", { name: "Save choices" }).click();
    await until(page, "useractioncomplete");
    const last = await page.evaluate(() => Array.from((window as unknown as { dataLayer: IArguments[] }).dataLayer.at(-1) ?? []));

    expect(last).toEqual(["consent", "update", { ad_storage: "granted", ad_user_data: "granted", ad_personalization: "denied" }]);
  });

  test("ad signals stay denied when Google has no consent", async () => {
    const { page } = await visit("http://blog-tcf.localhost/");
    await banner(page).getByRole("button", { name: /^Partners \(3\)$/ }).click();
    const settings = page.getByRole("dialog", { name: "Privacy settings" });
    for (const name of ["Functional", "Analytics", "Marketing"]) await settings.getByRole("switch", { name, exact: true }).check();
    await settings.getByRole("button", { name: "Save choices" }).click();
    await until(page, "useractioncomplete");
    const last = await page.evaluate(() => Array.from((window as unknown as { dataLayer: IArguments[] }).dataLayer.at(-1) ?? []));

    expect(last).toEqual(["consent", "update", { ad_storage: "denied", ad_user_data: "denied", ad_personalization: "denied" }]);
  });
});

describe("accessibility", () => {
  for (const colorScheme of ["light", "dark"] as const) {
    test(`axe finds no WCAG 2.2 AA violation in the TCF first layer and settings layer, ${colorScheme}, details open`, async () => {
      const server = await serve();
      servers.push(server);
      const page = await open(browser, server.url("http://blog-tcf.localhost/"), { colorScheme });
      pages.push(page);
      const check = async () => {
        await page.waitForTimeout(400);
        await page.evaluate(() => document.querySelector("[data-crumb-banner]")?.shadowRoot?.querySelectorAll("details").forEach((details) => (details.open = true)));
        const { violations } = await new AxeBuilder({ page }).withTags(["wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "wcag22aa"]).analyze();
        return violations.flatMap((violation) => violation.nodes.map((node) => `${violation.id} ${node.target.join(" ")}: ${node.failureSummary}`));
      };
      await banner(page).waitFor();
      expect(await check()).toEqual([]);
      await banner(page).getByRole("button", { name: /^Partners \(3\)$/ }).click();
      expect(await check()).toEqual([]);
    });
  }
});
