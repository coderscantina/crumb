import type { Browser } from "playwright";
import type { FoundCookie, FoundRequest, FoundStorage, PageScan, ScanJob, ScanPass, ScanResult } from "../../runtime/src/contract.ts";

/** How long a page settles after its load event, so tags injected after load are caught. */
export const SETTLE_MS = 2000;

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

    await load(page, target);
    if (pass === "accept-all") {
      // On a TCF project only a click in the banner grants consent: the first layer's second main choice is Accept all.
      const tcf = await page.evaluate(() => !!(window as unknown as { crumbConfig?: { tcf?: unknown } }).crumbConfig?.tcf);
      if (tcf) await page.locator("[data-crumb-banner] .layer:not(.settings) .actions > .button").nth(1).click();
      else await page.evaluate(() => (window as unknown as { crumb: { acceptAll(): void } }).crumb.acceptAll());
      await load(page, target);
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

async function load(page: import("playwright").Page, url: string): Promise<void> {
  await page.goto(url, { waitUntil: "load" });
  await page.waitForTimeout(SETTLE_MS);
}
