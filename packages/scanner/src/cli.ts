/**
 * The scanner worker.
 *
 *   CRUMB_URL=https://crumb.example CRUMB_SCANNER_TOKEN=… CRUMB_SCANNER_SECRET=… bun src/cli.ts [--once]
 *
 * Pulls scan jobs from a crumb install, runs them in headless Chromium and posts signed results. With --public-only
 * (or CRUMB_SCANNER_PUBLIC_ONLY=1) the browser loads public addresses only, never the network the worker runs in. With --once it
 * stops when no job is left, for a scheduled GitHub Action or an ECS scheduled task; without it, it keeps polling,
 * for a long-running container. `php artisan scanner:install <name>` on the install prints the token and secret.
 *
 * The browser loads pages anyone can publish, so it is kept apart from the worker's credentials: Chromium runs with
 * its sandbox, gets an environment without the token and secret, and on Linux the worker process is made
 * non-dumpable, so a page that broke out of a renderer cannot read the worker's environment or memory through /proc.
 * Where Chromium's sandbox cannot start (a container without user namespaces, such as AWS Fargate) the worker refuses
 * to run unless CRUMB_SCANNER_SANDBOX=off says so on purpose (packages/scanner/README.md).
 */
import { parseArgs } from "node:util";
import { chromium, type LaunchOptions } from "playwright";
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

const sandbox = process.env.CRUMB_SCANNER_SANDBOX !== "off";
nonDumpable();
const guard = values["public-only"] ? await startGuard() : undefined;
const launch: LaunchOptions = {
  chromiumSandbox: sandbox,
  // Only what Chromium needs to start: never CRUMB_SCANNER_TOKEN or CRUMB_SCANNER_SECRET.
  env: Object.fromEntries(["PATH", "HOME", "LANG", "TZ", "TMPDIR", "FONTCONFIG_PATH"].flatMap((name) => (process.env[name] ? [[name, process.env[name]]] : []))),
  // No WebRTC around the proxy: it would open UDP to any address the page names.
  ...(guard ? { proxy: { server: guard.url }, args: ["--force-webrtc-ip-handling-policy=disable_non_proxied_udp"] } : {}),
};
const browser = await chromium.launch(launch).catch((error: unknown) => {
  console.error(
    sandbox
      ? `Chromium did not start with its sandbox: ${error instanceof Error ? error.message.split("\n")[0] : String(error)}. Give the container user namespaces, or set CRUMB_SCANNER_SANDBOX=off where that is not possible (README).`
      : String(error),
  );
  process.exit(2);
});
if (!sandbox) console.warn("CRUMB_SCANNER_SANDBOX=off: Chromium runs without its sandbox. The worker's credentials stay out of its environment and, on Linux, out of /proc.");
let stopping = false;
for (const signal of ["SIGINT", "SIGTERM"] as const) process.on(signal, () => (stopping = true));

try {
  do {
    try {
      const { ran, failed } = await drain(browser, installation, { concurrency, guard });
      if (ran > 0) console.log(`${new Date().toISOString()} ran ${ran} scan job(s)`);
      if (failed > 0 && values.once) process.exitCode = 1;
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

/**
 * Linux: PR_SET_DUMPABLE 0, so processes of the same user, such as an unsandboxed renderer, can neither read this
 * process's /proc/<pid>/environ and memory nor attach to it. Chromium resets the flag when it starts.
 */
function nonDumpable(): void {
  if (process.platform !== "linux") return;
  try {
    const { dlopen, FFIType } = require("bun:ffi") as typeof import("bun:ffi");
    const libc = dlopen("libc.so.6", { prctl: { args: [FFIType.i32, FFIType.u64, FFIType.u64, FFIType.u64, FFIType.u64], returns: FFIType.i32 } });
    if (libc.symbols.prctl(4, 0, 0, 0, 0) !== 0) throw new Error("prctl failed");
  } catch (error) {
    console.error(`Could not make the worker non-dumpable: ${error instanceof Error ? error.message : String(error)}`);
    process.exit(2);
  }
}

function required(name: string): string {
  const value = process.env[name];
  if (!value) {
    console.error(`${name} is not set`);
    process.exit(2);
  }
  return value;
}
