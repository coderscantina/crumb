import type { Browser } from "playwright";
import type { PageScan, ScanError, ScanJob, ScanPass, ScanResult } from "../../runtime/src/contract.ts";
import type { Guard } from "./guard.ts";
import { scanPage } from "./page-scan.js";

/** The least a page settles after its load event and after accepting. page-scan.js waits longer for a busy network. */
export const SETTLE_MS = 2000;

export interface Installation {
  /** The crumb install, such as https://crumb.example, without a trailing slash. */
  url: string;
  /** Authenticates GET /api/scanner/jobs and POST /api/scanner/results. */
  token: string;
  /** Signs every result. Never sent. */
  secret: string;
}

export interface RunOptions {
  /** Page loads running at once. Each one is its own browser context. */
  concurrency?: number;
  settleMs?: number;
  /**
   * The guard the browser was launched behind, when the worker only scans public sites. A page whose host resolves
   * to a private address then fails with that reason instead of the browser's proxy error.
   */
  guard?: Pick<Guard, "check">;
}

/** Claims the next job, or returns null when the install has none waiting. */
export async function pullJob(installation: Installation): Promise<ScanJob | null> {
  const response = await fetch(`${installation.url}/api/scanner/jobs`, {
    headers: { authorization: `Bearer ${installation.token}`, accept: "application/json" },
  });
  if (response.status === 204) return null;
  if (!response.ok) throw new Error(`GET /api/scanner/jobs answered ${response.status}`);
  return assertJob(await response.json());
}

/** Runs every page of a job in both of its passes. A page that fails becomes an error, never a missing finding. */
export async function runJob(browser: Browser, job: ScanJob, options: RunOptions = {}): Promise<ScanResult> {
  const startedAt = new Date().toISOString();
  const settleMs = options.settleMs ?? SETTLE_MS;
  const runs = job.passes.flatMap((pass) => job.pages.slice(0, job.maxPages).map((url) => ({ url, pass })));
  const pages: PageScan[] = [];
  const errors: ScanError[] = [];

  const verdicts = new Map<string, ReturnType<Guard["check"]>>();
  await pool(runs, options.concurrency ?? 4, async ({ url, pass }) => {
    try {
      if (options.guard) {
        const host = new URL(url).hostname;
        if (!verdicts.has(host)) verdicts.set(host, options.guard.check(host));
        const verdict = await verdicts.get(host);
        if (verdict && "refused" in verdict) throw new Error(verdict.refused);
      }
      pages.push(await scanPage(browser, { url, pass, settleMs, project: job.project }));
    } catch (error) {
      errors.push({ url, pass, message: messageOf(error) });
    }
  });

  return { job: job.job, driver: "playwright-worker", startedAt, finishedAt: new Date().toISOString(), pages, errors };
}

/** Posts a result, signed over the exact bytes sent. */
export async function postResult(installation: Installation, result: ScanResult): Promise<void> {
  const body = JSON.stringify(result);
  const response = await fetch(`${installation.url}/api/scanner/results`, {
    method: "POST",
    headers: {
      authorization: `Bearer ${installation.token}`,
      "content-type": "application/json",
      accept: "application/json",
      "x-crumb-signature": sign(body, installation.secret),
    },
    body,
  });
  if (!response.ok) throw new Error(`POST /api/scanner/results answered ${response.status}: ${await response.text()}`);
}

/** HMAC-SHA256 of the raw body with the installation secret, as lowercase hex. */
export function sign(body: string, secret: string): string {
  return new Bun.CryptoHasher("sha256", secret).update(body).digest("hex");
}

/**
 * Pulls and runs jobs until the install has none left. A job whose result the install refuses is logged and the
 * drain goes on with the next one: the install marks a refused result's scan failed, so it is not handed out again.
 * Pulling stops the drain, since then the install itself is unreachable.
 */
export async function drain(browser: Browser, installation: Installation, options: RunOptions = {}): Promise<{ ran: number; failed: number }> {
  let ran = 0;
  let failed = 0;
  for (let job = await pullJob(installation); job; job = await pullJob(installation)) {
    try {
      await postResult(installation, await runJob(browser, job, options));
      ran++;
    } catch (error) {
      failed++;
      console.error(`${new Date().toISOString()} job ${job.job}: ${messageOf(error)}`);
    }
  }
  return { ran, failed };
}

async function pool<T>(items: T[], size: number, run: (item: T) => Promise<void>): Promise<void> {
  const queue = [...items];
  const lane = async () => {
    for (let item = queue.shift(); item; item = queue.shift()) await run(item);
  };
  await Promise.all(Array.from({ length: Math.max(1, size) }, lane));
}

const passes: readonly ScanPass[] = ["no-consent", "accept-all"];

/** The app is trusted, but a job still decides which URLs a browser opens, so its shape is checked. */
function assertJob(value: unknown): ScanJob {
  const job = value as Partial<ScanJob> | null;
  const isPage = (page: unknown) => typeof page === "string" && /^https?:\/\//.test(page);
  if (
    typeof job?.job !== "string" ||
    typeof job.project !== "string" ||
    typeof job.configUrl !== "string" ||
    !Array.isArray(job.pages) ||
    !job.pages.every(isPage) ||
    typeof job.maxPages !== "number" ||
    !Array.isArray(job.passes) ||
    !job.passes.every((pass) => passes.includes(pass))
  ) {
    throw new Error("GET /api/scanner/jobs answered something that is not a scan job");
  }
  return job as ScanJob;
}

function messageOf(error: unknown): string {
  const message = error instanceof Error ? error.message : String(error);
  return message.split("\n")[0]?.trim() || "the page could not be scanned";
}
