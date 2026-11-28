/**
 * The loader: the part of the published project file that runs on every page view.
 * It reads the inlined config and the stored choice, sets Consent Mode v2 defaults before any Google tag,
 * blocks what may not run yet, adds managed scripts once they may run, and loads the UI chunk only when there is
 * something to show and the cookie information chunk only on pages that embed it.
 */
import type { Choices, Config, Locale, LocaleFile, Service } from "./contract.ts";
import { createBlocker } from "./blocking.ts";
import { consentMode } from "./consent-mode.ts";
import { erase } from "./erase.ts";
import { modeFor, readRegion } from "./policy.ts";
import { asks, read, uuid, write } from "./state.ts";
import type { ConsentState, CrumbApi, CrumbGlobals, Ui } from "./types.ts";

const globals = self as typeof self & CrumbGlobals;
if (globals.crumbConfig?.schema === 1 && !globals.crumb) start(globals.crumbConfig);

function start(config: Config): void {
  const base = (document.currentScript as HTMLScriptElement | null)?.src || location.href;
  const optional = config.categories.filter((category) => category.key !== "necessary");
  const gpc = (navigator as Navigator & { globalPrivacyControl?: boolean }).globalPrivacyControl === true;
  const now = (): number => Math.floor(Date.now() / 1000);
  // Shared consent (0021) only where the page is on the shared domain: elsewhere the browser would drop the cookie.
  const domain = config.cookieDomain && `.${location.hostname}`.endsWith(`.${config.cookieDomain}`) ? config.cookieDomain : undefined;

  let region = readRegion(globals.crumbRegion);
  let mode = modeFor(config.policy, region);
  let stored = read(domain);
  let asking = asks(stored, config, now());
  let accepted = (!asking && stored?.accepted) || [];

  const allows = (service: Service): boolean => service.category === "necessary" || accepted.includes(service.category);
  const choices = (): Choices => Object.fromEntries(optional.map(({ key }) => [key, accepted.includes(key)]));
  const state = (): ConsentState => ({ consentId: stored?.id ?? null, choices: choices(), mode, region, gpc });
  const changed = (): void => {
    consentMode("update", config, allows);
    blocker.release();
    dispatchEvent(new CustomEvent("crumb:change", { detail: state() }));
  };

  consentMode("default", config, allows);
  const blocker = createBlocker(config, allows, (frame) => withUi((ui) => ui.placeholder(frame)));

  let loadedTexts: Promise<LocaleFile> | undefined;
  const texts = (): Promise<LocaleFile> =>
    (loadedTexts ??= fetch(`${config.locales.base}${locale(config)}.json`).then((response) => response.json() as Promise<LocaleFile>));
  const script = (file: string): Promise<unknown> =>
    new Promise((loaded, failed) => {
      const element = document.createElement("script");
      element.src = new URL(file, base).href;
      element.onload = loaded;
      element.onerror = failed;
      document.head.append(element);
    });
  // TCF projects: the project file runs the __tcfapi stub before the loader, and the TCF module loads right away.
  const tcfConfig = config.tcf;
  const tcf = tcfConfig
    ? script(__TCF_FILE__).then(() => globals.__crumbTcf?.({ config, tcf: tcfConfig, texts, asking: () => asking, choices }))
    : undefined;

  const parsed = new Promise((ready) =>
    document.readyState === "loading" ? document.addEventListener("DOMContentLoaded", ready) : ready(null),
  );
  // The cookie information for a privacy policy page: its chunk and the texts load only when the page has the element.
  const embeds = (): Element | null => document.querySelector("[data-crumb-cookies]");
  parsed.then(() => {
    if (embeds()) {
      Promise.all([texts(), script(__COOKIES_FILE__)]).then(
        ([texts]) => globals.__crumbCookies?.({ config, texts, asking: () => asking, chosen: () => stored }),
        console.error,
      );
    } else button();
  });

  /** The settings button, once the visitor chose, on pages without the cookie information. Only projects that want it load the UI chunk for it. */
  function button(): void {
    if (config.theme.settingsButton && !asking) withUi((ui) => ui.button());
  }

  let ui: Ui | undefined;
  let waiting: ((ui: Ui) => void)[] | undefined;
  function withUi(use: (ui: Ui) => void): void {
    if (ui) return use(ui);
    if (waiting) return void waiting.push(use);
    waiting = [use];
    Promise.all([texts(), script(__UI_FILE__), parsed, tcf]).then(([texts, , , tcf]) => {
      ui = globals.__crumbUi?.({ config, texts, mode: () => mode, choices, accept, load: blocker.load, tcf });
      if (ui) for (const use of waiting ?? []) use(ui);
    }, console.error);
  }

  function accept(categories: string[], saved = false): void {
    const before = config.services.filter(allows);
    accepted = optional.filter(({ key }) => categories.includes(key)).map(({ key }) => key);
    stored = { id: stored?.id ?? uuid(), scope: config.scopeVersion, version: config.version, at: now(), accepted };
    asking = false;
    write(stored, domain);
    ui?.close();
    const beacon = { project: config.project, version: config.version, consentId: stored.id, choices: choices(), mode, region, gpc };
    const send = (tcString: string | null): unknown => navigator.sendBeacon(config.endpoint, JSON.stringify({ ...beacon, tcString }));
    const chosen = accepted;
    if (tcf) tcf.then((tcf) => tcf?.choose(chosen, saved) ?? null).then(send, console.error);
    else send(null);
    const revoked = before.filter((service) => !allows(service));
    revoked.forEach(erase);
    // Scripts that already ran keep running until the page goes away.
    if (revoked.some((service) => blocker.ran.has(service.key))) return location.reload();
    changed();
    parsed.then(() => embeds() || button());
  }

  /** Picks the mode once the region is known, then rejects for GPC or shows the banner. */
  function decide(): void {
    mode = modeFor(config.policy, region);
    if (!asking) return;
    if (mode === "opt-out" && gpc) return accept([]);
    accepted = mode === "opt-out" ? optional.filter((category) => category.preselected).map(({ key }) => key) : [];
    if (accepted.length) changed();
    // A page with the cookie information asks inside it, above the declaration, instead of covering it. TCF projects
    // keep the first layer, whose TCF disclosure the embed does not carry.
    withUi((ui) => (embeds() && !tcf) || ui.show(false));
  }

  globals.crumb = {
    acceptAll: () => accept(optional.map(({ key }) => key)),
    rejectAll: () => accept([]),
    accept,
    open: () => withUi((ui) => ui.show(true)),
    state,
  } satisfies CrumbApi;

  // Without a CDN signal, projects with region overrides ask the control plane's lookup before deciding.
  if (asking && !region && Object.keys(config.policy.regions).length) {
    fetch(`${config.endpoint}/region`, { signal: AbortSignal.timeout(1500) })
      .then((response) => response.json() as Promise<{ region?: unknown }>)
      .then((body) => (region = readRegion(body.region)))
      .catch(() => null)
      .then(decide);
  } else decide();
}

/** The page's language, then the browser's, then the project default. */
function locale({ locales }: Config): Locale {
  for (const tag of [document.documentElement.lang, ...navigator.languages]) {
    const found = locales.available.find((code) => code === tag.slice(0, 2).toLowerCase());
    if (found) return found;
  }
  return locales.default;
}
