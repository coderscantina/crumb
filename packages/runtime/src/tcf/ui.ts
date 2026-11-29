/**
 * The TCF layers, loaded with the banner on TCF projects: what Appendix B of the TCF Policy asks the first layer and
 * the settings layer to disclose, with the switches for purposes, special features, vendors and Google's ad tech
 * providers. Every text is the locale file's: the GVL's standard names and descriptions and crumb's labels around
 * them. A label a locale file lacks leaves its line out.
 */
import type { LocaleFile, TcfText, TcfVendor } from "../contract.ts";
import { keepDays } from "../state.ts";
import type { CrumbGlobals, TcfUiFactory } from "../types.ts";
import { h } from "../ui/theme.ts";

/** TCF 2.2 removed legitimate interest as a legal basis for purposes 1 and 3 to 6. */
const NO_LEGITIMATE_INTEREST = [1, 3, 4, 5, 6];
const GOOGLE = 755;

const createTcfUi: TcfUiFactory = (core) => {
  const { config, tcf } = core;
  const required: number[] = tcf.requireConsentPurposes ?? [];
  /** The settings layer's TCF section, last rendered. */
  let panel: HTMLElement | undefined;
  let offered: string[] = [];

  /** The locale file's TCF texts, the vendors with the publisher's restrictions applied, and every choice they offer. */
  const read = (texts: LocaleFile) => {
    if (!texts.tcf) throw new Error(`locale file ${texts.locale} has no tcf section`);
    const { vendors: declared, atps = [], ...data } = texts.tcf;
    // A vendor that declares a purpose flexible asks for consent where the publisher requires it.
    const vendors = declared.map((vendor) => {
      const moved = vendor.legIntPurposes.filter((id) => required.includes(id) && vendor.flexiblePurposes.includes(id));
      return {
        ...vendor,
        purposes: [...vendor.purposes, ...moved].sort((a, b) => a - b),
        legIntPurposes: vendor.legIntPurposes.filter((id) => !moved.includes(id)),
      };
    });
    const keys = new Set<string>();
    for (const vendor of vendors) {
      for (const id of vendor.purposes) keys.add(`p${id}`);
      for (const id of vendor.legIntPurposes) if (!NO_LEGITIMATE_INTEREST.includes(id)) keys.add(`l${id}`);
      for (const id of vendor.specialFeatures) keys.add(`f${id}`);
      if (vendor.purposes.length) keys.add(`v${vendor.id}`);
      if (vendor.legIntPurposes.length) keys.add(`w${vendor.id}`);
    }
    for (const { id } of atps) keys.add(`a${id}`);
    offered = [...keys];
    // A layer is about to show: legitimate interests are established by disclosing them.
    core.shown(texts, offered.filter((key) => key[0] === "l" || key[0] === "w"));
    const ids = (pick: (vendor: TcfVendor) => number[]) => [...new Set(vendors.flatMap(pick))].sort((a, b) => a - b);
    return {
      ...data,
      vendors,
      atps,
      used: {
        purposes: ids((vendor) => [...vendor.purposes, ...vendor.legIntPurposes]),
        specialPurposes: ids((vendor) => vendor.specialPurposes),
        features: ids((vendor) => vendor.features),
        specialFeatures: ids((vendor) => vendor.specialFeatures),
        dataCategories: ids((vendor) => vendor.dataCategories),
      },
    };
  };

  const text = (...content: (Node | string)[]) => h("p", { class: "text" }, ...content);
  const note = (label: string | undefined, ...more: (Node | string)[]) => (label ? [text(label, ...more)] : []);
  const link = (href: string, label: string) => h("a", { href }, label);
  const domain = config.cookieDomain;
  /** The link to the page about the group of sites that share consent. */
  const groupLink = ({ links, tcf: data }: LocaleFile) => (links?.group ? [" ", link(links.group, data?.labels.groupInfo ?? new URL(links.group).host)] : []);
  /** The group-scope notice of a project that shares consent across a domain, with its link to the page about the group. */
  const scope = (texts: LocaleFile) => (domain ? note(texts.tcf?.labels.groupScope?.replace("{domain}", domain), ...groupLink(texts)) : []);

  /**
   * Appendix B C(g) asks 5:1 for the labels of the two main choices. A theme whose pair has less gets them in black
   * and white instead, whichever stands out from the banner's background (see tcf.css).
   */
  const contrast = (layer: Element | null | undefined): void => {
    const button = layer?.querySelector(".actions > .button");
    if (!layer || !button) return;
    const luminance = (color: string): number => {
      const [r = 0, g = 0, b = 0, alpha = 1] = (color.match(/[\d.]+/g) ?? []).map((part) => Number(part) / (color.startsWith("color") ? 1 : 255));
      // A see-through colour has no contrast of its own to measure.
      if (alpha * (color.startsWith("color") ? 1 : 255) < 1) return NaN;
      const [x = 0, y = 0, z = 0] = [r, g, b].map((channel) => (channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4));
      return 0.2126 * x + 0.7152 * y + 0.0722 * z;
    };
    const { color, backgroundColor } = getComputedStyle(button);
    const [lighter = 0, darker = 0] = [luminance(color), luminance(backgroundColor)].sort((a, b) => b - a);
    if ((lighter + 0.05) / (darker + 0.05) >= 5) return;
    layer.setAttribute("data-contrast", luminance(getComputedStyle(layer).backgroundColor) < 0.18 ? "light" : "dark");
  };

  return {
    css: __TCF_CSS__,

    chosen: (saved) =>
      saved && panel ? Array.from(panel.querySelectorAll<HTMLInputElement>("input[data-tcf]:checked"), (input) => input.dataset.tcf ?? "") : offered,

    first(texts, settings) {
      const { labels, vendors, atps, used, purposes, specialPurposes, features, specialFeatures } = read(texts);
      /** One name per line under the label. The hidden commas keep the text a sentence: "Purposes: A, B". */
      const names = (label: string, items: Record<string, TcfText>, ids: number[]) =>
        ids.length
          ? [h("p", { class: "text list" }, h("strong", {}, `${label}: `), ...ids.flatMap((id, index) => [...(index ? [h("i", {}, ", ")] : []), h("span", {}, items[id]?.name ?? String(id))]))]
          : [];
      /** Opens the settings layer at `target`. Only the vendor list's link has the class `link`. */
      const jump = (label: string | undefined, target: string, className = "more") => {
        if (!label) return [];
        const button = h("button", { type: "button", class: className }, label);
        button.onclick = () => {
          settings();
          // Once the settings layer is in the page.
          queueMicrotask(() => {
            const found = panel?.querySelector<HTMLElement>(target);
            found?.scrollIntoView();
            found?.focus();
          });
        };
        return [button];
      };
      const google = vendors.find((vendor) => vendor.id === GOOGLE);
      // Shared consent has its own scope sentence in place of "this website only", followed by the group's page.
      const group = domain && labels.groupIntro;
      const section = h(
        "div",
        { class: "tcf" },
        text((group || labels.intro).replace("{vendors}", String(vendors.length)).replace("{domain}", domain ?? ""), ...(group ? groupLink(texts) : [])),
        ...(group ? [] : scope(texts)),
        // The partner list and the other controls the notice names, right under it.
        h(
          "div",
          { class: "links" },
          ...jump(`${labels.vendors} (${vendors.length})`, "#crumb-tcf-vendors", "link"),
          ...(offered.some((key) => key[0] === "l") ? jump(labels.legitimateInterestLink, "[data-tcf^=l]") : []),
          ...(atps.length ? jump(labels.additionalConsent && `${labels.additionalConsent} (${atps.length})`, "#crumb-tcf-atps") : []),
        ),
        ...names(labels.purposes, purposes, used.purposes),
        ...names(labels.specialPurposes, specialPurposes, used.specialPurposes),
        ...names(labels.features, features, used.features),
        ...names(labels.specialFeatures, specialFeatures, used.specialFeatures),
        ...(google ? note(labels.google, " ", link(google.privacyUrl, new URL(google.privacyUrl).host)) : []),
        ...(atps.length ? note(labels.additionalConsentIntro?.replace("{providers}", String(atps.length))) : []),
        ...note(labels.resurface),
      );
      queueMicrotask(() => contrast(section.closest(".layer")));
      return section;
    },

    settings(texts) {
      const data = read(texts);
      const { labels, vendors, atps, used } = data;
      const on = core.keys();
      const toggle = (key: string, label: string, name: string): HTMLElement[] => {
        if (!offered.includes(key)) return [];
        const input = h("input", { type: "checkbox", role: "switch", "data-tcf": key, "aria-label": `${name}: ${label}` });
        input.checked = on.has(key);
        return [h("label", {}, label, input)];
      };
      const more = (summary: string, ...content: (Node | string)[]) => h("details", {}, h("summary", {}, summary), ...content);
      /** A purpose, feature or data category with IAB's standard description and illustrations. */
      const about = (item: TcfText) =>
        more(item.name, h("p", {}, item.description), ...(item.illustrations.length ? [h("ul", {}, ...item.illustrations.map((illustration) => h("li", {}, illustration)))] : []));
      const group = (heading: string, items: HTMLElement[], id?: string, after?: string) =>
        items.length ? [h("h3", id ? { id, tabindex: "-1" } : {}, heading), h("ul", { class: "categories" }, ...items), ...note(after)] : [];
      const entries = (items: Record<string, TcfText>, ids: number[], extra?: (id: number, name: string) => HTMLElement[]) =>
        ids.flatMap((id) => {
          const item = items[id];
          return item ? [h("li", { class: "category" }, about(item), ...(extra?.(id, item.name) ?? []))] : [];
        });
      /** How many vendors use a purpose on one legal basis, opening their names. */
      const users = (label: string | undefined, list: TcfVendor[]) =>
        label && list.length ? [more(label.replace("{count}", String(list.length)), h("p", {}, list.map((vendor) => vendor.name).join(", ")))] : [];
      const days = (template: string, value: number) => template.replace("{days}", String(value));
      /** Names joined by commas, each followed by its retention when `retention` is given. */
      const names = (items: Record<string, TcfText>, ids: number[], retention?: { [id: string]: number }, standard: number | null = null) =>
        ids
          .map((id) => {
            const name = items[id]?.name ?? String(id);
            const kept = retention?.[id] ?? standard;
            return retention && kept !== null ? `${name} (${days(labels.retention, kept)})` : name;
          })
          .join(", ");
      const fact = (label: string, value: string) => (value ? [h("p", {}, h("strong", {}, `${label}: `), value)] : []);
      const links = (...items: (HTMLElement | false | "" | null | undefined)[]) =>
        h("p", {}, ...items.flatMap((item, index) => (item ? [index ? " · " : "", item] : [])));
      const privacy = (href: string) => link(href, texts.banner.privacyPolicy ?? new URL(href).host);

      const rows = vendors.map((vendor) =>
        h(
          "li",
          { class: "category" },
          more(
            vendor.name,
            ...fact(labels.consent, names(data.purposes, vendor.purposes, vendor.retention.purposes, vendor.retention.standard)),
            ...fact(labels.legitimateInterest, names(data.purposes, vendor.legIntPurposes, vendor.retention.purposes, vendor.retention.standard)),
            ...fact(labels.specialPurposes, names(data.specialPurposes, vendor.specialPurposes, vendor.retention.specialPurposes, vendor.retention.standard)),
            ...fact(labels.features, names(data.features, vendor.features)),
            ...fact(labels.specialFeatures, names(data.specialFeatures, vendor.specialFeatures)),
            ...fact(labels.dataCategories, names(data.dataCategories, vendor.dataCategories)),
            ...(vendor.cookieMaxAgeSeconds !== null
              ? [h("p", {}, days(labels.cookies, Math.ceil(vendor.cookieMaxAgeSeconds / 86400)) + (vendor.cookieRefresh && labels.cookieRefresh ? `, ${labels.cookieRefresh}` : ""))]
              : []),
            ...(vendor.usesNonCookieAccess ? [h("p", {}, labels.otherStorage)] : []),
            links(
              privacy(vendor.privacyUrl),
              vendor.legIntClaimUrl && link(vendor.legIntClaimUrl, labels.legIntClaim),
              vendor.deviceStorageDisclosureUrl && labels.storageDisclosure && link(vendor.deviceStorageDisclosureUrl, labels.storageDisclosure),
            ),
          ),
          ...toggle(`v${vendor.id}`, labels.consent, vendor.name),
          ...toggle(`w${vendor.id}`, labels.legitimateInterest, vendor.name),
        ),
      );
      /**
       * Hides the partners whose name lacks the search term; a hidden row keeps its switches, so its choice stays. It
       * comes before the heading, which keeps the heading next to its list, and tcf.css floats it to the heading's right.
       */
      const search = labels.vendorSearch ? h("input", { type: "search", class: "search", "aria-label": labels.vendorSearch, placeholder: labels.vendorSearch }) : undefined;
      if (search) {
        search.oninput = () => {
          const term = search.value.trim().toLocaleLowerCase();
          rows.forEach((row, index) => (row.hidden = !vendors[index]?.name.toLocaleLowerCase().includes(term)));
        };
      }

      const section = h(
        "section",
        { class: "tcf" },
        ...note(labels.specialPurposesNotice),
        ...scope(texts),
        ...group(
          labels.purposes,
          entries(data.purposes, used.purposes, (id, name) => [
            ...users(labels.consentVendors, vendors.filter((vendor) => vendor.purposes.includes(id))),
            ...users(labels.legitimateInterestVendors, vendors.filter((vendor) => vendor.legIntPurposes.includes(id))),
            ...toggle(`p${id}`, labels.consent, name),
            ...toggle(`l${id}`, labels.legitimateInterest, name),
          ]),
        ),
        ...group(labels.specialFeatures, entries(data.specialFeatures, used.specialFeatures, (id, name) => toggle(`f${id}`, labels.consent, name))),
        ...group(labels.specialPurposes, entries(data.specialPurposes, used.specialPurposes)),
        ...group(labels.features, entries(data.features, used.features), undefined, data.standardTexts?.features),
        ...group(labels.dataCategories, entries(data.dataCategories, used.dataCategories)),
        ...(search ? [search] : []),
        ...group(labels.vendors, rows, "crumb-tcf-vendors"),
        // Google's ad tech providers are outside the TCF, so they get a section of their own after its vendors.
        ...(atps.length
          ? [
              h("h3", { id: "crumb-tcf-atps", tabindex: "-1" }, labels.additionalConsent ?? ""),
              ...note(labels.additionalConsentIntro?.replace("{providers}", String(atps.length))),
              h(
                "ul",
                { class: "categories" },
                ...atps.map((atp) => h("li", { class: "category" }, h("p", {}, h("strong", {}, atp.name), " · ", privacy(atp.privacyUrl)), ...toggle(`a${atp.id}`, labels.consent, atp.name))),
              ),
            ]
          : []),
        ...note(labels.storage && days(labels.storage, keepDays(config.policy))),
      );
      panel = section;
      // Once the section is in its dialog: a layer that closes while no other is open leaves no TCF layer on screen.
      // Capturing, so it runs before the banner takes the dialog out of the page.
      queueMicrotask(() => {
        contrast(section.closest(".layer"));
        section.closest("dialog")?.addEventListener("close", ({ currentTarget }) => (currentTarget as Element).parentNode?.querySelector("dialog[open]") || core.hidden(), true);
      });
      return section;
    },
  };
};

(self as CrumbGlobals).__crumbTcfUi = createTcfUi;
