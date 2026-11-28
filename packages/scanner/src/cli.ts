/**
 * The scanner worker.
 *
 *   CRUMB_URL=https://crumb.example CRUMB_SCANNER_TOKEN=… CRUMB_SCANNER_SECRET=… bun src/cli.ts [--once]
 *
 * Pulls scan jobs from a crumb install, runs them in headless Chromium and posts signed results. With --once it
 * stops when no job is left, for a scheduled GitHub Action or an ECS scheduled task; without it, it keeps polling,
 * for a long-running container. `php artisan scanner:install <name>` on the install prints the token and secret.
 */
import { parseArgs } from "node:util";
import { chromium } from "playwright";
import { drain, type Installation } from "./worker.ts";

const { values } = parseArgs({
  options: {
    once: { type: "boolean", default: false },
    poll: { type: "string", default: "60" },
    concurrency: { type: "string", default: process.env.CRUMB_SCANNER_CONCURRENCY ?? "4" },
  },
});

const installation: Installation = {
  url: required("CRUMB_URL").replace(/\/+$/, ""),
  token: required("CRUMB_SCANNER_TOKEN"),
  secret: required("CRUMB_SCANNER_SECRET"),
};
const pollMs = Number(values.poll) * 1000;
const concurrency = Number(values.concurrency);

const browser = await chromium.launch();
let stopping = false;
for (const signal of ["SIGINT", "SIGTERM"] as const) process.on(signal, () => (stopping = true));

try {
  do {
    try {
      const ran = await drain(browser, installation, { concurrency });
      if (ran > 0) console.log(`${new Date().toISOString()} ran ${ran} scan job(s)`);
    } catch (error) {
      console.error(`${new Date().toISOString()} ${error instanceof Error ? error.message : String(error)}`);
      if (values.once) process.exitCode = 1;
    }
    if (!values.once && !stopping) await Bun.sleep(pollMs);
  } while (!values.once && !stopping);
} finally {
  await browser.close();
}

function required(name: string): string {
  const value = process.env[name];
  if (!value) {
    console.error(`${name} is not set`);
    process.exit(2);
  }
  return value;
}
