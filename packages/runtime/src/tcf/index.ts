/**
 * The TCF module, loaded with the loader on TCF projects only. It replaces the stub's `__tcfapi` with the CMP API
 * (ping, addEventListener, removeEventListener), keeps the TC string in localStorage, adds the TCF layer to the
 * banner, and pushes Google Consent Mode's ad signals from the TCF choices.
 *
 * Choices are keys: `p<id>` consent to a purpose, `l<id>` legitimate interest in a purpose not objected to,
 * `f<id>` a special feature opted in, `v<id>` consent to a vendor, `w<id>` a vendor's legitimate interest not
 * objected to.
 */
import type { ConsentModeSignal, LocaleFile, TcfTexts, TcfText, TcfVendor } from "../contract.ts";
import type { CrumbGlobals, Tcf, TcfFactory } from "../types.ts";
import type { EventStatus, PingReturn, TcData, TcfCall } from "./api.ts";
import { day, decode, encode, type TcModel } from "./tcstring.ts";

const KEY = "crumb-tcf";
/** TCF 2.2 removed legitimate interest as a legal basis for purposes 1 and 3 to 6. */
const NO_LEGITIMATE_INTEREST = [1, 3, 4, 5, 6];
const GOOGLE = 755;
/**
 * Google's mapping of TCF purposes to Consent Mode's ad signals, checked on 2026-11-28 against
 * https://developers.google.com/tag-platform/security/guides/implement-TCF-strings and
 * https://support.google.com/admanager/answer/9805023 (Google needs consent for 1, 3 and 4; 7 is flexible).
 * A signal needs each purpose with consent or, where TCF allows it, legitimate interest not objected to, and
 * consent to Google as a vendor.
 */
const SIGNALS: [ConsentModeSignal, number[]][] = [
  ["ad_storage", [1]],
  ["ad_user_data", [1, 7]],
  ["ad_personalization", [3, 4]],
];

const globals = self as typeof self & CrumbGlobals;

