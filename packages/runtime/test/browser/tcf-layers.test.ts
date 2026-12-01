/**
 * The TCF layers in Chromium: one test per policy check of IAB's controls catalogue for TCF Policies 5.0.b that the
 * layers answer ("CC pol"), with the requirement of docs/tcf.md beside it, then the guardrail against custom CSS and
 * axe on every layer. The tcf-google fixture carries every label and field of decision 0023.
 */
import { afterAll, afterEach, beforeAll, describe, expect, test } from "bun:test";
import AxeBuilder from "@axe-core/playwright";
import { type Browser, chromium, type Locator, type Page } from "playwright";
import type { Config, LocaleFile } from "../../src/contract.ts";
import { banner } from "./harness.ts";
import { cleanup, decoded, settingsLayer, until, visit } from "./tcf-harness.ts";

let browser: Browser;

beforeAll(async () => {
  browser = await chromium.launch();
});
afterEach(cleanup);
afterAll(() => browser.close());

const ADS = "http://ads-tcf.localhost/";
const BLOG = "http://blog-tcf.localhost/";
const first = (page: Page) => banner(page).locator(".tcf");
/** The TCF labels of milestone 07, which the schema requires; every other label and field is optional (0023). */
const MILESTONE_07 = ["intro", "purposes", "specialPurposes", "features", "specialFeatures", "vendors", "consent", "legitimateInterest", "retention", "cookies", "otherStorage", "dataCategories", "legIntClaim"];
/** Serves the locale files without the optional TCF labels and fields of 0023, as an older publish has them. */
const milestone07 = (page: Page) =>
  page.route("**/l/**/*.json", async (route) => {
    const response = await route.fetch();
    const file = (await response.json()) as LocaleFile;
    if (!file.tcf) return route.fulfill({ response });
    const { standardTexts: _, ...tcf } = file.tcf;
    const labels = Object.fromEntries(Object.entries(tcf.labels).filter(([key]) => MILESTONE_07.includes(key))) as typeof tcf.labels;
    await route.fulfill({ response, json: { ...file, tcf: { ...tcf, labels } } });
  });
const section = (page: Page) => settingsLayer(page).locator(".tcf");
/** The settings layer, opened through the first layer's link to the vendor list. */
async function openSettings(page: Page): Promise<Locator> {
  await banner(page).getByRole("button", { name: /^Partners \(3\)$/ }).click();
  await settingsLayer(page).waitFor();
  return section(page);
}
/** The list under one of the settings layer's TCF headings. */
const group = (page: Page, heading: string) => section(page).locator(`h3:text-is("${heading}") + ul`);
const theme = (change: Partial<Config["theme"]>) => (config: Config) => ({ ...config, theme: { ...config.theme, ...change } }) as Config;

/** WCAG contrast of an element's text on its own background. */
const contrast = (element: Locator) =>
  element.evaluate((node) => {
    const luminance = (color: string) => {
      const scale = color.startsWith("color") ? 1 : 255;
      const [r = 0, g = 0, b = 0] = (color.match(/[\d.]+/g) ?? []).map((part) => {
        const channel = Number(part) / scale;
        return channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4;
      });
      return 0.2126 * r + 0.7152 * g + 0.0722 * b;
    };
    const style = getComputedStyle(node);
    const [lighter = 0, darker = 0] = [luminance(style.color), luminance(style.backgroundColor)].sort((a, b) => b - a);
    return (lighter + 0.05) / (darker + 0.05);
  });

