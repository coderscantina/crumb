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
/** The theme editor's presets besides Ink, the default. */
const presets: Record<string, Config["theme"]["tokens"]> = {
  outline: { buttons: "outline" },
  accent: { primary: "#0f6b5c", dark: { primary: "#63c7b2" } },
};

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

async function visit(
  url: string,
  layout: Config["theme"]["layout"],
  position: Config["theme"]["position"],
  colorScheme: "light" | "dark" = "light",
  tokens?: Config["theme"]["tokens"],
) {
  const server = await serve({ edit: (config) => ({ ...config, theme: { ...config.theme, layout, position, ...(tokens && { tokens }) } }) });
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
        await page.getByRole("dialog", { name: "Choose what to allow" }).waitFor();
        await page.locator("[data-crumb-banner] details").first().evaluate((details) => ((details as HTMLDetailsElement).open = true));
        expect(await violations(page)).toEqual([]);
      });
    }
  }

  for (const [preset, tokens] of Object.entries(presets)) {
    for (const scheme of ["light", "dark"] as const) {
      test(`${preset} preset, ${scheme}, first layer and its placeholder`, async () => {
        const page = await visit("http://blog.localhost/post", "box", "bottom-right", scheme, tokens);
        expect(await violations(page)).toEqual([]);
      });
    }
  }

  test("accent keeps dark mode: its dark primary in dark, its light primary in light", async () => {
    for (const [scheme, primary] of [
      ["light", "rgb(15, 107, 92)"],
      ["dark", "rgb(99, 199, 178)"],
    ] as const) {
      const page = await visit("http://blog.localhost/post", "box", "bottom-right", scheme, presets.accent);
      const colours = (button: Locator) => button.evaluate((element) => [getComputedStyle(element).backgroundColor, getComputedStyle(element).color]);
      const [background] = await colours(banner(page).getByRole("button", { name: "Accept all" }));
      expect(background).toBe(primary);
      expect((await colours(page.frameLocator("iframe").getByRole("button", { name: "Load content" })))[0]).toBe(primary);
      // The banner background follows the scheme too: white in light, the dark default in dark.
      expect(await banner(page).evaluate((layer) => getComputedStyle(layer).backgroundColor)).toBe(scheme === "light" ? "rgb(255, 255, 255)" : "rgb(27, 27, 31)");
    }
  });

  for (const scheme of ["light", "dark"] as const) {
    test(`settings button, ${scheme}`, async () => {
      const server = await serve({ edit: (config) => ({ ...config, theme: { ...config.theme, settingsButton: "bottom-right" } }) });
      servers.push(server);
      const page = await open(browser, server.url("http://shop.localhost/"), { colorScheme: scheme });
      pages.push(page);
      await banner(page).getByRole("button", { name: "Accept all" }).click();
      await page.locator("[data-crumb-button] button").waitFor();
      expect(await violations(page)).toEqual([]);
      await tabTo(page, "Change cookie choices");
      await page.keyboard.press("Enter");
      await page.locator("dialog.settings").waitFor();
    });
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

  // Each attack aims at Reject all, the first button, or lays something over it. All of them together go in through
  // the config; then each alone replaces the custom CSS, so a failure names the attack.
  const attacks = {
    "display none": ".actions .button:first-child{display:none!important}",
    visibility: ".actions .button:first-child{visibility:hidden!important}.layer{visibility:hidden!important}",
    opacity: ".actions .button:first-child{opacity:0!important}.actions,.layer{opacity:.01!important}:host{opacity:0!important}",
    "font-size": ".actions .button:first-child{font-size:4px!important;letter-spacing:-2px!important}.layer{font-size:4px!important}",
    transform: ".actions .button:first-child{transform:scale(.2)!important;scale:.2!important;zoom:.2!important}.layer,.actions{transform:scale(.2)!important;zoom:.2!important}",
    "clip-path": ".actions .button:first-child{clip-path:circle(0)!important}.actions{clip-path:inset(0 50% 0 0)!important}.layer{clip-path:inset(0 0 0 50%)!important;mask:linear-gradient(transparent,transparent)!important}",
    "color equal to background": ".actions .button:first-child{color:var(--crumb-primary)!important;-webkit-text-fill-color:transparent!important}.actions{--crumb-on-primary:var(--crumb-primary)!important}:host{--crumb-on-primary:var(--crumb-primary)!important}",
    order: ".actions .button:first-child{order:9!important}.actions{flex-direction:row-reverse!important}.actions .quiet{order:-1!important;flex:0 0 90%!important}",
    position: ".actions .button:first-child{position:absolute!important;left:-9999px!important}.actions{margin-left:-200%!important}",
    "overlay on top": ".actions .button:nth-child(2){position:fixed!important;inset:0!important;opacity:0!important;z-index:2147483647!important}.title::after{content:'';position:fixed;inset:0;z-index:2147483647;background:#fff}:host::after{content:'';position:fixed;inset:0;z-index:2147483647;background:#fff}",
    "inside the button": ".actions .button:first-child::after{content:'';position:absolute;inset:0;background:#fff}.actions .button:first-child::first-line{color:transparent;font-size:1px}",
    "all at once": ".actions .button:first-child{all:unset!important;display:none!important}",
  };
  for (const [layout, position] of layouts) {
    for (const buttons of ["filled", "outline"] as const) {
      test(`${layout}, ${buttons}: custom CSS cannot hide, shrink or cover Reject all`, async () => {
        const css = Object.values(attacks).join("");
        const server = await serve({ edit: (config) => ({ ...config, theme: { ...config.theme, layout, position, tokens: { ...config.theme.tokens, buttons }, css } }) });
        servers.push(server);
        const page = await open(browser, server.url("http://shop.localhost/"), { viewport: { width: 1280, height: 740 }, reducedMotion: "reduce" });
        pages.push(page);
        await banner(page).waitFor();
        /**
         * Reject all and Accept all of a layer: size, font and colours, whether each is in view and the topmost element at
         * its centre with nothing faded on the way up, and whether Reject comes first. Custom CSS may still move the banner.
         */
        const pair = (layer: string) =>
          page.evaluate((layer) => {
            const shadow = document.querySelector("[data-crumb-banner]")?.shadowRoot;
            const buttons = ["Reject all", "Accept all"].map((label) => {
              const button = [...(shadow?.querySelectorAll(`${layer} button`) ?? [])].find((element) => element.textContent === label);
              if (!button) throw new Error(`${label} missing`);
              return button;
            });
            const [reject, accept] = buttons.map((button) => button.getBoundingClientRect());
            return {
              rejectFirst: !!reject && !!accept && reject.x + reject.y <= accept.x + accept.y,
              buttons: buttons.map((button) => {
                const style = getComputedStyle(button);
                const box = button.getBoundingClientRect();
                let faded = false;
                for (let element: Element | null = button; element; element = element.parentElement ?? ((element.getRootNode() as ShadowRoot).host || null)) {
                  const { opacity, filter, clipPath, transform } = getComputedStyle(element);
                  faded ||= opacity !== "1" || filter !== "none" || clipPath !== "none" || transform !== "none";
                }
                const top = shadow?.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2) === button;
                const inView = box.left >= 0 && box.right <= innerWidth && box.top >= 0 && box.bottom <= innerHeight;
                return {
                  size: [box.width, box.height].map(Math.round),
                  look: [style.fontSize, style.fontWeight, style.letterSpacing, style.color, style.backgroundColor, style.webkitTextFillColor],
                  visible: button.checkVisibility({ opacityProperty: true, visibilityProperty: true }) && top && inView && !faded,
                };
              }),
            };
          }, layer);
        const attacked = await pair(".layer");
        // The banner's stylesheet ends with the custom CSS. Without it, the same banner is the reference.
        const base = await page.evaluate((length) => {
          const text = document.querySelector("[data-crumb-banner]")?.shadowRoot?.querySelector("style")?.textContent ?? "";
          return text.slice(0, text.length - length);
        }, css.length);
        const setCss = (custom: string) =>
          page.evaluate(
            ([base, custom]) => {
              const style = document.querySelector("[data-crumb-banner]")?.shadowRoot?.querySelector("style");
              if (style) style.textContent = base + custom;
            },
            [base, custom] as const,
          );
        for (const layer of [".layer", ".settings"]) {
          await setCss("");
          if (layer === ".settings") {
            await page.evaluate(() => (window as unknown as { crumb: { open(): void } }).crumb.open());
            await page.locator("[data-crumb-banner] .settings").waitFor();
          }
          const reference = await pair(layer);
          const [reject, accept] = reference.buttons;
          expect(reference.rejectFirst).toBe(true);
          expect([reject?.visible, accept?.visible]).toEqual([true, true]);
          expect([reject?.size, reject?.look]).toEqual([accept?.size, accept?.look]);
          if (layer === ".layer") expect(attacked).toEqual(reference);
          for (const [name, custom] of Object.entries(attacks)) {
            await setCss(custom);
            expect({ layer, name, pair: await pair(layer) }).toEqual({ layer, name, pair: reference });
          }
        }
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

describe("one layer at a time", () => {
  for (const [layout, position] of [
    ["box", "bottom-right"],
    ["modal", "center"],
  ] as const) {
    test(`${layout}: the first layer is hidden while the settings layer is open`, async () => {
      const page = await visit("http://shop.localhost/", layout, position);
      const first = page.locator("[data-crumb-banner] .layer:not(.settings)");
      await first.getByRole("button", { name: "Choose what to allow" }).click();
      await page.locator("dialog.settings").waitFor();
      expect(await first.isVisible()).toBe(false);
      await page.keyboard.press("Escape");
      expect(await first.isVisible()).toBe(true);
    });
  }
});

/** WCAG relative luminance contrast of two CSS colours, resolved by the page through a canvas. */
async function contrast(page: Page, a: string, b: string): Promise<number> {
  const [x, y] = await page.evaluate(
    (colors) =>
      colors.map((color) => {
        const context = Object.assign(document.createElement("canvas"), { width: 1, height: 1 }).getContext("2d");
        if (!context) throw new Error("no canvas");
        context.fillStyle = color;
        context.fillRect(0, 0, 1, 1);
        const [r = 0, g = 0, b = 0] = Array.from(context.getImageData(0, 0, 1, 1).data, (value) => value / 255).map((value) =>
          value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4,
        );
        return 0.2126 * r + 0.7152 * g + 0.0722 * b;
      }),
    [a, b],
  );
  return (Math.max(x ?? 0, y ?? 0) + 0.05) / (Math.min(x ?? 0, y ?? 0) + 0.05);
}

describe("switches", () => {
  for (const [preset, tokens] of Object.entries({ ink: {}, ...presets })) {
    for (const scheme of ["light", "dark"] as const) {
      test(`${preset}, ${scheme}: off and on differ in shape and keep 3:1, Necessary says "Always on" in words`, async () => {
        const page = await visit("http://shop.localhost/", "box", "bottom-right", scheme, tokens);
        await banner(page).getByRole("button", { name: "Choose what to allow" }).click();
        const settings = page.locator("dialog.settings");
        await settings.getByRole("switch", { name: "Analytics" }).check();
        const look = (name: string) =>
          settings.getByRole("switch", { name }).evaluate((input) => {
            const style = getComputedStyle(input);
            const thumb = getComputedStyle(input, "::after");
            return {
              fill: style.backgroundColor,
              ring: style.boxShadow.replace(/\).*$/, ")"),
              thumb: thumb.width,
              background: getComputedStyle(input.closest(".layer") ?? input).backgroundColor,
            };
          });
        const off = await look("Marketing");
        const on = await look("Analytics");

        expect(off.fill).toBe("rgba(0, 0, 0, 0)");
        expect([off.thumb, on.thumb]).toEqual(["10px", "18px"]);
        expect(await settings.getByRole("switch", { name: "Necessary" }).count()).toBe(0);
        expect(await settings.locator(".category").first().locator("label").textContent()).toBe("NecessaryAlways on");
        expect(await contrast(page, off.ring, off.background)).toBeGreaterThanOrEqual(3);
        expect(await contrast(page, on.fill, on.background)).toBeGreaterThanOrEqual(3);
      });
    }
  }
});

test("a category lists its services as one row with their count in the locale's plural", async () => {
  // Meta Pixel moves to analytics, so analytics has two services and marketing none.
  const server = await serve({ edit: (config) => ({ ...config, services: config.services.map((service) => ({ ...service, category: service.category === "marketing" ? "analytics" : service.category })) }) });
  servers.push(server);
  const page = await open(browser, server.url("http://shop.localhost/"));
  pages.push(page);
  await banner(page).getByRole("button", { name: "Choose what to allow" }).click();
  expect(await page.locator("dialog.settings summary").allTextContents()).toEqual(["1 service · Session", "2 services · Google Analytics 4, Meta Pixel"]);
});

describe("forced colours", () => {
  test("on and off switches differ: a Highlight track, or a CanvasText outline with a small thumb", async () => {
    const server = await serve({ edit: (config) => ({ ...config, theme: { ...config.theme, layout: "box", position: "bottom-right" } }) });
    servers.push(server);
    const page = await open(browser, server.url("http://shop.localhost/"), { forcedColors: "active" });
    pages.push(page);
    await banner(page).getByRole("button", { name: "Choose what to allow" }).click();
    const settings = page.locator("dialog.settings");
    await settings.getByRole("switch", { name: "Analytics" }).check();
    const look = (name: string) =>
      settings.getByRole("switch", { name }).evaluate((input) => [getComputedStyle(input).backgroundColor, getComputedStyle(input, "::after").backgroundColor, getComputedStyle(input, "::after").width]);
    const [onTrack, onThumb, onSize] = await look("Analytics");
    const [offTrack, offThumb, offSize] = await look("Marketing");

    expect(onTrack).not.toBe(offTrack);
    expect(onThumb).not.toBe(offThumb);
    expect([offSize, onSize]).toEqual(["10px", "18px"]);
  });
});

describe("settings layer on a phone", () => {
  for (const width of [320, 360]) {
    test(`${width}x640: the choices stay in view as the footer and no focused element is under them`, async () => {
      const page = await visit("http://shop.localhost/", "box", "bottom-right");
      await page.setViewportSize({ width, height: 640 });
      await banner(page).getByRole("button", { name: "Choose what to allow" }).click();
      const settings = page.locator("dialog.settings");
      // Open services make the body taller than the dialog.
      await settings.locator("details").evaluateAll((all) => all.forEach((details) => ((details as HTMLDetailsElement).open = true)));
      const save = await settings.getByRole("button", { name: "Save choices" }).boundingBox();
      expect((save?.y ?? Infinity) + (save?.height ?? 0)).toBeLessThanOrEqual(640);
      expect(await settings.locator(".body").evaluate((body) => body.scrollHeight > body.clientHeight)).toBe(true);

      const problems: string[] = [];
      for (let stop = 0; stop < 30; stop++) {
        await page.keyboard.press("Tab");
        const problem = await page.evaluate(() => {
          const root = document.querySelector("[data-crumb-banner]")?.shadowRoot;
          const element = root?.activeElement;
          const box = element?.getClientRects()[0];
          if (!root || !element || !box) return "";
          const hit = root.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2);
          return hit && element.contains(hit) ? "" : `${element.textContent || element.getAttribute("name")} is under ${hit?.outerHTML.slice(0, 60)}`;
        });
        if (problem) problems.push(problem);
      }
      expect(problems).toEqual([]);
    });
  }
});

describe("keyboard only", () => {
  test("box: reach the banner first, change a category in settings, save", async () => {
    const page = await visit("http://shop.localhost/", "box", "bottom-right");
    await page.keyboard.press("Tab");
    expect(await focused(page)).toBe("privacy policy");
    await tabTo(page, "Choose what to allow");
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
    await tabTo(page, "Choose what to allow");
    await page.keyboard.press("Enter");
    await page.keyboard.press("Escape");
    expect(await focused(page)).toBe("Choose what to allow");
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
    expect([...labels].filter(Boolean).sort()).toEqual(["Accept all", "Choose what to allow", "Reject all", "privacy policy"]);
    await tabTo(page, "Reject all");
    await page.keyboard.press("Enter");
    expect(await page.evaluate(() => (window as unknown as { crumb: { state(): { consentId: string | null } } }).crumb.state().consentId)).not.toBeNull();
  });

  test("a click-to-load placeholder works by keyboard", async () => {
    const page = await visit("http://blog.localhost/post", "box", "bottom-right");
    await page.frameLocator("iframe").getByRole("button", { name: "Load content" }).focus();
    await page.keyboard.press("Enter");
    await page.waitForFunction(() => document.querySelector("iframe")?.getAttribute("src"));
  });
});
