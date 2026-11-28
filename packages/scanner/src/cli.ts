/**
 * The scanner worker.
 *
 *   CRUMB_URL=https://crumb.example CRUMB_SCANNER_TOKEN=… CRUMB_SCANNER_SECRET=… bun src/cli.ts [--once]
 *
 * Pulls scan jobs from a crumb install, runs them in headless Chromium and posts signed results. With --public-only
 * (or CRUMB_SCANNER_PUBLIC_ONLY=1) the browser loads public addresses only, never the network the worker runs in. With --once it
 * stops when no job is left, for a scheduled GitHub Action or an ECS scheduled task; without it, it keeps polling,
 * for a long-running container. `php artisan scanner:install <name>` on the install prints the token and secret.
 */
import { parseArgs } from "node:util";
import { chromium } from "playwright";
import { startGuard } from "./guard.ts";
import { drain, type Installation } from "./worker.ts";

const { values } = parseArgs({
  options: {
    once: { type: "boolean", default: false },
    poll: { type: "string", default: "60" },
    concurrency: { type: "string", default: process.env.CRUMB_SCANNER_CONCURRENCY ?? "4" },
    // Hosted crumb scans other people's domains from inside a VPC: load public addresses only (src/guard.ts).
    "public-only": { type: "boolean", default: process.env.CRUMB_SCANNER_PUBLIC_ONLY === "1" },
  },
});

const installation: Installation = {
  url: required("CRUMB_URL").replace(/\/+$/, ""),
  token: required("CRUMB_SCANNER_TOKEN"),
  secret: required("CRUMB_SCANNER_SECRET"),
};
const pollMs = Number(values.poll) * 1000;
const concurrency = Number(values.concurrency);

const guard = values["public-only"] ? await startGuard() : undefined;
// No WebRTC around the proxy: it would open UDP to any address the page names.
const browser = await chromium.launch(
  guard ? { proxy: { server: guard.url }, args: ["--force-webrtc-ip-handling-policy=disable_non_proxied_udp"] } : {},
);
let stopping = false;
for (const signal of ["SIGINT", "SIGTERM"] as const) process.on(signal, () => (stopping = true));

try {
  do {
    try {
      const ran = await drain(browser, installation, { concurrency, guard });
      if (ran > 0) console.log(`${new Date().toISOString()} ran ${ran} scan job(s)`);
    } catch (error) {
      console.error(`${new Date().toISOString()} ${error instanceof Error ? error.message : String(error)}`);
      if (values.once) process.exitCode = 1;
    }
    if (!values.once && !stopping) await Bun.sleep(pollMs);
  } while (!values.once && !stopping);
} finally {
  await browser.close();
  await guard?.close();
}

function required(name: string): string {
  const value = process.env[name];
  if (!value) {
    console.error(`${name} is not set`);
    process.exit(2);
  }
  return value;
}