const createTcf: TcfFactory = (host) => {
  const { config, tcf } = host;
  const listeners = new Map<number, TcfCall[2]>();
  let listenerIds = 0;
  let model: TcModel | undefined;
  let tcString = "";
  let status: EventStatus | undefined;
  let display: PingReturn["displayStatus"] = "hidden";
  /** The settings layer's TCF section, last rendered. */
  let panel: HTMLElement | undefined;

  const tcData = (listenerId?: number): TcData => {
    const flags = (ids: number[], all = ids) => Object.fromEntries(all.map((id) => [id, ids.includes(id)]));
    const disclosed = model?.disclosedVendors ?? [];
    return {
      tcString,
      tcfPolicyVersion: model?.policyVersion ?? tcf.policyVersion ?? 5,
      cmpId: tcf.cmpId,
      cmpVersion: tcf.cmpVersion,
      gdprApplies: true,
      eventStatus: status ?? "tcloaded",
      cmpStatus: "loaded",
      listenerId,
      isServiceSpecific: true,
      useNonStandardTexts: false,
      publisherCC: tcf.publisherCountryCode,
      purposeOneTreatment: false,
      purpose: { consents: flags(model?.purposeConsents ?? []), legitimateInterests: flags(model?.purposeLegitimateInterests ?? []) },
      vendor: {
        consents: flags(model?.vendorConsents ?? [], disclosed),
        legitimateInterests: flags(model?.vendorLegitimateInterests ?? [], disclosed),
        disclosedVendors: flags(disclosed),
      },
      specialFeatureOptins: flags(model?.specialFeatureOptins ?? []),
      publisher: { consents: {}, legitimateInterests: {}, customPurpose: { consents: {}, legitimateInterests: {} }, restrictions: {} },
    };
  };

  /** Sets the TC string and calls every listener. Listeners added before the first TC string wait for it. */
  const announce = (next: TcModel, event: EventStatus): string => {
    model = next;
    tcString = encode(next);
    status = event;
    for (const [id, callback] of listeners) callback(tcData(id), true);
    return tcString;
  };

  const api = (...[command, version, callback, parameter]: TcfCall | []): void => {
    if (typeof callback !== "function") return;
    if (version != null && version !== 0 && version !== 2) return callback(null, false);
    if (command === "ping") {
      const ping: PingReturn = {
        gdprApplies: true,
        cmpLoaded: true,
        cmpStatus: "loaded",
        displayStatus: display,
        apiVersion: "2.2",
        cmpVersion: tcf.cmpVersion,
        cmpId: tcf.cmpId,
        gvlVersion: tcf.gvlVersion,
        tcfPolicyVersion: tcf.policyVersion ?? 5,
      };
      return callback(ping, true);
    }
    if (command === "addEventListener") {
      listeners.set(++listenerIds, callback);
      if (status) callback(tcData(listenerIds), true);
      return;
    }
    if (command === "removeEventListener") {
      const removed = listeners.delete(parameter as number);
      return callback(removed, removed);
    }
    callback(null, false);
  };

  /** Every choice the banner offers for the selected vendors. */
  const offered = (texts: TcfTexts): string[] => {
    const keys = new Set<string>();
    for (const vendor of texts.vendors) {
      for (const id of vendor.purposes) keys.add(`p${id}`);
      for (const id of vendor.legIntPurposes) if (!NO_LEGITIMATE_INTEREST.includes(id)) keys.add(`l${id}`);
      for (const id of vendor.specialFeatures) keys.add(`f${id}`);
      if (vendor.purposes.length) keys.add(`v${vendor.id}`);
      if (vendor.legIntPurposes.length) keys.add(`w${vendor.id}`);
    }
    return [...keys];
  };

  /** The TC model for a set of choice keys. The consent screen is 1 for the first layer and 2 for the settings layer. */
  const modelFor = (texts: LocaleFile, keys: string[], screen: number): TcModel => {
    const ids = (prefix: string) => keys.filter((key) => key[0] === prefix).map((key) => Number(key.slice(1)));
    return {
      updated: day(new Date()),
      cmpId: tcf.cmpId,
      cmpVersion: tcf.cmpVersion,
      consentScreen: screen,
      consentLanguage: texts.locale,
      vendorListVersion: tcf.gvlVersion,
      policyVersion: tcf.policyVersion ?? 5,
      specialFeatureOptins: ids("f"),
      purposeConsents: ids("p"),
      purposeLegitimateInterests: ids("l"),
      publisherCC: tcf.publisherCountryCode,
      vendorConsents: ids("v"),
      vendorLegitimateInterests: ids("w"),
      disclosedVendors: gvl(texts).vendors.map((vendor) => vendor.id),
    };
  };

  /** The keys the current TC string holds, for the switches of the settings layer. */
  const current = (): Set<string> => {
    const keys = new Set<string>();
    const add = (prefix: string, ids: number[] = []) => ids.forEach((id) => keys.add(prefix + id));
    add("p", model?.purposeConsents);
    add("l", model?.purposeLegitimateInterests);
    add("f", model?.specialFeatureOptins);
    add("v", model?.vendorConsents);
    add("w", model?.vendorLegitimateInterests);
    return keys;
  };

  /** Pushes Consent Mode's ad signals: granted when a service allowed by its category lists the signal and the TCF choices allow it for Google. */
  const consentMode = (): void => {
    const choices = host.choices();
    const allowed = config.services.filter((service) => service.category === "necessary" || choices[service.category]);
    const google = !!model?.vendorConsents.includes(GOOGLE);
    const purposes = [...(model?.purposeConsents ?? []), ...(model?.purposeLegitimateInterests ?? [])];
    const update = Object.fromEntries(
      SIGNALS.map(([signal, needs]) => [
        signal,
        google && needs.every((id) => purposes.includes(id)) && allowed.some((service) => service.consentMode.includes(signal)) ? "granted" : "denied",
      ]),
    );
    const layer = (globals.dataLayer ??= []);
    function gtag(_command: "consent", _type: "update", _signals: Record<string, string>): void {
      layer.push(arguments);
    }
    gtag("consent", "update", update);
  };

  /**
   * Announces that the banner shows: with the visitor's TC string when they chose before, otherwise with the
   * signals before a choice, legitimate interests established and no consent.
   */
  const shown = (texts: LocaleFile): void => {
    display = "visible";
    if (status === "cmpuishown") return;
    announce(model ?? modelFor(texts, offered(gvl(texts)).filter((key) => key[0] === "l" || key[0] === "w"), 1), "cmpuishown");
  };

  const settle = (next: TcModel, event: EventStatus): string => {
    display = "hidden";
    const value = announce(next, event);
    attempt(() => localStorage.setItem(KEY, value));
    consentMode();
    return value;
  };

  /** Without the visitor's own switches: everything when every category was accepted, otherwise nothing, legitimate interests included. */
  const derived = (texts: LocaleFile, accepted: string[]): string[] => {
    const optional = config.categories.filter((category) => category.key !== "necessary");
    return optional.length && optional.every((category) => accepted.includes(category.key)) ? offered(gvl(texts)) : [];
  };

  const tcfApi: Tcf = {
    async choose(accepted, saved) {
      const texts = await host.texts();
      const keys = saved && panel ? switches(panel) : derived(texts, accepted);
      return settle(modelFor(texts, keys, saved ? 2 : 1), "useractioncomplete");
    },

    first(texts, vendors) {
      shown(texts);
      const { labels, purposes, specialPurposes, features, specialFeatures } = gvl(texts);
      const used = usedBy(gvl(texts).vendors);
      const line = (label: string, names: TcfText[]) =>
        names.length ? [h("p", { class: "text" }, h("strong", {}, `${label}: `), names.map((text) => text.name).join(", "))] : [];
      const link = h("button", { type: "button", class: "link" }, `${labels.vendors} (${gvl(texts).vendors.length})`);
      link.onclick = () => {
        vendors();
        panel?.querySelector("#crumb-tcf-vendors")?.scrollIntoView();
      };
      return h(
        "div",
        { class: "tcf" },
        h("style", {}, __TCF_CSS__),
        h("p", { class: "text" }, labels.intro.replace("{vendors}", String(gvl(texts).vendors.length))),
        ...line(labels.purposes, pick(purposes, used.purposes)),
        ...line(labels.specialPurposes, pick(specialPurposes, used.specialPurposes)),
        ...line(labels.features, pick(features, used.features)),
        ...line(labels.specialFeatures, pick(specialFeatures, used.specialFeatures)),
        link,
      );
    },

    settings(texts) {
      shown(texts);
      const data = gvl(texts);
      const { labels } = data;
      const used = usedBy(data.vendors);
      const keys = current();
      const options = new Set(offered(data));
      const toggle = (key: string, label: string, name: string): HTMLElement[] => {
        if (!options.has(key)) return [];
        const input = h("input", { type: "checkbox", role: "switch", "data-tcf": key, "aria-label": `${name}: ${label}` });
        input.checked = keys.has(key);
        return [h("label", {}, label, input)];
      };
      const about = (text: TcfText, ...more: (Node | string)[]) =>
        h(
          "details",
          {},
          h("summary", {}, text.name),
          h("p", {}, text.description),
          ...(text.illustrations.length ? [h("ul", {}, ...text.illustrations.map((illustration) => h("li", {}, illustration)))] : []),
          ...more,
        );
      const group = (heading: string, items: HTMLElement[], id?: string) =>
        items.length ? [h("h3", id ? { id } : {}, heading), h("ul", { class: "categories" }, ...items)] : [];
      const entries = (texts: Record<string, TcfText>, ids: number[], switches?: (id: number, name: string) => HTMLElement[]) =>
        ids.flatMap((id) => {
          const text = texts[id];
          return text ? [h("li", { class: "category" }, about(text), ...(switches?.(id, text.name) ?? []))] : [];
        });
      /** Names joined by commas, each followed by its retention when `retention` is given. */
      const names = (texts: Record<string, TcfText>, ids: number[], retention?: { [id: string]: number }, standard: number | null = null) =>
        ids
          .map((id) => {
            const name = texts[id]?.name ?? String(id);
            const kept = retention?.[id] ?? standard;
            return retention && kept !== null ? `${name} (${days(labels.retention, kept)})` : name;
          })
          .join(", ");
      const fact = (label: string, value: string) => (value ? [h("p", {}, h("strong", {}, `${label}: `), value)] : []);
      const days = (template: string, value: number) => template.replace("{days}", String(value));

      const vendors = data.vendors.map((vendor) =>
        h(
          "li",
          { class: "category" },
          h(
            "details",
            {},
            h("summary", {}, vendor.name),
            ...fact(labels.consent, names(data.purposes, vendor.purposes, vendor.retention.purposes, vendor.retention.standard)),
            ...fact(labels.legitimateInterest, names(data.purposes, vendor.legIntPurposes, vendor.retention.purposes, vendor.retention.standard)),
            ...fact(labels.specialPurposes, names(data.specialPurposes, vendor.specialPurposes, vendor.retention.specialPurposes, vendor.retention.standard)),
            ...fact(labels.features, names(data.features, vendor.features)),
            ...fact(labels.specialFeatures, names(data.specialFeatures, vendor.specialFeatures)),
            ...fact(labels.dataCategories, names(data.dataCategories, vendor.dataCategories)),
            ...(vendor.cookieMaxAgeSeconds !== null ? [h("p", {}, days(labels.cookies, Math.ceil(vendor.cookieMaxAgeSeconds / 86400)))] : []),
            ...(vendor.usesNonCookieAccess ? [h("p", {}, labels.otherStorage)] : []),
            h(
              "p",
              {},
              h("a", { href: vendor.privacyUrl }, texts.banner.privacyPolicy ?? new URL(vendor.privacyUrl).host),
              ...(vendor.legIntClaimUrl ? [" · ", h("a", { href: vendor.legIntClaimUrl }, labels.legIntClaim)] : []),
            ),
          ),
          ...toggle(`v${vendor.id}`, labels.consent, vendor.name),
          ...toggle(`w${vendor.id}`, labels.legitimateInterest, vendor.name),
        ),
      );

      const section = h(
        "section",
        { class: "tcf" },
        h("style", {}, __TCF_CSS__),
        ...group(
          labels.purposes,
          entries(data.purposes, used.purposes, (id, name) => [...toggle(`p${id}`, labels.consent, name), ...toggle(`l${id}`, labels.legitimateInterest, name)]),
        ),
        ...group(labels.specialFeatures, entries(data.specialFeatures, used.specialFeatures, (id, name) => toggle(`f${id}`, labels.consent, name))),
        ...group(labels.specialPurposes, entries(data.specialPurposes, used.specialPurposes)),
        ...group(labels.features, entries(data.features, used.features)),
        ...group(labels.vendors, vendors, "crumb-tcf-vendors"),
      );
      panel = section;
      return section;
    },
  };

  const queued = (globals.__tcfapi?.() ?? []) as TcfCall[];
  globals.__tcfapi = api;
  queued.forEach((call) => api(...call));

  // A visitor who chose before: their stored TC string, or one made from their categories if storage lost it.
  if (!host.asking()) {
    const stored = attempt(() => localStorage.getItem(KEY));
    const restored = stored ? attempt(() => decode(stored)) : undefined;
    if (restored) {
      announce(restored, "tcloaded");
      consentMode();
    } else {
      const choices = host.choices();
      const accepted = Object.keys(choices).filter((key) => choices[key]);
      host.texts().then((texts) => settle(modelFor(texts, derived(texts, accepted), 1), "tcloaded"), console.error);
    }
  }

  return tcfApi;
};

