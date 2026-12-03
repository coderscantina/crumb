/**
 * Measures the runtime against its targets (technical briefing, decisions 0015 and 0023), prints a report, and fails
 * on every target it measures: loader under 4 KB gzipped (config excluded), 4.5 KB for projects with an opt-out
 * region, UI chunk under 6.5 KB, the TCF core under 4 KB and the TCF layers under 6 KB, the cookie information chunk under 5 KB (proposed with the chunk, not part of
 * 0015), the experiment code under 1 KB, the UET code under 512 B and the settings button chunk under 2 KB (proposed with them),
 * and in the median of three first visits per layout no task over 50 ms and CLS 0, on the reference machine: 4x CPU
 * throttling and fast 4G.
 * A returning visitor's requests are printed, not checked: the fixture server redirects where the publisher copies.
 */
import { type Browser, chromium, type Page } from "playwright";
import type { Config } from "../src/contract.ts";
import { serve } from "../test/browser/harness.ts";
import { readConfigs } from "../../fixtures/src/index.ts";
import { build, projectFile } from "./build.ts";

const SIZE_TARGETS = { optIn: 4 * 1024, regions: 4.5 * 1024, loaderTcf: 4 * 1024, ui: 6.5 * 1024, tcfCore: 4 * 1024, tcfUi: 6 * 1024, cookies: 5 * 1024, experiment: 1024, button: 2 * 1024, uet: 512 };
const LONG_TASK_MS = 50;
// Chrome DevTools' "Fast 4G" preset: 9 Mbit/s down, 1.5 Mbit/s up, 60 ms latency, with its own 0.9 and 2.75 factors.
const FAST_4G = { offline: false, latency: 60 * 2.75, downloadThroughput: ((9 * 1000 * 1000) / 8) * 0.9, uploadThroughput: ((1.5 * 1000 * 1000) / 8) * 0.9 };
const gzip = (code: string) => Bun.gzipSync(code, { level: 9 }).length;

const runtime = await build();
const { loaders, ui, tcf, cookies, core, experiment, button, uet } = runtime;
const failures: string[] = [];
const sizes = { optIn: gzip(loaders.optIn), regions: gzip(loaders.regions), loaderTcf: gzip(loaders.tcf), ui: gzip(ui.code), tcfCore: gzip(core), tcfUi: gzip(tcf.code), cookies: gzip(cookies.code), experiment: gzip(experiment), button: gzip(button.code), uet: gzip(uet) };
const labels = { optIn: "loader, opt-in everywhere", regions: "loader, opt-out somewhere", loaderTcf: "loader, TCF", ui: "UI chunk", tcfCore: "TCF core", tcfUi: "TCF layers", cookies: "cookie information", experiment: "experiment", button: "settings button", uet: "UET" };
console.log("Sizes, gzipped (level 9)");
for (const [name, size] of Object.entries(sizes) as [keyof typeof sizes, number][]) {
  const ok = size < SIZE_TARGETS[name];
  if (!ok) failures.push(`${labels[name]} ${size} B, target under ${SIZE_TARGETS[name]} B`);
  console.log(`  ${labels[name].padEnd(26)}${size} B, target under ${SIZE_TARGETS[name]} B  ${ok ? "ok" : "OVER"}`);
}
console.log("  The TCF core is inlined into TCF project files only; the TCF layers load with the banner there.");
console.log("  The experiment code is inlined only while a banner experiment runs, the UET code only with UET services.");
for (const [name, config] of await readConfigs()) console.log(`  project file    ${gzip(projectFile(config, runtime))} B with configs/${name}.json`);

const layouts: [string, Config["theme"]["layout"], Config["theme"]["position"]][] = [
  ["box", "box", "bottom-right"],
  ["bar", "bar", "bottom"],
  ["modal", "modal", "center"],
  ["inline", "inline", "center"],
];