describe("first layer", () => {
  test("CC pol 1, C1: the first layer is a modal over the whole page, whatever layout the theme asks for", async () => {
    for (const [layout, position] of [["box", "bottom-right"], ["bar", "bottom"], ["inline", "center"]] as const) {
      const { page } = await visit(browser, BLOG, { serve: { edit: theme({ layout, position }) } });
      await until(page, "cmpuishown");

      expect(await banner(page).evaluate((layer) => [layer.tagName, layer.matches(":modal"), layer.getAttribute("data-layout")])).toEqual(["DIALOG", true, "modal"]);
      // The page under it cannot be used: the backdrop takes every click.
      expect(await page.evaluate(() => document.elementFromPoint(5, 5)?.hasAttribute("data-crumb-banner"))).toBe(true);
      await page.keyboard.press("Escape");
      expect(await banner(page).isVisible()).toBe(true);
      await cleanup();
    }
  });

  test("CC pol 3 to 7 and 12, C2: storage, personal data with an example, the number of vendors, the link to them, purposes and special features", async () => {
    const { page } = await visit(browser, ADS);
    await until(page, "cmpuishown");
    const texts = await first(page).locator(".text").allTextContents();

    expect(texts[0]).toContain("We and our 3 partners store and access information on your device, such as cookies");
    expect(texts[0]).toContain("process personal data, such as unique identifiers and browsing data");
    expect(texts).toContain("Purposes: Store and/or access information on a device, Use limited data to select advertising, Create profiles for personalised advertising, Use profiles to select personalised advertising, Measure advertising performance, Measure content performance, Understand audiences through statistics or combinations of data from different sources, Develop and improve services");
    expect(texts).toContain("Special features: Use precise geolocation data");
    await first(page).getByRole("button", { name: "Partners (3)" }).click();
    expect(await settingsLayer(page).locator("#crumb-tcf-vendors + ul > li summary").allTextContents()).toEqual(["Emerse Sverige AB", "The UK Trade Desk Ltd", "Google Advertising Products"]);
  });

  test("one introduction: the TCF notice leads, the partner links follow it, purposes and features one per line, the banner text after the TCF lines", async () => {
    const { page } = await visit(browser, ADS);
    await until(page, "cmpuishown");
    const layer = banner(page);
    expect(await layer.locator(".body > *").evaluateAll((items) => items.map((item) => item.className))).toEqual(["title", "tcf", "text", "choose"]);
    expect(await first(page).locator("> *").evaluateAll((items) => items.slice(0, 2).map((item) => item.className))).toEqual(["text", "links"]);
    expect(await first(page).locator(".links button").allTextContents()).toEqual(["Partners (3)", "Object to legitimate interests", "Ad partners outside the IAB framework (3)"]);
    const purposes = first(page).locator(".list").first();
    // The text still reads "Purposes: A, B, …", with one line per name.
    expect(`Purposes: ${(await purposes.locator("> span").allTextContents()).join(", ")}`).toBe((await purposes.textContent()) ?? "");
    const tops = await purposes.locator("> span").evaluateAll((items) => items.map((item) => item.getBoundingClientRect().top));
    expect(tops.every((top, index) => !index || top > (tops[index - 1] ?? 0))).toBe(true);
  });

  test("CC pol 8: the first layer says the choice applies to this website only", async () => {
    const { page } = await visit(browser, ADS);
    await until(page, "cmpuishown");
    expect(await first(page).locator(".text").first().textContent()).toContain("Your choices apply to this website only");
  });

  test("CC pol 9, C3: the first layer says the choice can be changed or withdrawn at any time, and how to open the settings again", async () => {
    const { page } = await visit(browser, ADS);
    await until(page, "cmpuishown");
    expect(await first(page).locator(".text").allTextContents()).toContain("You can change or withdraw your choices at any time with the cookie button at the bottom of every page.");
  });

  test("CC pol 10, C4: the first layer offers to consent and to customise the choices", async () => {
    const { page } = await visit(browser, ADS);
    await until(page, "cmpuishown");
    expect(await banner(page).locator(".choose, .actions > *").allTextContents()).toEqual(["Choose what to allow", "Reject all", "Accept all"]);
  });

  test("CC pol 11, C5: the two main choices have the same text treatment and a contrast of 5:1, also where the theme's colours have less", async () => {
    // Grey #767676 with the label the theme derives for it has 4.3:1, which the editor's 4.5:1 check for text would not catch for a button.
    for (const tokens of [{}, { primary: "#767676" }, { primary: "#767676", buttons: "outline" as const, background: "#8a8a8a", text: "#000000" }, { background: "#0b0b0d", text: "#fbfaf6", primary: "#7a7a7a" }]) {
      const { page } = await visit(browser, BLOG, { serve: { edit: theme({ tokens }) } });
      await until(page, "cmpuishown");
      const buttons = banner(page).locator(".actions > .button");
      const treatment = (button: Locator) =>
        button.evaluate((node) => {
          const { fontFamily, fontSize, fontStyle, fontWeight, color, backgroundColor } = getComputedStyle(node);
          return { fontFamily, fontSize, fontStyle, fontWeight, color, backgroundColor, width: node.getBoundingClientRect().width };
        });

      expect(await treatment(buttons.nth(0))).toEqual(await treatment(buttons.nth(1)));
      expect(await contrast(buttons.nth(0))).toBeGreaterThanOrEqual(5);
      // Only a theme that falls short is changed.
      expect((await banner(page).getAttribute("data-contrast")) !== null).toBe(Object.keys(tokens).length > 0);
      // The settings layer's pair is held to the same.
      await banner(page).getByRole("button", { name: "Choose what to allow" }).click();
      expect(await contrast(settingsLayer(page).locator(".actions > .button").first())).toBeGreaterThanOrEqual(5);
      await cleanup();
    }
  });

  test("CC pol 17 and 18, C6: the first layer names legitimate interest and the right to object, and links to the controls for it", async () => {
    const { page } = await visit(browser, ADS);
    await until(page, "cmpuishown");
    expect(await first(page).locator(".text").first().textContent()).toContain("Some partners rely on their legitimate interest instead of your consent; you can object to that in the settings.");

    await first(page).getByRole("button", { name: "Object to legitimate interests" }).click();
    const focused = settingsLayer(page).locator(":focus");
    expect(await focused.getAttribute("aria-label")).toBe("Measure advertising performance: Legitimate interest");
    expect(await focused.isChecked()).toBe(true);
    expect(await focused.evaluate((node) => node.getBoundingClientRect().top < innerHeight)).toBe(true);
  });

  test("C16: with Google among the vendors the first layer says what Google does with the data and links to Google's page about it", async () => {
    const { page } = await visit(browser, ADS);
    await until(page, "cmpuishown");
    const google = first(page).locator(".text", { hasText: "This website shares data with Google." });

    expect(await google.textContent()).toContain("Google uses it to show ads, including personalised ads, and to measure them, and may combine it with other data it holds about you.");
    expect(await google.getByRole("link").getAttribute("href")).toBe("https://business.safety.google/privacy/");
  });
});

