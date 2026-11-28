/**
 * The acceptance test of milestone 03: every fixture deployment, scanned with the real runtime published,
 * finds exactly what expected/ lists. Nothing non-necessary runs before consent, everything accepted runs after.
 */
import { afterAll, beforeAll, expect, test } from "bun:test";
import { type Browser, chromium } from "playwright";
import { compareScans, deployments, type FixtureServer, readFixture, referenceScan, schemaErrors } from "../../../fixtures/src/index.ts";
import { serve } from "./harness.ts";

let server: FixtureServer;
let browser: Browser;

beforeAll(async () => {
  server = await serve();
  browser = await chromium.launch();
});

afterAll(async () => {
  await browser.close();
  await server.stop();
});

for (const { host } of deployments) {
  test(`${host} scans as expected`, async () => {
    const job = await readFixture("ScanJob", `scan-jobs/${host}.json`);
    const expected = await readFixture("ScanResult", `expected/${host}.json`);
    const actual = await referenceScan(browser, job, server.url);
    expect(schemaErrors("ScanResult", actual)).toEqual([]);
    expect(compareScans(actual, expected)).toEqual([]);
  });
}

test("every accept-all beacon the scans sent is valid", () => {
  expect(server.beacons.length).toBeGreaterThan(0);
  expect(server.beacons.filter((beacon) => !beacon.valid)).toEqual([]);
});