globals.__crumbTcf = createTcf;

function gvl(texts: LocaleFile): TcfTexts {
  if (!texts.tcf) throw new Error(`locale file ${texts.locale} has no tcf section`);
  return texts.tcf;
}

/** The switches' keys that are on. */
function switches(container: HTMLElement): string[] {
  return Array.from(container.querySelectorAll<HTMLInputElement>("input[data-tcf]:checked"), (input) => input.dataset.tcf ?? "");
}

/** The purposes, special purposes, features and special features the selected vendors declare, in ID order. */
function usedBy(vendors: TcfVendor[]) {
  const ids = (pick: (vendor: TcfVendor) => number[]) => [...new Set(vendors.flatMap(pick))].sort((a, b) => a - b);
  return {
    purposes: ids((vendor) => [...vendor.purposes, ...vendor.legIntPurposes]),
    specialPurposes: ids((vendor) => vendor.specialPurposes),
    features: ids((vendor) => vendor.features),
    specialFeatures: ids((vendor) => vendor.specialFeatures),
  };
}

function pick(texts: Record<string, TcfText>, ids: number[]): TcfText[] {
  return ids.flatMap((id) => texts[id] ?? []);
}

function h<Tag extends keyof HTMLElementTagNameMap>(
  tag: Tag,
  attributes: Record<string, string> = {},
  ...children: (Node | string)[]
): HTMLElementTagNameMap[Tag] {
  const element = document.createElement(tag);
  for (const [name, value] of Object.entries(attributes)) element.setAttribute(name, value);
  element.append(...children);
  return element;
}

function attempt<T>(use: () => T): T | undefined {
  try {
    return use();
  } catch {
    return undefined;
  }
}