const browser = await chromium.launch();
try {
  console.log("\nRequests, shop.localhost (opt-in), Chromium cache on");
  await requests(browser, "http://shop.localhost/", "http://shop.localhost/product");
  console.log("\nRequests, blog-tcf.localhost (opt-in, TCF), Chromium cache on");
  await requests(browser, "http://blog-tcf.localhost/", "http://blog-tcf.localhost/post");
  console.log("\nRequests, managed.localhost (opt-in, managed scripts), returning to the privacy policy with the cookie information");
  await requests(browser, "http://managed.localhost/", "http://managed.localhost/privacy");
  console.log("\nRequests, www.shared.localhost (opt-in, consent shared with shop.shared.localhost, settings button)");
  await requests(browser, "http://www.shared.localhost/", "http://shop.shared.localhost/product");

  console.log(`\nMain thread with 4x CPU throttling and fast 4G: tasks over ${LONG_TASK_MS} ms, and CLS, first visit with banner, median of three`);
  for (const [name, layout, position] of layouts) {
    const server = await serve({ edit: (config) => ({ ...config, theme: { ...config.theme, layout, position } }) });
    try {
      report(name, await mainThread(browser, server.url("http://shop.localhost/")));
    } finally {
      await server.stop();
    }
  }
  const server = await serve();
  try {
    report("bar and click-to-load placeholder, blog post", await mainThread(browser, server.url("http://blog.localhost/post")));
    report("TCF layers, blog-tcf", await mainThread(browser, server.url("http://blog-tcf.localhost/")));
    report("cookie information asking, privacy policy", await mainThread(browser, server.url("http://managed.localhost/privacy"), "[data-crumb-cookies] .ask"));
  } finally {
    await server.stop();
  }
} finally {
  await browser.close();
}

if (failures.length) {
  console.log(`\nMissed ${failures.length} target(s):`);
  for (const failure of failures) console.log(`  ${failure}`);
}
process.exit(failures.length ? 1 : 0);

/** Prints one measured run and records a long task or any layout shift as a missed target. */
function report(name: string, { longest, longTasks, cls }: { longest: number; longTasks: number; cls: number }): void {
  const ok = longTasks === 0 && cls === 0;
  if (!ok) failures.push(`${name}: ${longTasks} task(s) over ${LONG_TASK_MS} ms, CLS ${cls.toFixed(4)}`);
  console.log(`  ${name.padEnd(8)} longest task ${longest.toFixed(0).padStart(3)} ms, ${longTasks} over ${LONG_TASK_MS} ms, CLS ${cls.toFixed(4)}  ${ok ? "ok" : "MISSED"}`);
}

/** Counts what each visit fetches from the network, and what it takes from the browser cache. */
async function requests(browser: Browser, first: string, second: string): Promise<void> {
  const server = await serve();
  const context = await browser.newContext();
  const page = await context.newPage();
  const cdp = await context.newCDPSession(page);
  await cdp.send("Network.enable");
  const log = new Map<string, { url: string; cached: boolean; bytes: number }>();
  cdp.on("Network.requestWillBeSent", ({ requestId, request, redirectResponse }) => {
    // A redirect reuses the request ID, so the redirect gets its own entry first.
    const redirected = log.get(requestId);
    if (redirected && redirectResponse) {
      log.set(`${requestId}:${log.size}`, { ...redirected, cached: redirectResponse.fromDiskCache === true, bytes: redirectResponse.encodedDataLength });
    }
    log.set(requestId, { url: request.url, cached: false, bytes: 0 });
  });
  cdp.on("Network.requestServedFromCache", ({ requestId }) => {
    const entry = log.get(requestId);
    if (entry) entry.cached = true;
  });
  cdp.on("Network.responseReceived", ({ requestId, response }) => {
    const entry = log.get(requestId);
    if (entry && (response.fromDiskCache || response.fromPrefetchCache)) entry.cached = true;
  });
  cdp.on("Network.loadingFinished", ({ requestId, encodedDataLength }) => {
    const entry = log.get(requestId);
    if (entry) entry.bytes = encodedDataLength;
  });
  const visit = async (label: string, act: (page: Page) => Promise<unknown>) => {
    log.clear();
    await act(page);
    await page.waitForTimeout(1500);
    const crumb = [...log.values()].filter((entry) => new URL(entry.url).hostname === "crumb.localhost");
    const network = crumb.filter((entry) => !entry.cached);
    console.log(`  ${label}: ${network.length} from the network, ${crumb.length - network.length} from cache (bytes as sent, the fixture server does not compress)`);
    for (const entry of crumb) console.log(`    ${entry.cached ? "cache  " : "network"} ${entry.bytes.toString().padStart(6)} B  ${new URL(entry.url).pathname}`);
  };
  try {
    await visit("first visit", (page) => page.goto(server.url(first), { waitUntil: "load" }));
    await page.evaluate(() => (window as unknown as { crumb: { rejectAll(): void } }).crumb.rejectAll());
    await page.waitForTimeout(500);
    await visit("returning visitor", (page) => page.goto(server.url(second), { waitUntil: "load" }));
  } finally {
    await context.close();
    await server.stop();
  }
}

