/**
 * Known limitation: a tag that is in the page's HTML with a real src can contact its host before consent, with the
 * loader first in <head>. The loader still keeps it from running or showing. Only the data-crumb markup keeps the
 * request from being made. If one of these tests stops seeing the request, the docs that say so need another look.
 */
import { afterAll, beforeAll, describe, expect, test } from "bun:test";
import { type Browser, chromium, type Page } from "playwright";
import type { Config, Service } from "../../src/contract.ts";
import type { FixtureServer } from "../../../fixtures/src/index.ts";
import { open, serve } from "./harness.ts";

const youtube: Service = { key: "youtube", category: "marketing", hosts: ["video.localhost"], cookies: [], storage: [], consentMode: [], tcfVendor: null };

let browser: Browser;
let server: FixtureServer;

beforeAll(async () => {
  browser = await chromium.launch();
  server = await serve({ edit: (config: Config) => ({ ...config, services: [...config.services, youtube] }) });
});

afterAll(async () => {
  await browser.close();
  await server.stop();
});

/**
 * Loads the page, then reloads it until the target reaches the server, 20 loads at most, and reports whether it did.
 * `blocked` checks every load.
 */
async function reaches(url: string, target: string, blocked: (page: Page) => Promise<void>): Promise<boolean> {
  server.requests.length = 0;
  const page = await open(browser, server.url(url));
  try {
    for (let load = 1; ; load++) {
      // The cancelled request can arrive after the load event.
      await page.waitForTimeout(200);
      await blocked(page);
      if (server.requests.includes(target)) return true;
      if (load === 20) return false;
      await page.reload({ waitUntil: "load" });
    }
  } finally {
    await page.context().close();
  }
}

describe("known limitation: tags in the HTML without crumb markup", () => {
  // A race: Chromium starts the frame's navigation as the parser inserts it, and removing src cancels it, often too
  // late. Full Chromium sent the request on every load measured, the headless shell these tests use on most reloads.
  test("an iframe can reach its host before consent, and does not load", async () => {
    const reached = await reaches("http://shop.localhost/unmarked-iframe", "video.localhost/embed/fixture", async (page) => {
      const frame = page.locator("iframe");
      expect(await frame.getAttribute("data-crumb")).toBe("youtube");
      expect(await frame.getAttribute("src")).toBeNull();
      expect(page.frames().filter((child) => child.url().includes("video.localhost"))).toEqual([]);
    });
    expect(reached).toBe(true);
  });

  // The browser's preload scanner fetches the script while the loader, a script above it, still loads.
  test("a script reaches its host before consent, and does not run", async () => {
    const reached = await reaches("http://shop.localhost/unmarked-script", "pixel.localhost/fbevents.js", async (page) => {
      expect(await page.locator('script[data-crumb="meta-pixel"]').getAttribute("type")).toBe("text/plain");
      expect((await page.context().cookies()).map((cookie) => cookie.name)).not.toContain("_fbp");
    });
    expect(reached).toBe(true);
  });
});