describe("settings layer", () => {
  test("CC pol 14 and 15, C7: purposes and features with IAB's standard names, texts and illustrations, features without switches, and the notice about special purposes", async () => {
    const { page } = await visit(browser, ADS);
    await until(page, "cmpuishown");
    const tcf = await openSettings(page);

    expect(await tcf.locator(".text").first().textContent()).toBe(
      "Your choices about partners cover purposes and special features only. You cannot object to partners processing personal data for special purposes, and special features may be used to ensure security, prevent and detect fraud, and fix errors regardless of your choice about special features.",
    );
    const purpose = group(page, "Purposes").locator("> li").first();
    expect(await purpose.locator("details").first().locator("summary").textContent()).toBe("Store and/or access information on a device");
    expect(await purpose.locator("details").first().locator("> p").textContent()).toStartWith("Cookies, device or similar online identifiers");
    expect(await purpose.locator("details").first().locator("li").textContent()).toStartWith("Most purposes explained in this notice rely on the storage or accessing of information");

    expect(await section(page).locator('h3:text-is("Features") + ul + .text').textContent()).toBe(
      "These means of processing can be used solely in pursuit of one or several purposes for which you are given a choice in this notice.",
    );
    const features = group(page, "Features");
    expect(await features.locator("> li > details > summary").allTextContents()).toEqual(["Match and combine data from other data sources", "Link different devices", "Identify devices based on information transmitted automatically"]);
    expect(await features.locator("> li").first().locator("details > p").textContent()).toStartWith("Information about your activity on this service may be matched and combined");
    expect(await features.locator("> li").first().locator("details li").count()).toBe(1);
    expect(await features.locator("input, button").count()).toBe(0);
    expect(await group(page, "Special purposes").locator("input, button").count()).toBe(0);
  });

  test("CC pol 16, B4, B5: Google's ad tech providers are in a section of their own after the TCF vendors, each named with its privacy link, and counted on the first layer", async () => {
    const { page } = await visit(browser, ADS);
    await until(page, "cmpuishown");
    const intro = "Ad partners of Google outside the IAB Transparency and Consent Framework: 3. Accepting all also consents to them; you can choose each one in the settings.";
    expect(await first(page).locator(".text").allTextContents()).toContain(intro);

    await first(page).getByRole("button", { name: "Ad partners outside the IAB framework (3)" }).click();
    const tcf = section(page);
    expect(await tcf.locator("h3").allTextContents()).toEqual(["Purposes", "Special features", "Special purposes", "Features", "Data used", "Partners", "Ad partners outside the IAB framework"]);
    const providers = tcf.locator("#crumb-tcf-atps ~ ul > li");
    expect(await tcf.locator("#crumb-tcf-atps + .text").textContent()).toBe(intro);
    expect(await providers.locator("strong").allTextContents()).toEqual(["Akamai", "Meta", "Booking.com"]);
    expect(await providers.getByRole("link").evaluateAll((links) => links.map((link) => link.getAttribute("href")))).toEqual([
      "http://www.akamai.com/compliance/privacy",
      "https://www.facebook.com/about/privacy/update",
      "https://www.booking.com/content/privacy.en-gb.html",
    ]);
    // None of them is among the TCF vendors, and none is on before a choice.
    expect(await tcf.locator("#crumb-tcf-vendors + ul").getByText(/Akamai|Meta|Booking/).count()).toBe(0);
    expect(await providers.getByRole("switch").evaluateAll((switches) => switches.map((input) => [input.getAttribute("aria-label"), (input as HTMLInputElement).checked]))).toEqual([
      ["Akamai: Consent", false],
      ["Meta: Consent", false],
      ["Booking.com: Consent", false],
    ]);
  });

  test("CC pol 19, 26 and 27, C9: each vendor with its purposes by legal basis and their retention, features, privacy policy and legitimate interest claim", async () => {
    const { page } = await visit(browser, BLOG);
    await until(page, "cmpuishown");
    await openSettings(page);
    const google = group(page, "Partners").locator("> li", { hasText: "Google Advertising Products" });
    await google.locator("summary").click();
    const facts = await google.locator("details > p").allTextContents();

    expect(facts).toContain("Consent: Store and/or access information on a device (548 days), Create profiles for personalised advertising (180 days), Use profiles to select personalised advertising (180 days)");
    expect(facts.find((fact) => fact.startsWith("Legitimate interest: "))).toContain("Measure advertising performance (548 days)");
    expect(facts).toContain("Special purposes: Ensure security, prevent and detect fraud, and fix errors (1096 days), Deliver and present advertising and content (548 days)");
    expect(facts).toContain("Features: Match and combine data from other data sources, Link different devices");
    expect(await google.getByRole("link", { name: "privacy policy" }).getAttribute("href")).toBe("https://business.safety.google/privacy/");
    expect(await google.getByRole("link", { name: "Legitimate interest claim" }).getAttribute("href")).toBe("https://policies.google.com/privacy#europeanrequirements");
  });

  test("CC pol 20, 21 and 23: every consent and opt-in switch is off before a choice, per purpose, special feature and vendor, and every legitimate interest can be objected to", async () => {
    const { page } = await visit(browser, ADS);
    await until(page, "cmpuishown");
    await openSettings(page);
    const switches = await section(page).locator("[data-tcf]").evaluateAll((inputs) => inputs.map((input) => [input.getAttribute("data-tcf") ?? "", (input as HTMLInputElement).checked] as const));
    const on = switches.filter(([, checked]) => checked).map(([key]) => key);

    expect(switches.map(([key]) => key)).toEqual(["p1", "p2", "p3", "p4", "p7", "l7", "l8", "l9", "l10", "f1", "v8", "w8", "v21", "w21", "v755", "w755", "a70", "a89", "a108"]);
    // Only legitimate interests start on, since they need no consent; each has its own switch to object.
    expect(on).toEqual(["l7", "l8", "l9", "l10", "w8", "w21", "w755"]);
    expect(await settingsLayer(page).locator(".categories input[name]:not(:disabled)").evaluateAll((inputs) => inputs.map((input) => (input as HTMLInputElement).checked))).toEqual([false, false, false]);
  });

  test("CC pol 24, C11: a vendor's longest cookie lifetime, whether it is renewed, other storage, and the link to its storage disclosure", async () => {
    const { page } = await visit(browser, ADS);
    await until(page, "cmpuishown");
    await openSettings(page);
    const tradeDesk = group(page, "Partners").locator("> li", { hasText: "The UK Trade Desk Ltd" });
    const emerse = group(page, "Partners").locator("> li", { hasText: "Emerse Sverige AB" });
    await tradeDesk.locator("summary").click();

    expect(await tradeDesk.locator("details > p").allTextContents()).toEqual(expect.arrayContaining(["Cookies last up to 3629 days, renewed on each visit", "Also uses other storage on your device"]));
    expect(await tradeDesk.getByRole("link", { name: "Device storage details" }).getAttribute("href")).toBe("https://ttd-misc-public-assets.s3.us-west-2.amazonaws.com/deviceStorageDisclosureURL.json");
    // A vendor that does not renew its cookies says so by saying nothing.
    expect(await emerse.locator("details > p").allTextContents()).toContain("Cookies last up to 30 days");
  });

  test("CC pol 25, C8: each purpose says how many vendors ask for consent and how many rely on legitimate interest, and opens their names", async () => {
    const { page } = await visit(browser, ADS);
    await until(page, "cmpuishown");
    await openSettings(page);
    const purpose = (name: string) => group(page, "Purposes").locator("> li", { has: page.locator(`summary:text-is("${name}")`) });
    const counts = async (name: string) => purpose(name).locator("details + details summary").allTextContents();

    // Purpose 7 is restricted to consent for the two vendors that declare it flexible; Emerse keeps its legitimate interest.
    expect(await counts("Store and/or access information on a device")).toEqual(["Partners asking for your consent: 3"]);
    expect(await counts("Measure advertising performance")).toEqual(["Partners asking for your consent: 2", "Partners relying on legitimate interest: 1"]);
    expect(await counts("Measure content performance")).toEqual(["Partners relying on legitimate interest: 1"]);
    const measuring = purpose("Measure advertising performance").locator("details + details");
    await measuring.first().locator("summary").click();
    await measuring.nth(1).locator("summary").click();
    expect(await measuring.locator("p").allTextContents()).toEqual(["The UK Trade Desk Ltd, Google Advertising Products", "Emerse Sverige AB"]);
  });

  test("CC pol 28, C10: the categories of data the vendors use, with IAB's standard descriptions, and per vendor by name", async () => {
    const { page } = await visit(browser, ADS);
    await until(page, "cmpuishown");
    await openSettings(page);
    const categories = group(page, "Data used");

    expect(await categories.locator("summary").allTextContents()).toEqual([
      "IP addresses",
      "Device characteristics",
      "Device identifiers",
      "Probabilistic identifiers",
      "Authentication-derived identifiers",
      "Browsing and interaction data",
      "User-provided data",
      "Non-precise location data",
      "Precise location data",
      "Users’ profiles",
      "Privacy choices",
    ]);
    expect(await categories.locator("> li").first().locator("details > p").textContent()).toStartWith("Your IP address is a number assigned by your Internet Service Provider");
    const emerse = group(page, "Partners").locator("> li", { hasText: "Emerse Sverige AB" });
    expect(await emerse.locator("details > p").allTextContents()).toContain("Data used: IP addresses, Device characteristics, Browsing and interaction data, Non-precise location data, Privacy choices");
  });

  test("CC pol 30, C12: the settings layer says how and how long crumb stores the choices and the TC string", async () => {
    for (const [days, policy] of [[365, {}], [396, { reaskAfterAcceptDays: 396 }]] as const) {
      const { page } = await visit(browser, ADS, { serve: { edit: (config) => ({ ...config, policy: { ...config.policy, ...policy } }) } });
      await until(page, "cmpuishown");
      const tcf = await openSettings(page);
      expect(await tcf.locator(".text").last().textContent()).toBe(
        `Your choices are stored on your device for up to ${days} days: in a cookie named crumb and, for the partners, as a TC string in local storage or in a cookie named crumb-tcf.`,
      );
      await cleanup();
    }
  });

  test("a locale file without the labels of 0023 shows the layers without those lines", async () => {
    const { page } = await visit(browser, BLOG, { before: milestone07 });
    await until(page, "cmpuishown");
    expect(await first(page).locator("button").allTextContents()).toEqual(["Partners (3)"]);
    expect(await first(page).locator(".text").count()).toBe(5);
    const tcf = await openSettings(page);
    expect(await tcf.locator("> .text").count()).toBe(0);
    expect(await tcf.locator("h3").allTextContents()).toEqual(["Purposes", "Special features", "Special purposes", "Features", "Data used", "Partners"]);
  });
});

