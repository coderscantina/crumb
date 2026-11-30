// @ts-check
/**
 * One page in one pass, as the scanner protocol describes it. Shared by both drivers: the worker imports it, and
 * the app's Cloudflare driver sends its source to Cloudflare's /script endpoint (app/Actions/Scanning/CloudflareDriver.php).
 * So it stays plain JavaScript, self-contained and free of imports: nothing outside this function exists there.
 *
 * Opens a fresh browser context, loads the page and lets it settle, and for the accept-all pass accepts
 * everything, lets the page settle again and then reloads it. It accepts with `window.crumb.acceptAll()`, or on a TCF project, where only a click in the
 * banner grants consent, with a click on the first layer's Accept all. Requests to the config's consent endpoint are
 * aborted before that, so a scan never becomes a consent record; the endpoint's `/region` lookup stays allowed.
 *
 * The page has settled once `settleMs` have passed since the load event or the accept, and no request has been in
 * flight for 500 ms. A page that never gets there, such as one that long polls, is waited for 10 s and no longer.
 *
 * Records every cookie in the context (never a value), the page origin's storage keys and every other host that
 * received a request, with the initiating script where Chromium reports one. Throws when the page cannot be scanned.
 *
 * A test environment's basic auth credentials are given to the context only when the page is on one of its domains,
 * and only for the page's own origin, so Chromium never answers another host's challenge with them.
 *
 * @param {import("playwright").Browser} browser
 * @param {{ url: string, pass: "no-consent" | "accept-all", settleMs: number, basicAuth?: import("../../runtime/src/contract.ts").ScanJob["basicAuth"] }} input
 * @returns {Promise<import("../../runtime/src/contract.ts").PageScan>}
 */
export async function scanPage(browser, { url, pass, settleMs, basicAuth }) {
  const target = new URL(url);
  const own = basicAuth?.domains.some((domain) => target.hostname === domain || target.hostname.endsWith(`.${domain}`));
  const context = await browser.newContext(
    basicAuth && own ? { httpCredentials: { username: basicAuth.username, password: basicAuth.password, origin: target.origin } } : {},
  );
  try {
    const page = await context.newPage();
    const pageHost = target.hostname;
    /** @type {Set<string>} */
    const requested = new Set();
    /** @type {Map<string, string>} */
    const initiators = new Map();

    // Playwright's "networkidle" load state is reached once per navigation, so it would not wait for a tag injected
    // after an early quiet moment. The page and its frames' requests are counted here instead.
    /** @type {Set<import("playwright").Request>} */
    const inFlight = new Set();
    let quietSince = Date.now();
    /** @param {import("playwright").Request} request */
    const done = (request) => {
      if (inFlight.delete(request) && inFlight.size === 0) quietSince = Date.now();
    };
    page.on("requestfinished", done);
    page.on("requestfailed", done);
    page.on("request", (request) => {
      inFlight.add(request);
      if (new URL(request.url()).hostname !== pageHost) requested.add(request.url());
    });

    // Chromium names the script behind a request over CDP only. Elsewhere the initiator stays null.
    // The outermost script of the call chain, async parents included, is the one that started it:
    // the innermost frame is often a wrapper, such as crumb's own blocking of DOM insertions.
    try {
      const cdp = await context.newCDPSession(page);
      cdp.on("Network.requestWillBeSent", ({ request, initiator }) => {
        for (let stack = initiator.stack; stack; stack = stack.parent) {
          for (const frame of stack.callFrames) if (/^https?:/.test(frame.url)) initiators.set(request.url, frame.url);
        }
      });
      await cdp.send("Network.enable");
    } catch {
      // No CDP in this browser: initiators are optional in a result.
    }

    const settle = async () => {
      const since = Date.now();
      for (let waited = 0; waited < 10_000; waited = Date.now() - since) {
        if (waited >= settleMs && inFlight.size === 0 && Date.now() - quietSince >= 500) return;
        await page.waitForTimeout(100);
      }
    };

    const load = async () => {
      // A request the previous document left behind may never report its end.
      inFlight.clear();
      quietSince = Date.now();
      const response = await page.goto(url, { waitUntil: "load", timeout: 30_000 });
      if (response && response.status() >= 400) throw new Error(`the page answered ${response.status()}`);
      await settle();
    };

    await load();
    if (pass === "accept-all") {
      const running = await page.evaluate(() => {
        const crumb = /** @type {{ crumbConfig?: { endpoint?: string, tcf?: unknown }, crumb?: { acceptAll?: unknown } }} */ (
          /** @type {unknown} */ (window)
        );
        return typeof crumb.crumb?.acceptAll === "function" ? { endpoint: crumb.crumbConfig?.endpoint ?? "", tcf: !!crumb.crumbConfig?.tcf } : null;
      });
      if (!running) throw new Error("crumb is not running on this page, so there is nothing to accept");
      const { endpoint, tcf } = running;
      if (endpoint) await context.route((target) => `${target.origin}${target.pathname}` === endpoint, (route) => route.abort());
      if (tcf) {
        // The first layer's two main choices are Reject all, then Accept all; a TCF project is opt-in everywhere.
        const acceptAll = page.locator("[data-crumb-banner] .layer:not(.settings) .actions > .button").nth(1);
        await acceptAll.click({ timeout: 15_000 }).catch(() => {
          throw new Error("the banner of this TCF project did not show, so there is nothing to accept");
        });
      } else {
        await page.evaluate(() => /** @type {{ crumb: { acceptAll(): void } }} */ (/** @type {unknown} */ (window)).crumb.acceptAll());
      }
      // What accepting unblocks has to finish first: the reload would abort it, and its cookies with it.
      await settle();
      await load();
    }

    const settledAt = Date.now() / 1000;
    const cookies = (await context.cookies()).map((cookie) => ({
      name: cookie.name,
      domain: cookie.domain,
      path: cookie.path,
      lifetime: cookie.expires === -1 ? null : Math.max(0, Math.floor(cookie.expires - settledAt)),
      httpOnly: cookie.httpOnly,
      secure: cookie.secure,
      sameSite: cookie.sameSite,
    }));
    const storage = await page.evaluate(() =>
      /** @type {const} */ (["local", "session"]).flatMap((type) => {
        try {
          const store = type === "local" ? localStorage : sessionStorage;
          return Array.from({ length: store.length }, (_, i) => ({ type, key: store.key(i) ?? "" })).filter((item) => item.key !== "");
        } catch {
          return [];
        }
      }),
    );

    /** @type {Map<string, { host: string, initiator: string | null }>} */
    const requests = new Map();
    for (const requestUrl of requested) {
      const host = new URL(requestUrl).hostname;
      const initiator = initiators.get(requestUrl) ?? null;
      requests.set(`${host} ${initiator}`, { host, initiator });
    }

    return { url, pass, cookies, storage, requests: [...requests.values()] };
  } finally {
    await context.close();
  }
}
