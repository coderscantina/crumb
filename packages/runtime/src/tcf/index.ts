/**
 * The TCF core. A TCF project's file runs it before the loader, so `__tcfapi` is the CMP API itself before any tag
 * runs and no call waits behind a stub. It answers the CMP API (ping, addEventListener, removeEventListener and the
 * deprecated getTCData), proxies calls from frames, keeps the TC string and the Additional Consent string, and pushes
 * Google Consent Mode's ad signals from the TCF choices. The layers (./ui.ts) load with the banner.
 *
 * Choices are keys: `p<id>` consent to a purpose, `l<id>` legitimate interest in a purpose not objected to,
 * `f<id>` a special feature opted in, `v<id>` consent to a vendor, `w<id>` a vendor's legitimate interest not
 * objected to, `a<id>` consent to one of Google's ad tech providers.
 */
import type { ConsentModeSignal, LocaleFile } from "../contract.ts";
import { keepDays, stateName } from "../state.ts";
import type { CrumbGlobals, Tcf, TcfCore, TcfFactory, TcfStrings, TcfUi } from "../types.ts";
import { consentedAc, encodeAc } from "./ac.ts";
import type { EventStatus, PingReturn, TcData, TcfCall } from "./api.ts";
import { day, decode, encode, type TcModel } from "./tcstring.ts";

const GOOGLE = 755;
/** The TCF asks CMPs to remind visitors of their choices at least every 13 months. */
const MAX_DAYS = 396;
/**
 * Google's mapping of TCF purposes to Consent Mode's ad signals, checked on 2026-11-28 against
 * https://developers.google.com/tag-platform/security/guides/implement-TCF-strings and
 * https://support.google.com/admanager/answer/9805023 (Google needs consent for 1, 3 and 4; 7 is flexible).
 * A signal needs each purpose with consent or, where TCF and the publisher allow it, legitimate interest not objected
 * to, on the purpose and for Google as a vendor. Every signal has a consent-only purpose (1, 3 or 4), so none is granted
 * without consent to Google. analytics_storage has no TCF purpose and stays with the categories.
 */
const SIGNALS: [ConsentModeSignal, number[]][] = [
  ["ad_storage", [1]],
  ["ad_user_data", [1, 7]],
  ["ad_personalization", [3, 4]],
];

const globals = self as typeof self & CrumbGlobals;