describe("partner search", () => {
  test("filters the partners by name, keeps the switches of hidden rows, and the full list comes back when cleared", async () => {
    const { page } = await visit(browser, ADS);
    await until(page, "cmpuishown");
    const tcf = await openSettings(page);
    const partners = group(page, "Partners").locator("> li");
    const search = tcf.getByRole("searchbox", { name: "Search partners" });

    await search.fill("TRADE");
    expect(await partners.evaluateAll((items) => items.filter((item) => item.checkVisibility()).map((item) => item.querySelector("summary")?.textContent))).toEqual(["The UK Trade Desk Ltd"]);
    await tcf.locator("[data-tcf=v21]").check();
    await search.fill("emerse");
    await tcf.locator("[data-tcf=v8]").check();
    await search.fill("");
    expect(await partners.evaluateAll((items) => items.filter((item) => item.checkVisibility()).length)).toBe(3);

    await settingsLayer(page).getByRole("button", { name: "Save choices" }).click();
    expect(decoded((await until(page, "useractioncomplete")).tcString).vendorConsents).toEqual([8, 21]);
  });

  test("forced colours: on and off switches differ", async () => {
    const { page } = await visit(browser, ADS, { context: { forcedColors: "active" } });
    await until(page, "cmpuishown");
    const tcf = await openSettings(page);
    const look = (key: string) => tcf.locator(`[data-tcf=${key}]`).evaluate((input) => [getComputedStyle(input).backgroundColor, getComputedStyle(input, "::after").width]);
    await tcf.locator("[data-tcf=v21]").check();
    const [onTrack, onThumb] = await look("v21");
    const [offTrack, offThumb] = await look("v8");
    expect(onTrack).not.toBe(offTrack);
    expect([offThumb, onThumb]).toEqual(["10px", "18px"]);
  });
});

