/** What the TCF browser tests share: a visit that records every `__tcfapi` event, calls into the API, and the reference decoder. */
import { TCString } from "@iabtechlabtcf/core";
import type { Browser, BrowserContextOptions, Page } from "playwright";
import type { TcData, TcfApi } from "../../src/tcf/api.ts";
import type { ConsentState } from "../../src/types.ts";
import type { FixtureServer } from "../../../fixtures/src/index.ts";
import { serve } from "./harness.ts";

export type Recorded = Pick<TcData, "eventStatus" | "tcString" | "listenerId" | "addtlConsent">;

/** Servers and pages a test opened, closed by `cleanup` after each test. */
const servers: FixtureServer[] = [];
const pages: Page[] = [];

export async function cleanup(): Promise<void> {
  await Promise.all(pages.splice(0).map((page) => page.context().close()));
  await Promise.all(servers.splice(0).map((server) => server.stop()));
}

/**
 * Opens `url` in a fresh context with IAB's stub above the crumb tag, as a site may carry it: the stub queues an
 * `addEventListener` that records every event in `window.__events`, and the TCF core answers the queue when it takes
 * over. `server` reuses a running fixture server and `context` a browser context, for a second visit by the same visitor.
 */
export async function visit(
  browser: Browser,
  url: string,
  options: { serve?: Parameters<typeof serve>[0]; server?: FixtureServer; context?: BrowserContextOptions; page?: Page; before?: (page: Page) => Promise<unknown> } = {},
): Promise<{ server: FixtureServer; page: Page }> {
  const server = options.server ?? (await serve(options.serve));
  if (!options.server) servers.push(server);
  let page = options.page;
  if (!page) {
    const context = await browser.newContext(options.context);
    await context.addInitScript(() => {
      const recorder = window as unknown as { __events: unknown[]; __tcfapi: TcfApi };
      recorder.__events = [];
      const queue: unknown[][] = [];
      recorder.__tcfapi = (...call: unknown[]) => (call.length ? queue.push(call) : queue);
      recorder.__tcfapi("addEventListener", 2, (data) => {
        const { eventStatus, tcString, listenerId, addtlConsent } = data as TcData;
        recorder.__events.push({ eventStatus, tcString, listenerId, ...(addtlConsent !== undefined && { addtlConsent }) });
      });
    });
    page = await context.newPage();
    page.on("pageerror", (error) => {
      throw error;
    });
    pages.push(page);
  }
  await options.before?.(page);
  await page.goto(server.url(url), { waitUntil: "load" });
  return { server, page };
}

export const events = (page: Page) => page.evaluate(() => (window as unknown as { __events: Recorded[] }).__events);

/** Waits until an event with this status and a TC string was recorded, and answers the last one. */
export async function until(page: Page, status: TcData["eventStatus"]): Promise<Recorded> {
  await page.waitForFunction(
    (status) => (window as unknown as { __events: Recorded[] }).__events.some((event) => event.eventStatus === status && event.tcString),
    status,
  );
  const last = (await events(page)).filter((event) => event.eventStatus === status).at(-1);
  if (!last) throw new Error(`no ${status} event`);
  return last;
}

/** One `__tcfapi` call, answered with the callback's two arguments. */
export const call = <Value = unknown>(page: Page, command: string, version: unknown = 2, parameter?: unknown) =>
  page.evaluate(
    ([command, version, parameter]) =>
      new Promise<[unknown, boolean]>((resolve) =>
        (window as unknown as { __tcfapi: TcfApi }).__tcfapi(command, version, (value, success) => resolve([value, success]), parameter),
      ),
    [command, version, parameter] as const,
  ) as Promise<[Value, boolean]>;

/** The current TCData, through the deprecated but still answered getTCData. */
export const tcData = async (page: Page): Promise<TcData> => (await call<TcData>(page, "getTCData"))[0];

export const crumb = <Result>(page: Page, use: (crumb: { acceptAll(): void; rejectAll(): void; accept(categories: string[], saved?: boolean): void; open(): void; state(): ConsentState }) => Result) =>
  page.evaluate(`(${use})(window.crumb)`) as Promise<Result>;

/** Every Consent Mode command pushed to the dataLayer, as arrays. */
export const dataLayer = (page: Page) =>
  page.evaluate(() => ((window as unknown as { dataLayer?: IArguments[] }).dataLayer ?? []).map((entry) => Array.from(entry) as [string, string, unknown]));

/** The reference decoder's reading of a TC string, as plain ID lists. */
export function decoded(tcString: string) {
  const model = TCString.decode(tcString);
  const ids = (vector: { forEach(each: (value: boolean, id: number) => void): void }) => {
    const set: number[] = [];
    vector.forEach((value, id) => value && set.push(id));
    return set;
  };
  const restrictions = model.publisherRestrictions;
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
    /** `<purpose>:<type>` to the restricted vendors. */
    restrictions: Object.fromEntries(
      restrictions
        .getRestrictions()
        .map((restriction) => [`${restriction.purposeId}:${restriction.restrictionType}`, restrictions.getVendors(restriction)] as const)
        .sort(([a], [b]) => a.localeCompare(b)),
    ),
  };
}

/** The settings layer, by its accessible name on the fixture sites. */
export const settingsLayer = (page: Page) => page.getByRole("dialog", { name: "Choose what to allow" });
