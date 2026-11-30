/**
 * The worker against the fixture sites, publishing the real runtime build the way the runtime's own browser tests
 * do. A small fake app hands out the fixture scan jobs, checks each result's signature and keeps it; every result
 * must equal the expected one, and no consent beacon may reach the fixture install.
 */
import { afterAll, beforeAll, expect, test } from "bun:test";
import { type Browser, chromium } from "playwright";
import type { ScanJob, ScanResult } from "../../runtime/src/contract.ts";
import { compareScans, deployments, type FixtureServer, readFixture, schemaErrors } from "../../fixtures/src/index.ts";
import { serve } from "../../runtime/test/browser/harness.ts";
import { scanPage } from "../src/page-scan.js";
import { drain, type Installation, SETTLE_MS, sign } from "../src/worker.ts";

let browser: Browser;
let site: FixtureServer;

beforeAll(async () => {
  browser = await chromium.launch();
  site = await serve();
});

afterAll(async () => {
  await browser.close();
  await site.stop();
});

/** Plays the jobs and results endpoints of a crumb install. */
function fakeApp(jobs: ScanJob[], token: string, secret: string) {
  const results: ScanResult[] = [];
  const rejected: string[] = [];
  const server = Bun.serve({
    hostname: "127.0.0.1",
    port: 0,
    async fetch(request) {
      const url = new URL(request.url);
      if (request.headers.get("authorization") !== `Bearer ${token}`) return new Response(null, { status: 401 });
      if (request.method === "GET" && url.pathname === "/api/scanner/jobs") {
        const job = jobs.shift();
        return job ? Response.json(job) : new Response(null, { status: 204 });
      }
      if (request.method === "POST" && url.pathname === "/api/scanner/results") {
        const body = await request.text();
        if (request.headers.get("x-crumb-signature") !== sign(body, secret)) {
          rejected.push(body);
          return new Response(null, { status: 401 });
        }
        results.push(JSON.parse(body));
        return new Response(null, { status: 204 });
      }
      return new Response(null, { status: 404 });
    },
  });
  return { url: `http://127.0.0.1:${server.port}`, results, rejected, stop: () => server.stop(true) };
}

test("scans every fixture deployment exactly as expected, signed, without a consent beacon", async () => {
  const jobs: ScanJob[] = [];
  for (const { host } of deployments) {
    const job = await readFixture("ScanJob", `scan-jobs/${host}.json`);
    const [first, ...rest] = job.pages;
    jobs.push({ ...job, configUrl: site.url(job.configUrl), pages: [site.url(first), ...rest.map((page) => site.url(page))] });
  }
  const app = fakeApp(jobs, "token-1", "secret-1");
  const installation: Installation = { url: app.url, token: "token-1", secret: "secret-1" };

  try {
    expect(await drain(browser, installation)).toBe(deployments.length);
  } finally {
    await app.stop();
  }

  expect(app.rejected).toEqual([]);
  for (const { host } of deployments) {
    const expected = await readFixture("ScanResult", `expected/${host}.json`);
    const actual = app.results.find((result) => result.job === expected.job);
    if (!actual) throw new Error(`no result for ${host}`);
    expect({ host, schema: schemaErrors("ScanResult", actual), differences: compareScans(actual, expected) }).toEqual({
      host,
      schema: [],
      differences: [],
    });
  }
  expect(site.beacons).toEqual([]);
});

test("the late-injected chat widget is caught before consent, with the script that loaded it", async () => {
  const job = await readFixture("ScanJob", "scan-jobs/blog.localhost.json");
  const app = fakeApp([{ ...job, pages: [site.url("http://blog.localhost/")], passes: ["no-consent"] }], "t", "s");
  try {
    await drain(browser, { url: app.url, token: "t", secret: "s" });
  } finally {
    await app.stop();
  }
  const [page] = app.results[0]?.pages ?? [];
  expect(page?.cookies.map((cookie) => cookie.name)).toContain("chat_uid");
  const widget = page?.requests.filter((request) => request.host === "widget.localhost") ?? [];
  expect(widget.length).toBeGreaterThan(0);
  expect(widget.some((request) => request.initiator !== null)).toBe(true);
});

/** A page with a stand-in crumb, whose answers come as late as the test needs them. */
function slowSite(script: string) {
  const late = async (ms: number, name: string) => {
    await Bun.sleep(ms);
    return new Response("", { headers: { "set-cookie": `${name}=1; Path=/` } });
  };
  const server = Bun.serve({
    hostname: "127.0.0.1",
    port: 0,
    idleTimeout: 30,
    fetch(request) {
      const { pathname } = new URL(request.url);
      if (pathname === "/after-load") return late(3000, "after_load");
      if (pathname === "/after-accept") return late(1000, "after_accept");
      if (pathname === "/never") return new Promise<Response>(() => {});
      if (pathname !== "/") return new Response(null, { status: 404 });
      return new Response(`<!doctype html><script>${script}</script>`, { headers: { "content-type": "text/html" } });
    },
  });
  return { url: `http://127.0.0.1:${server.port}/`, stop: () => server.stop(true) };
}