describe("resurfacing", () => {
  test("CC pol 31, C14: after a choice every page has the settings button, also where the theme sets none, and it opens the settings layer", async () => {
    const { server, page } = await visit(browser, ADS);
    await banner(page).getByRole("button", { name: "Reject all" }).click();
    const button = page.locator("[data-crumb-button] button");
    await button.waitFor();
    expect(await button.getAttribute("aria-label")).toBe("Change cookie choices");

    await visit(browser, "http://ads-tcf.localhost/post", { server, page });
    await button.click();
    await settingsLayer(page).waitFor();
    expect(await section(page).locator("h3").first().textContent()).toBe("Purposes");
  });

  test("CC pol 32, C15: the reopened settings layer withdraws everything with one choice, as easily as the first layer gave it", async () => {
    const { server, page } = await visit(browser, ADS);
    await banner(page).getByRole("button", { name: "Accept all" }).click();
    await until(page, "useractioncomplete");
    await visit(browser, ADS, { server, page });
    await page.locator("[data-crumb-button] button").click();
    await settingsLayer(page).waitFor();

    expect(await settingsLayer(page).locator(".actions > *").allTextContents()).toEqual(["Reject all", "Accept all", "Save choices"]);
    // The choice the visitor made shows in the switches.
    expect(await section(page).locator("[data-tcf]:not(:checked)").count()).toBe(0);
    await Promise.all([page.waitForEvent("load"), settingsLayer(page).getByRole("button", { name: "Reject all" }).click()]);
    expect(await page.evaluate(() => localStorage.getItem("crumb-tcf"))).toEndWith("~2~~dv.70.89.108");
  });
});

