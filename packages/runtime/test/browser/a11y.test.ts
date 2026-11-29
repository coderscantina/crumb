/** WCAG 2.2 AA through axe on every layout in light and dark, the design guardrails, and a keyboard-only walkthrough. */
import { afterAll, afterEach, beforeAll, describe, expect, test } from "bun:test";
import AxeBuilder from "@axe-core/playwright";
import { type Browser, chromium, type Locator, type Page } from "playwright";
import type { Config } from "../../src/contract.ts";
import type { FixtureServer } from "../../../fixtures/src/index.ts";
import { banner, open, serve } from "./harness.ts";

const WCAG = ["wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "wcag22aa"];
const layouts: [Config["theme"]["layout"], Config["theme"]["position"]][] = [
  ["bar", "bottom"],
  ["box", "bottom-right"],
  ["modal", "center"],
  ["inline", "center"],
];

let browser: Browser;
const servers: FixtureServer[] = [];
const pages: Page[] = [];

beforeAll(async () => {
  browser = await chromium.launch();
});

afterEach(async () => {
  await Promise.all(pages.splice(0).map((page) => page.context().close()));
  await Promise.all(servers.splice(0).map((server) => server.stop()));
});

afterAll(() => browser.close());

async function visit(url: string, layout: Config["theme"]["layout"], position: Config["theme"]["position"], colorScheme: "light" | "dark" = "light") {
  const server = await serve({ edit: (config) => ({ ...config, theme: { ...config.theme, layout, position } }) });
  servers.push(server);
  const page = await open(browser, server.url(url), { colorScheme });
  pages.push(page);
  await banner(page).waitFor();
  return page;
}

async function violations(page: Page): Promise<string[]> {
  // Contrast is only meaningful once the entrance animation has finished.
  await page.waitForFunction(() =>
    (document.querySelector("[data-crumb-banner]")?.shadowRoot?.getAnimations() ?? []).every((animation) => animation.playState === "finished"),
  );
  const { violations } = await new AxeBuilder({ page }).withTags(WCAG).analyze();
  return violations.flatMap((violation) => violation.nodes.map((node) => `${violation.id} ${node.target.join(" ")}: ${node.failureSummary}`));
}

/** The label of the focused element, looking into the banner's shadow root and into same-origin iframes. */
const focused = (page: Page) =>
  page.evaluate(() => {
    let element = document.activeElement;
    while (element?.shadowRoot?.activeElement) element = element.shadowRoot.activeElement;
    if (!element || element === document.body) return "";
    if (element instanceof HTMLInputElement) return element.labels?.[0]?.textContent?.trim() ?? "";
    return element.getAttribute("aria-label") ?? element.textContent?.trim() ?? "";
  });

async function tabTo(page: Page, label: string): Promise<void> {
  for (let presses = 0; presses < 20; presses++) {
    if ((await focused(page)) === label) return;
    await page.keyboard.press("Tab");
  }
  throw new Error(`Tab never reached ${label}, last focus: ${await focused(page)}`);
}

describe("axe", () => {
  for (const [layout, position] of layouts) {
    for (const scheme of ["light", "dark"] as const) {
      test(`${layout} layout, ${scheme}, first layer and settings layer`, async () => {
        const page = await visit("http://blog.localhost/post", layout, position, scheme);
        expect(await violations(page)).toEqual([]);
        await page.evaluate(() => (window as unknown as { crumb: { open(): void } }).crumb.open());
        await page.getByRole("dialog", { name: "Privacy settings" }).last().waitFor();
        await page.locator("[data-crumb-banner] details").first().evaluate((details) => ((details as HTMLDetailsElement).open = true));
        expect(await violations(page)).toEqual([]);
      });
    }
  }

  test("the fixture themes, a fixed dark palette and a custom primary colour", async () => {
    for (const host of ["blog-tcf", "blog"]) {
      const server = await serve();
      servers.push(server);
      const page = await open(browser, server.url(`http://${host}.localhost/`));
      pages.push(page);
      await banner(page).waitFor();
      expect(await violations(page)).toEqual([]);
    }
  });
});

describe("guardrails", () => {
  // German has the longest word on these buttons, and under about 330 px of banner it no longer fits half the row.
  const sizes = [
    { locale: "en", width: 1280, reject: "Reject all", accept: "Accept all" },
    { locale: "de", width: 360, reject: "Alle ablehnen", accept: "Alle akzeptieren" },
    { locale: "de", width: 320, reject: "Alle ablehnen", accept: "Alle akzeptieren" },
    // Here the box and modal once fitted both buttons in one row, but not at the same width.
    { locale: "de", width: 305, reject: "Alle ablehnen", accept: "Alle akzeptieren" },
  ] as const;
  for (const [layout, position] of layouts) {
    for (const { locale, width, reject, accept } of sizes) {
      test(`${layout}, ${locale} at ${width} px: Reject all and Accept all have the same size, weight and colours`, async () => {
        const server = await serve({
          edit: (config) => ({
            ...config,
            theme: { ...config.theme, layout, position },
            locales: { ...config.locales, available: [locale], default: locale },
          }),
        });
        servers.push(server);
        const page = await open(browser, server.url("http://shop.localhost/"), { viewport: { width, height: 740 } });
        pages.push(page);
        await banner(page).waitFor();
        const look = (layer: Locator, name: string) =>
          layer.getByRole("button", { name, exact: true }).evaluate((button) => {
            const style = getComputedStyle(button);
            const box = button.getBoundingClientRect();
            return [Math.round(box.width), Math.round(box.height), style.fontSize, style.fontWeight, style.color, style.backgroundColor, style.borderColor];
          });
        /** Buttons of the layer whose label does not fit, and the layer itself if it scrolls sideways. */
        const overflowing = (layer: Locator) =>
          layer.evaluate((element) =>
            [element, ...element.querySelectorAll("button")].filter((box) => box.scrollWidth > box.clientWidth).map((box) => box.textContent),
          );
        const check = async (layer: Locator) => {
          expect(await look(layer, reject)).toEqual(await look(layer, accept));
          expect(await overflowing(layer)).toEqual([]);
        };
        await check(banner(page));
        await page.evaluate(() => (window as unknown as { crumb: { open(): void } }).crumb.open());
        const settings = page.locator("[data-crumb-banner] .settings");
        await settings.waitFor();
        await check(settings);
      });
    }
  }

  test("no animation with prefers-reduced-motion", async () => {
    const server = await serve();
    servers.push(server);
    const page = await open(browser, server.url("http://shop.localhost/"), { reducedMotion: "reduce" });
    pages.push(page);
    expect(await banner(page).evaluate((layer) => getComputedStyle(layer).animationName)).toBe("none");
  });
});

describe("keyboard only", () => {
  test("box: reach the banner first, change a category in settings, save", async () => {
    const page = await visit("http://shop.localhost/", "box", "bottom-right");
    await page.keyboard.press("Tab");
    expect(await focused(page)).toBe("privacy policy");
    await tabTo(page, "Settings");
    await page.keyboard.press("Enter");
    await tabTo(page, "Analytics");
    await page.keyboard.press("Space");
    await tabTo(page, "Save choices");
    await page.keyboard.press("Enter");
    expect(await page.evaluate(() => (window as unknown as { crumb: { state(): { choices: unknown } } }).crumb.state().choices)).toEqual({
      functional: false,
      analytics: true,
      marketing: false,
    });
    expect(await banner(page).count()).toBe(0);
  });

  test("settings: Escape returns to the first layer with focus on Settings", async () => {
    const page = await visit("http://shop.localhost/", "bar", "bottom");
    await tabTo(page, "Settings");
    await page.keyboard.press("Enter");
    await page.keyboard.press("Escape");
    expect(await focused(page)).toBe("Settings");
    expect(await banner(page).isVisible()).toBe(true);
  });

  test("modal: focus starts in the dialog, stays there, and Escape makes no choice", async () => {
    const page = await visit("http://shop.localhost/", "modal", "center");
    await page.keyboard.press("Escape");
    expect(await banner(page).isVisible()).toBe(true);
    const labels = new Set<string>();
    for (let presses = 0; presses < 8; presses++) {
      await page.keyboard.press("Tab");
      labels.add(await focused(page));
    }
    // Tab leaves a modal dialog only for the browser's own controls, reported here as the body.
    expect([...labels].filter(Boolean).sort()).toEqual(["Accept all", "Reject all", "Settings", "privacy policy"]);
    await tabTo(page, "Reject all");
    await page.keyboard.press("Enter");
    expect(await page.evaluate(() => (window as unknown as { crumb: { state(): { consentId: string | null } } }).crumb.state().consentId)).not.toBeNull();
  });

  test("floating button: reached by Tab with a visible focus ring, opens settings, gets focus back, passes axe", async () => {
    const server = await serve({ edit: (config) => ({ ...config, theme: { ...config.theme, floatingButton: "bottom-right" } }) });
    servers.push(server);
    const page = await open(browser, server.url("http://shop.localhost/"), { reducedMotion: "reduce" });
    pages.push(page);
    await banner(page).getByRole("button", { name: "Reject all" }).click();
    const floating = page.getByRole("button", { name: "Cookie settings" });
    await floating.waitFor();
    expect(await floating.evaluate((button) => getComputedStyle(button).animationName)).toBe("none");
    await tabTo(page, "Cookie settings");
    expect(await floating.evaluate((button) => getComputedStyle(button).outlineStyle)).toBe("solid");
    await page.keyboard.press("Enter");
    await page.getByRole("dialog").waitFor();
    await page.keyboard.press("Escape");
    expect(await focused(page)).toBe("Cookie settings");
    expect(await violations(page)).toEqual([]);
  });

  test("a click-to-load placeholder works by keyboard", async () => {
    const page = await visit("http://blog.localhost/post", "box", "bottom-right");
    await page.frameLocator("iframe").getByRole("button", { name: "Load content" }).focus();
    await page.keyboard.press("Enter");
    await page.waitForFunction(() => document.querySelector("iframe")?.getAttribute("src"));
  });
});