/** The run with the median longest task of three, since other work on the machine can stretch a single one. CLS is the worst of them. */
async function mainThread(...visit: Parameters<typeof firstVisit>): Promise<Awaited<ReturnType<typeof firstVisit>>> {
  const runs = [await firstVisit(...visit), await firstVisit(...visit), await firstVisit(...visit)].sort((a, b) => a.longest - b.longest);
  return { ...runs[1]!, cls: Math.max(...runs.map((run) => run.cls)) };
}

/** One first visit, measured until `ready` shows: the banner, or on a privacy policy page the cookie information asking. */
async function firstVisit(browser: Browser, url: string, ready = "[data-crumb-banner] .layer"): Promise<{ longest: number; longTasks: number; cls: number }> {
  const context = await browser.newContext({ viewport: { width: 360, height: 740 } });
  const page = await context.newPage();
  const cdp = await context.newCDPSession(page);
  await cdp.send("Emulation.setCPUThrottlingRate", { rate: 4 });
  await cdp.send("Network.enable");
  await cdp.send("Network.emulateNetworkConditions", FAST_4G);
  await page.addInitScript(() => {
    const report: { tasks: number[]; cls: number } = { tasks: [], cls: 0 };
    (window as unknown as { __perf: typeof report }).__perf = report;
    new PerformanceObserver((list) => list.getEntries().forEach((entry) => report.tasks.push(entry.duration))).observe({ type: "longtask", buffered: true });
    new PerformanceObserver((list) =>
      list.getEntries().forEach((entry) => (report.cls += (entry as PerformanceEntry & { value: number }).value)),
    ).observe({ type: "layout-shift", buffered: true });
  });
  // A trace gives every main-thread task, so the longest one is known even under the long-task threshold.
  await cdp.send("Tracing.start", { traceConfig: { includedCategories: ["devtools.timeline", "disabled-by-default-devtools.timeline"] }, transferMode: "ReturnAsStream" });
  try {
    await page.goto(url, { waitUntil: "load" });
    await page.locator(ready).first().waitFor();
    await page.waitForTimeout(1000);
    const report = await page.evaluate(() => (window as unknown as { __perf: { tasks: number[]; cls: number } }).__perf);
    const longest = await longestTask(cdp);
    return { longest, longTasks: report.tasks.filter((duration) => duration > LONG_TASK_MS).length, cls: report.cls };
  } finally {
    await context.close();
  }
}

/** The longest main-thread task in the trace, in milliseconds. */
async function longestTask(cdp: import("playwright").CDPSession): Promise<number> {
  const done = new Promise<string>((resolve) => cdp.once("Tracing.tracingComplete", ({ stream }) => resolve(stream ?? "")));
  await cdp.send("Tracing.end");
  const stream = await done;
  let data = "";
  for (;;) {
    const chunk = await cdp.send("IO.read", { handle: stream });
    data += chunk.base64Encoded ? atob(chunk.data) : chunk.data;
    if (chunk.eof) break;
  }
  await cdp.send("IO.close", { handle: stream });
  const events: { name: string; dur?: number; ph: string }[] = JSON.parse(data).traceEvents ?? [];
  return Math.max(0, ...events.filter((event) => event.name === "RunTask" && event.ph === "X").map((event) => (event.dur ?? 0) / 1000));
}