const createTcf: TcfFactory = (host) => {
  const { config, tcf } = host;
  const policyVersion = tcf.policyVersion ?? 5;
  const atps: number[] = tcf.atps ?? [];
  const domain = config.cookieDomain;
  /**
   * Where the strings are kept: `<TC string>`, or `<TC string>~<AC string>` on projects with ad tech providers. Beside
   * the choice's own name, so a test environment's strings never meet production's on one origin (0026).
   */
  const KEY = `${stateName(config)}-tcf`;
  const days = Math.min(keepDays(config.policy), MAX_DAYS);
  const listeners = new Map<number, TcfCall[2]>();
  let listenerIds = 0;
  let display: PingReturn["displayStatus"] = "hidden";
  /** Until the loader says the visitor chose before, the banner is about to ask. */
  let status: EventStatus = "cmpuishown";
  /** The status of the visitor's standing choice, which a layer closed without a new one goes back to. */
  let settled: EventStatus | undefined;
  let ui: TcfUi | undefined;

  // Appendix B of the TCF Policy: the layers cover the page (C(a)) and every page can open them again (C(f)).
  config.theme = { ...config.theme, layout: "modal", position: "center", settingsButton: config.theme.settingsButton ?? "bottom-left" };

  const attempt = <T>(use: () => T): T | undefined => {
    try {
      return use();
    } catch {
      return undefined;
    }
  };
  const cookie = (value: string, scope: string): unknown =>
    (document.cookie = `${KEY}=${value}; path=/; max-age=${days * 86400}; samesite=lax${scope}${location.protocol === "https:" ? "; secure" : ""}`);
  /**
   * With shared consent the strings live in a cookie for the whole domain, like the choice itself, so every
   * subdomain reads and writes the same ones. Otherwise, and where the browser refuses that cookie, in localStorage.
   */
  const load = (): string =>
    (domain && document.cookie.split("; ").find((entry) => entry.startsWith(`${KEY}=`))?.slice(KEY.length + 1)) ||
    attempt(() => localStorage.getItem(KEY)) ||
    "";
  const save = (value: string): void => {
    if (domain) cookie(value, `; domain=${domain}`);
    if (!domain || !document.cookie.includes(value)) attempt(() => localStorage.setItem(KEY, value));
  };

  // A stored TC string counts only if this CMP wrote it under the current policy version, from the published or the
  // previous vendor list (IAB numbers them in sequence, controls catalogue tech 7), for vendors the project still has,
  // within the last 13 months. Anything else is dropped and the banner asks again.
  const [stored = "", ...ac] = load().split("~");
  let model = attempt(() => decode(stored));
  if (
    model &&
    (model.cmpId !== tcf.cmpId ||
      model.policyVersion !== policyVersion ||
      model.vendorListVersion < tcf.gvlVersion - 1 ||
      day(new Date()) - model.updated >= days * 864000 ||
      [...model.vendorConsents, ...model.vendorLegitimateInterests, ...model.disclosedVendors].some((id) => !tcf.vendors.includes(id)))
  ) {
    model = undefined;
  }
  const valid = !!model;
  let tcString = model ? stored : "";
  let granted = model ? consentedAc(ac.join("~")).filter((id) => atps.includes(id)) : [];

  const strings = (): TcfStrings => ({ tcString, ...(atps.length && tcString ? { acString: encodeAc(atps, granted) } : {}) });

  /** `only` limits the vendor signals to these IDs, as getTCData's parameter asks. */
  const tcData = (listenerId?: number, only?: unknown): TcData => {
    const flags = (ids: number[] = [], all = ids) => Object.fromEntries(all.map((id) => [id, ids.includes(id)]));
    const disclosed = model?.disclosedVendors ?? [];
    const vendors = Array.isArray(only) ? disclosed.filter((id) => only.includes(id)) : disclosed;
    const restrictions: TcData["publisher"]["restrictions"] = {};
    for (const { purpose, type, vendors } of model?.restrictions ?? []) restrictions[purpose] = Object.fromEntries(vendors.map((id) => [id, type]));
    const { acString } = strings();
    return {
      tcString,
      tcfPolicyVersion: policyVersion,
      cmpId: tcf.cmpId,
      cmpVersion: tcf.cmpVersion,
      gdprApplies: true,
      eventStatus: status,
      cmpStatus: "loaded",
      listenerId,
      isServiceSpecific: true,
      useNonStandardTexts: false,
      publisherCC: tcf.publisherCountryCode,
      purposeOneTreatment: false,
      purpose: { consents: flags(model?.purposeConsents), legitimateInterests: flags(model?.purposeLegitimateInterests) },
      vendor: {
        consents: flags(model?.vendorConsents, vendors),
        legitimateInterests: flags(model?.vendorLegitimateInterests, vendors),
        disclosedVendors: flags(disclosed),
      },
      specialFeatureOptins: flags(model?.specialFeatureOptins),
      publisher: { consents: {}, legitimateInterests: {}, customPurpose: { consents: {}, legitimateInterests: {} }, restrictions },
      ...(acString && { addtlConsent: acString }),
    };
  };

  const announce = (event: EventStatus): void => {
    status = event;
    for (const [id, callback] of listeners) callback(tcData(id), true);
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
        tcfPolicyVersion: policyVersion,
      };
      return callback(ping, true);
    }
    // The spec wants the callback in the same tick, with the listener's ID, even before there is a TC string.
    if (command === "addEventListener") {
      listeners.set(++listenerIds, callback);
      return callback(tcData(listenerIds), true);
    }
    if (command === "removeEventListener") {
      const removed = listeners.delete(parameter as number);
      return callback(removed, removed);
    }
    // Deprecated in TCF 2.2, still called by older vendor tags.
    if (command === "getTCData") return callback(tcData(undefined, parameter), true);
    callback(null, false);
  };

  /**
   * Pushes Consent Mode's ad signals: granted when the TCF choices allow the signal for Google and a service lists it
   * that the visitor's categories allow or that leaves its signals to TCF.
   */
  const consentMode = (): void => {
    // Google's legal basis for a purpose holds on both levels: consent to the purpose and to Google, or legitimate
    // interest in the purpose and Google's, not objected to and without a publisher restriction for Google.
    const allows = (purpose: number): boolean =>
      !!model &&
      ((model.purposeConsents.includes(purpose) && model.vendorConsents.includes(GOOGLE)) ||
        (model.purposeLegitimateInterests.includes(purpose) &&
          model.vendorLegitimateInterests.includes(GOOGLE) &&
          !model.restrictions.some((restriction) => restriction.purpose === purpose && restriction.vendors.includes(GOOGLE))));
    const update = Object.fromEntries(
      SIGNALS.map(([signal, needs]) => [
        signal,
        needs.every(allows) && config.services.some((service) => service.consentMode.includes(signal) && (service.load === "tcf" || host.consents(service)))
          ? "granted"
          : "denied",
      ]),
    );
    const layer = (globals.dataLayer ??= []);
    function gtag(_command: "consent", _type: "update", _signals: Record<string, string>): void {
      layer.push(arguments);
    }
    gtag("consent", "update", update);
  };

  /**
   * The TC model for a set of choice keys. The consent screen is 1 for the first layer and 2 for the settings layer.
   * Every purpose the publisher requires consent for is restricted for the vendors that declare it flexible.
   */
  const modelFor = ({ locale, tcf: texts }: LocaleFile, keys: string[], screen: number): TcModel => {
    const ids = (prefix: string) => keys.filter((key) => key[0] === prefix).map((key) => Number(key.slice(1)));
    const vendors = texts?.vendors ?? [];
    return {
      updated: day(new Date()),
      cmpId: tcf.cmpId,
      cmpVersion: tcf.cmpVersion,
      consentScreen: screen,
      consentLanguage: locale,
      vendorListVersion: tcf.gvlVersion,
      policyVersion,
      specialFeatureOptins: ids("f"),
      purposeConsents: ids("p"),
      purposeLegitimateInterests: ids("l"),
      publisherCC: tcf.publisherCountryCode,
      vendorConsents: ids("v"),
      vendorLegitimateInterests: ids("w"),
      restrictions: (tcf.requireConsentPurposes ?? []).flatMap((purpose) => {
        const flexible = vendors.filter((vendor) => vendor.flexiblePurposes.includes(purpose)).map((vendor) => vendor.id);
        return flexible.length ? [{ purpose, type: 1, vendors: flexible }] : [];
      }),
      disclosedVendors: vendors.map((vendor) => vendor.id),
    };
  };

  const core: TcfCore = {
    config,
    tcf,
    keys() {
      const keys = new Set<string>();
      const add = (prefix: string, ids: number[] = []) => ids.forEach((id) => keys.add(prefix + id));
      add("p", model?.purposeConsents);
      add("l", model?.purposeLegitimateInterests);
      add("f", model?.specialFeatureOptins);
      add("v", model?.vendorConsents);
      add("w", model?.vendorLegitimateInterests);
      add("a", granted);
      return keys;
    },
    shown(texts, legitimateInterests) {
      const surfaced = display !== "visible";
      display = "visible";
      if (model && !surfaced) return;
      // Legitimate interests are established by showing them, consent by nothing but a choice.
      if (!model) tcString = encode((model = modelFor(texts, legitimateInterests, 1)));
      announce("cmpuishown");
    },
    hidden() {
      if (display !== "visible") return;
      display = "hidden";
      if (settled) announce(settled);
    },
  };

  const layers = (): TcfUi => {
    ui ??= globals.__crumbTcfUi?.(core);
    if (!ui) throw new Error("the TCF layers did not load");
    return ui;
  };

  // Calls from frames (CMP API v2, "Using postmessage"), which find this window by its `__tcfapiLocator` frame.
  addEventListener("message", (event) => {
    let data: unknown = event.data;
    const text = typeof data === "string";
    try {
      if (text) data = JSON.parse(data as string);
    } catch {
      return;
    }
    const call = (data as { __tcfapiCall?: { command: string; version: number; callId: unknown; parameter?: unknown } } | null)?.__tcfapiCall;
    if (!call) return;
    api(
      call.command,
      call.version,
      (returnValue, success) => {
        const message = { __tcfapiReturn: { returnValue, success, callId: call.callId } };
        (event.source as Window | null)?.postMessage(text ? JSON.stringify(message) : message, "*");
      },
      call.parameter,
    );
  });
  const locate = (): void => {
    if ((frames as unknown as Record<string, unknown>).__tcfapiLocator) return;
    if (!document.body) return void setTimeout(locate, 5);
    const frame = document.createElement("iframe");
    frame.name = "__tcfapiLocator";
    frame.hidden = true;
    document.body.append(frame);
  };
  locate();

  // Once the loader has started, in the same task and before any tag runs: a visitor who chose before gets their
  // strings, anyone else starts without any. A site may carry IAB's stub above the crumb tag; its queued calls are
  // answered then.
  const queued = attempt(() => globals.__tcfapi?.());
  queueMicrotask(() => {
    if (host.asking()) {
      model = undefined;
      tcString = "";
      granted = [];
    } else {
      status = settled = "tcloaded";
      consentMode();
    }
    if (Array.isArray(queued)) for (const call of queued as TcfCall[]) api(...call);
  });
  globals.__tcfapi = api;

  return {
    valid,
    choose(accepted, saved) {
      const optional = config.categories.filter((category) => category.key !== "necessary");
      const all = optional.length > 0 && optional.every((category) => accepted.includes(category.key));
      // Consent comes only from a click in a TCF layer that is on screen (TCF Policy, chapter II, 5(3)): Accept all
      // there, or the settings layer's switches. Everything else, the crumb API included, withholds every consent
      // and objects to every legitimate interest.
      const keys = display === "visible" && ui && (saved || all) ? ui.chosen(saved) : [];
      return host.texts().then((texts) => {
        tcString = encode((model = modelFor(texts, keys, saved ? 2 : 1)));
        granted = atps.filter((id) => keys.includes(`a${id}`));
        display = "hidden";
        const chosen = strings();
        save(chosen.acString ? `${tcString}~${chosen.acString}` : tcString);
        announce((settled = "useractioncomplete"));
        consentMode();
        return chosen;
      });
    },
    css: () => layers().css,
    first: (texts, settings) => layers().first(texts, settings),
    settings: (texts) => layers().settings(texts),
  } satisfies Tcf;
};

globals.__crumbTcf = createTcf;
