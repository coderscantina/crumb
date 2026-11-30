import type { Browser, Page, Request } from "playwright";
import type { FoundCookie, FoundRequest, FoundStorage, PageScan, ScanJob, ScanPass, ScanResult } from "../../runtime/src/contract.ts";

/** The protocol's settle rule: at least the floor, then until nothing has been in flight for the quiet time, at most the cap. */
const SETTLE_FLOOR_MS = 2000;
const SETTLE_QUIET_MS = 500;
const SETTLE_CAP_MS = 10_000;

/**
 * Runs a scan job the way the scanner protocol describes, as a check for the fixture sites.
 * Every page and pass gets a fresh browser context. `resolve` maps a job URL to the URL to load.
 * Not the scanner: milestone 06 builds that in packages/scanner. Initiators are not collected.
 */
export async function referenceScan(browser: Browser, job: ScanJob, resolve: (url: string) => string): Promise<ScanResult> {
  const startedAt = new Date().toISOString();
  const runs = job.passes.flatMap((pass) => job.pages.slice(0, job.maxPages).map((url) => ({ pass, url })));
  const pages = await Promise.all(runs.map(({ pass, url }) => scanPage(browser, pass, url, resolve(url))));
  return { job: job.job, driver: "playwright-worker", startedAt, finishedAt: new Date().toISOString(), pages, errors: [] };
}

async function scanPage(browser: Browser, pass: ScanPass, url: string, target: string): Promise<PageScan> {
  const context = await browser.newContext();
  try {
    const page = await context.newPage();
    const pageHost = new URL(target).hostname;
    const requests = new Map<string, FoundRequest>();
    page.on("request", (request) => {
      const host = new URL(request.url()).hostname;
      if (host !== pageHost) requests.set(host, { host, initiator: null });
    });

    const { load, settle } = settling(page, target);
    await load();
    if (pass === "accept-all") {
      // On a TCF project only a click in the banner grants consent: the first layer's second main choice is Accept all.
      const tcf = await page.evaluate(() => !!(window as unknown as { crumbConfig?: { tcf?: unknown } }).crumbConfig?.tcf);
      if (tcf) await page.locator("[data-crumb-banner] .layer:not(.settings) .actions > .button").nth(1).click();
      else await page.evaluate(() => (window as unknown as { crumb: { acceptAll(): void } }).crumb.acceptAll());
      // What accepting unblocks has to finish first: the reload would abort it, and its cookies with it.
      await settle();
      await load();
    }

    const settledAt = Date.now() / 1000;
    const cookies: FoundCookie[] = (await context.cookies()).map((cookie) => ({
      name: cookie.name,
      domain: cookie.domain,
      path: cookie.path,
      lifetime: cookie.expires === -1 ? null : Math.max(0, Math.floor(cookie.expires - settledAt)),
      httpOnly: cookie.httpOnly,
      secure: cookie.secure,
      sameSite: cookie.sameSite,
    }));
    const storage: FoundStorage[] = await page.evaluate(() =>
      (["local", "session"] as const).flatMap((type) => {
        const store = type === "local" ? localStorage : sessionStorage;
        return Array.from({ length: store.length }, (_, i) => ({ type, key: store.key(i) ?? "" }));
      }),
    );
    return { url, pass, cookies, storage, requests: [...requests.values()] };
  } finally {
    await context.close();
  }
}

/**
 * Loading and settling as the protocol describes. `settle` waits from its call, so call it right after what it
 * follows; `load` does after the load event. The requests of the page and its frames count.
 */
function settling(page: Page, url: string) {
  const inFlight = new Set<Request>();
  let quietSince = Date.now();
  const done = (request: Request) => {
    if (inFlight.delete(request) && !inFlight.size) quietSince = Date.now();
  };
  page.on("request", (request) => inFlight.add(request));
  page.on("requestfinished", done);
  page.on("requestfailed", done);

  const settle = async () => {
    const since = Date.now();
    for (let waited = 0; waited < SETTLE_CAP_MS; waited = Date.now() - since) {
      if (waited >= SETTLE_FLOOR_MS && !inFlight.size && Date.now() - quietSince >= SETTLE_QUIET_MS) return;
      await page.waitForTimeout(100);
    }
  };
  const load = async () => {
    // A request the previous document left behind may never report its end.
    inFlight.clear();
    quietSince = Date.now();
    await page.goto(url, { waitUntil: "load" });
    await settle();
  };
  return { load, settle };
}
