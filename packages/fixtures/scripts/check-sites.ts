/**
 * Loads every fixture deployment from the fixture server in Chromium and checks that each page sets
 * exactly the cookies, storage keys and third-party hosts its expected scan result lists.
 */
import { chromium } from "playwright";
import { compareScans } from "../src/compare.ts";
import { deployments, readFixture } from "../src/fixtures.ts";
import { referenceScan } from "../src/reference-scan.ts";
import { schemaErrors } from "../src/schema.ts";
import { startFixtureServer } from "../src/server.ts";

const server = await startFixtureServer();
const browser = await chromium.launch();
let failed = false;

try {
  for (const { host } of deployments) {
    const job = await readFixture("ScanJob", `scan-jobs/${host}.json`);
    const expected = await readFixture("ScanResult", `expected/${host}.json`);
    const actual = await referenceScan(browser, job, server.url);
    const problems = [...schemaErrors("ScanResult", actual).map((e) => `result ${e}`), ...compareScans(actual, expected)];
    failed ||= problems.length > 0;
    console.log(`${problems.length ? "FAIL" : "ok  "} ${host}: ${actual.pages.length} page loads`);
    for (const problem of problems) console.log(`     ${problem}`);
  }
} finally {
  await browser.close();
  await server.stop();
}
process.exit(failed ? 1 : 0);