test("a page settles until its network is idle, after load and after accepting, before it reloads", async () => {
  const slow = slowSite(`
    addEventListener("load", () => setTimeout(() => fetch("/after-load"), 1500));
    // Only the accept itself starts this request, so the reload would lose it.
    window.crumb = { acceptAll: () => fetch("/after-accept") };
  `);
  try {
    const noConsent = await scanPage(browser, { url: slow.url, pass: "no-consent", settleMs: SETTLE_MS });
    expect(noConsent.cookies.map((cookie) => cookie.name)).toEqual(["after_load"]);
    const accepted = await scanPage(browser, { url: slow.url, pass: "accept-all", settleMs: 0 });
    expect(accepted.cookies.map((cookie) => cookie.name)).toContain("after_accept");
  } finally {
    await slow.stop();
  }
});

test("a page whose network is never idle is still recorded, after the 10 s cap", async () => {
  const slow = slowSite(`fetch("/never"); document.cookie = "seen=1";`);
  try {
    const started = performance.now();
    const result = await scanPage(browser, { url: slow.url, pass: "no-consent", settleMs: SETTLE_MS });
    expect(result.cookies.map((cookie) => cookie.name)).toEqual(["seen"]);
    expect(performance.now() - started).toBeGreaterThanOrEqual(10_000);
    expect(performance.now() - started).toBeLessThan(20_000);
  } finally {
    await slow.stop();
  }
});

test("a page that cannot be scanned is reported as an error, and the rest still runs", async () => {
  const job = await readFixture("ScanJob", "scan-jobs/shop.localhost.json");
  const missing = site.url("http://shop.localhost/no-such-page");
  const app = fakeApp([{ ...job, pages: [site.url("http://shop.localhost/"), missing] }], "t", "s");
  try {
    await drain(browser, { url: app.url, token: "t", secret: "s" });
  } finally {
    await app.stop();
  }
  const result = app.results[0];
  expect(result?.pages.map((page) => page.pass).sort()).toEqual(["accept-all", "no-consent"]);
  expect(result?.errors.map((error) => [error.url, error.pass])).toEqual(
    expect.arrayContaining([
      [missing, "no-consent"],
      [missing, "accept-all"],
    ]),
  );
});

test("a test environment behind basic auth is scanned, and its credentials reach no other host", async () => {
  const authorization = `Basic ${btoa("agency:s3cret")}`;
  const seenElsewhere: (string | null)[] = [];
  const elsewhere = Bun.serve({
    hostname: "127.0.0.1",
    port: 0,
    fetch(request) {
      seenElsewhere.push(request.headers.get("authorization"));
      // A challenge of its own: the browser must not answer it with the staging site's credentials.
      return new Response(null, { status: 401, headers: { "www-authenticate": 'Basic realm="elsewhere"' } });
    },
  });
  const staging = Bun.serve({
    hostname: "127.0.0.1",
    port: 0,
    fetch(request) {
      if (request.headers.get("authorization") !== authorization) {
        return new Response("locked", { status: 401, headers: { "www-authenticate": 'Basic realm="staging"' } });
      }
      const html = `<!doctype html><title>Staging</title><img src="http://elsewhere.localhost:${elsewhere.port}/pixel.gif">`;
      return new Response(html, { headers: { "content-type": "text/html", "set-cookie": "staging_session=1; Path=/; Max-Age=3600" } });
    },
  });
  const page = `http://staging.localhost:${staging.port}/`;
  const job: ScanJob = {
    job: "01JDQ2X3Y4Z5A6B7C8D9E0F1G3",
    project: "stagingkey01",
    configUrl: "http://cdn.localhost/p_stagingkey01.js",
    pages: [page],
    maxPages: 1,
    passes: ["no-consent"],
    basicAuth: { username: "agency", password: "s3cret", domains: ["staging.localhost"] },
  };
  const { basicAuth: _, ...withoutAuth } = job;
  const app = fakeApp([job, { ...withoutAuth, job: "01JDQ2X3Y4Z5A6B7C8D9E0F1G4" }], "t", "s");
  try {
    await drain(browser, { url: app.url, token: "t", secret: "s" });
  } finally {
    await app.stop();
    await staging.stop(true);
    await elsewhere.stop(true);
  }

  const [scanned, locked] = app.results;
  expect(scanned?.errors).toEqual([]);
  expect(scanned?.pages[0]?.cookies.map((cookie) => cookie.name)).toContain("staging_session");
  expect(scanned?.pages[0]?.requests.map((request) => request.host)).toContain("elsewhere.localhost");
  expect(seenElsewhere.length).toBeGreaterThan(0);
  expect(seenElsewhere.every((header) => header === null)).toBe(true);
  expect(locked?.errors.map((error) => error.message)).toEqual(["the page answered 401"]);
});

test("the signature is HMAC-SHA256 over the exact body, so changing one byte changes it", () => {
  const body = JSON.stringify({ job: "01JDQ2X3Y4Z5A6B7C8D9E0F1G2" });
  expect(sign(body, "secret")).toBe(new Bun.CryptoHasher("sha256", "secret").update(body).digest("hex"));
  expect(sign(`${body} `, "secret")).not.toBe(sign(body, "secret"));
});