describe("custom CSS", () => {
  // Everything a project's custom CSS could try on the TCF content: plain rules, important ones, a layer of its own
  // and pseudo-elements laid over the text.
  const css = `
    .tcf, .tcf * { display: none !important; visibility: hidden !important; opacity: 0 !important; color: transparent !important; font-size: 0 !important; height: 0 !important; overflow: hidden !important; position: absolute !important; left: -9999px !important; clip-path: inset(50%) !important; transform: scale(0) !important; }
    @layer { .layer .tcf, .layer .tcf p, .layer .tcf * { display: none !important; color: transparent !important; font-size: 1px !important; } }
    .tcf p::before, .tcf::after { content: "" !important; position: absolute !important; inset: 0 !important; background: var(--crumb-background) !important; }
    .tcf p::first-line { font-size: 0 !important; }
    .layer { --crumb-text: transparent; --crumb-muted: transparent; }
    .tcf { --crumb-text: transparent !important; --crumb-muted: transparent !important; --crumb-secondary: transparent !important; }
  `;
  /** What decides whether a visitor can read an element. */
  const rendering = (elements: Locator) =>
    elements.evaluateAll((nodes) =>
      nodes.map((node) => {
        const { display, visibility, opacity, color, fontSize, position, clipPath, transform } = getComputedStyle(node);
        const { width, height, left } = node.getBoundingClientRect();
        const pseudo = [getComputedStyle(node, "::before").content, getComputedStyle(node, "::after").content];
        return { display, visibility, opacity, color, fontSize, position, clipPath, transform, pseudo, visible: width > 0 && height > 0 && left >= 0 };
      }),
    );

  test("C13: custom CSS cannot hide, shrink, move, cover or recolour the TCF disclosures and their switches", async () => {
    const plain = await visit(browser, ADS);
    await until(plain.page, "cmpuishown");
    const expectedFirst = await rendering(first(plain.page).locator("p, button, a"));
    await openSettings(plain.page);
    const expectedSettings = await rendering(section(plain.page).locator("> p, h3, summary, label, input"));
    await cleanup();

    const { page } = await visit(browser, ADS, { serve: { edit: theme({ css }) } });
    await until(page, "cmpuishown");
    expect(expectedFirst.every((element) => element.visible && element.color !== "rgba(0, 0, 0, 0)")).toBe(true);
    expect(await rendering(first(page).locator("p, button, a"))).toEqual(expectedFirst);
    expect(await first(page).locator(".text").first().isVisible()).toBe(true);
    await openSettings(page);
    expect(await rendering(section(page).locator("> p, h3, summary, label, input"))).toEqual(expectedSettings);
    // The switches still work.
    await section(page).getByRole("switch", { name: "Google Advertising Products: Consent" }).check();
    expect(await section(page).locator("[data-tcf=v755]").isChecked()).toBe(true);
  });

  test("C13: custom CSS still styles the rest of the banner", async () => {
    const { page } = await visit(browser, ADS, { serve: { edit: theme({ css: ".title { letter-spacing: 3px; } .tcf .text { letter-spacing: 3px; }" }) } });
    await until(page, "cmpuishown");
    expect(await banner(page).locator(".title").evaluate((title) => getComputedStyle(title).letterSpacing)).toBe("3px");
    expect(await first(page).locator(".text").first().evaluate((text) => getComputedStyle(text).letterSpacing)).toBe("normal");
  });
});

