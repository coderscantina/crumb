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

describe("markup that names a service the project does not have", () => {
  const add = (page: Page, src: string) =>
    page.evaluate((src) => {
      const frame = document.createElement("iframe");
      frame.dataset.crumb = "renamed";
      frame.dataset.src = src;
      document.body.append(frame);
    }, src);

  test("takes the service of its host and waits for that service's consent", async () => {
    const page = await open(browser, server.url("http://shop.localhost/"));
    const warnings: string[] = [];
    page.on("console", (message) => message.type() === "warning" && warnings.push(message.text()));
    server.requests.length = 0;
    await add(page, server.url("http://video.localhost/embed/fixture"));
    await page.frameLocator("iframe").getByRole("button", { name: "Load content" }).waitFor();
    expect(await page.locator("iframe").getAttribute("data-crumb")).toBe("youtube");
    expect(server.requests).not.toContain("video.localhost/embed/fixture");
    expect(warnings).toEqual(['crumb: no service "renamed"']);

    await page.evaluate(() => (window as unknown as { crumb: { accept(categories: string[]): void } }).crumb.accept(["marketing"]));
    await page.waitForFunction(() => document.querySelector("iframe")?.src.includes("/embed/fixture"));
    await page.context().close();
  });

  test("stays blocked without a button when its host belongs to no service", async () => {
    const page = await open(browser, server.url("http://shop.localhost/"));
    await add(page, server.url("http://unlisted.localhost/embed"));
    await page.frameLocator("iframe").getByText("renamed").first().waitFor();
    await page.evaluate(() => (window as unknown as { crumb: { acceptAll(): void } }).crumb.acceptAll());
    await page.waitForTimeout(300);
    expect(await page.locator("iframe").getAttribute("src")).toBeNull();
    expect(await page.frameLocator("iframe").getByRole("button").count()).toBe(0);
    await page.context().close();
  });
});