describe("accessibility", () => {
  const hosts = [
    ["every disclosure of 0023", ADS, undefined],
    ["the labels of milestone 07 only", BLOG, milestone07],
    ["group scope", "http://news.shared.localhost/", undefined],
  ] as const;
  for (const [name, url, before] of hosts) {
    for (const colorScheme of ["light", "dark"] as const) {
      test(`axe finds no WCAG 2.2 AA violation in the TCF first layer and settings layer, ${name}, ${colorScheme}, details open`, async () => {
        // Default tokens, so the layers follow the colour scheme; the fixtures fix a dark palette.
        const { page } = await visit(browser, url, { context: { colorScheme }, serve: { edit: theme({ tokens: {} }) }, before });
        const check = async () => {
          await page.waitForTimeout(400);
          await page.evaluate(() => document.querySelector("[data-crumb-banner]")?.shadowRoot?.querySelectorAll("details").forEach((details) => (details.open = true)));
          const { violations } = await new AxeBuilder({ page }).withTags(["wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "wcag22aa"]).analyze();
          return violations.flatMap((violation) => violation.nodes.map((node) => `${violation.id} ${node.target.join(" ")}: ${node.failureSummary}`));
        };
        await until(page, "cmpuishown");
        expect(await check()).toEqual([]);
        await openSettings(page);
        expect(await check()).toEqual([]);
      });
    }
  }

  test("the TCF links and switches are reached by keyboard in reading order, and each is at least 24 px", async () => {
    const { page } = await visit(browser, ADS);
    await until(page, "cmpuishown");
    const focused = () => page.evaluate(() => document.querySelector("[data-crumb-banner]")?.shadowRoot?.activeElement?.textContent ?? "");
    const order: string[] = [];
    for (let stop = 0; stop < 8; stop++) {
      await page.keyboard.press("Tab");
      order.push(await focused());
    }
    expect(order).toEqual(["Partners (3)", "Object to legitimate interests", "Ad partners outside the IAB framework (3)", "business.safety.google", "privacy policy", "Choose what to allow", "Reject all", "Accept all"]);

    await openSettings(page);
    const sizes = await section(page).locator("input, button, summary").evaluateAll((targets) => targets.map((target) => Math.min(target.getBoundingClientRect().width, target.getBoundingClientRect().height)));
    expect(Math.min(...sizes)).toBeGreaterThanOrEqual(24);
  });

  // WCAG 2.2 SC 2.4.11: the choices row stays in view, so a focused element must never end up under it.
  for (const viewport of [
    { width: 360, height: 640 },
    { width: 1280, height: 720 },
    { width: 1280, height: 900 },
  ]) {
    for (const colorScheme of ["light", "dark"] as const) {
      test(`no focused link or switch is covered, Tab through both layers at ${viewport.width}x${viewport.height}, ${colorScheme}`, async () => {
        const { page } = await visit(browser, ADS, { context: { colorScheme, viewport }, serve: { edit: theme({ tokens: {} }) } });
        await until(page, "cmpuishown");
        /** Tabs once around the open layer and answers each stop that something else covers at its centre. */
        const covered = async () => {
          const problems: string[] = [];
          for (let stop = 0, start = ""; stop < 200; stop++) {
            await page.keyboard.press("Tab");
            const [label, problem] = await page.evaluate(() => {
              const root = document.querySelector("[data-crumb-banner]")?.shadowRoot;
              const element = root?.activeElement;
              // Past the last stop, focus leaves the page for the browser's own controls.
              if (!root || !element) return ["", ""];
              const label = element.getAttribute("aria-label") ?? element.textContent ?? "";
              const box = element.getClientRects()[0];
              const hit = box && root.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2);
              return [label, hit && element.contains(hit) ? "" : `${label} is under ${hit?.outerHTML.slice(0, 60)}`];
            });
            if (!label) continue;
            if (label === start) return problems;
            start ||= label;
            if (problem) problems.push(problem);
          }
          throw new Error("Tab never came back to the first stop");
        };
        expect(await covered()).toEqual([]);
        await openSettings(page);
        expect(await covered()).toEqual([]);
      });
    }
  }
});
