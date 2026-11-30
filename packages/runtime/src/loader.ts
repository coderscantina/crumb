/**
 * The loader: the part of the published project file that runs on every page view.
 * It reads the inlined config and the stored choice, sets Consent Mode v2 defaults before any Google tag,
 * blocks what may not run yet, adds managed scripts once they may run, and loads the UI chunk only when there is
 * something to show and the cookie information chunk only on pages that embed it. On TCF projects the TCF core runs
 * before it in the same file, and so does the experiment code during a banner experiment; the TCF layers load with
 * the banner. On projects with Microsoft UET the UET code follows it.
 */
import type { Choices, Config, Locale, LocaleFile, Mode, Service } from "./contract.ts";
import { createBlocker } from "./blocking.ts";
import { consentMode } from "./consent-mode.ts";
import { erase } from "./erase.ts";
import { modeFor, pickLocale, readRegion } from "./policy.ts";
import { asks, keepDays, read, uuid, write } from "./state.ts";
import type { ConsentState, CrumbApi, CrumbGlobals, Ui } from "./types.ts";

const globals = self as typeof self & CrumbGlobals;
if (globals.crumbConfig?.schema === 1 && !globals.crumb) start(globals.crumbConfig);

function start(config: Config): void {
  const base = (document.currentScript as HTMLScriptElement | null)?.src || location.href;
  const optional = config.categories.filter((category) => category.key !== "necessary");
  const gpc = (navigator as Navigator & { globalPrivacyControl?: boolean }).globalPrivacyControl === true;
  const now = (): number => Math.floor(Date.now() / 1000);
  const days = keepDays(config.policy);
  // During a banner experiment its code, before the loader, picked the consent ID and the variant (0024).
  const experiment = globals.__crumbExperiment;

  let loadedTexts: Promise<LocaleFile> | undefined;
  const texts = (): Promise<LocaleFile> =>
    (loadedTexts ??= fetch(`${config.locales.base}${locale(config)}.json`).then((response) => response.json() as Promise<LocaleFile>));
  // TCF projects: the project file runs the TCF core before the loader, so `__tcfapi` answers from here on.
  const tcfConfig = config.tcf;
  const tcf = tcfConfig && globals.__crumbTcf?.({ config, tcf: tcfConfig, texts, asking: (): boolean => asking, consents });
  // A TCF project is opt-in in every region, so it needs no region to decide.
  const pick = (): Mode => (tcf ? "opt-in" : modeFor(config.policy, region));

  let region = readRegion(globals.crumbRegion);
  let mode = pick();
  let stored = read(config.cookieDomain, config.state);
  // A TCF choice whose TC string is lost, foreign or out of date is no choice.
  let asking = asks(stored, config, now()) || (!!tcf && !tcf.valid);
  let accepted = (!asking && stored?.accepted) || [];

  /** Whether the visitor's categories allow a service. */
  function consents(service: Service): boolean {
    return service.category === "necessary" || accepted.includes(service.category);
  }
  /**
   * Whether a service runs: with its category, or after any choice when it leaves its signals to TCF (`load: "tcf"`),
   * or from the start when it is a Consent Mode tag in advanced mode, which then runs with its signals denied.
   */
  const runs = (service: Service): boolean =>
    consents(service) || (service.load === "tcf" && !asking) || (config.consentMode === "advanced" && service.consentMode.length > 0);
  const choices = (): Choices => Object.fromEntries(optional.map(({ key }) => [key, accepted.includes(key)]));
  const state = (): ConsentState => ({
    consentId: stored?.id ?? null,
    choices: choices(),
    mode,
    region,
    gpc,
    consentMode: config.consentMode ?? "basic",
  });
  const changed = (): void => {
    consentMode("update", config, consents);
    blocker.release();
    dispatchEvent(new CustomEvent("crumb:change", { detail: state() }));
  };

  consentMode("default", config, consents);
  const blocker = createBlocker(config, runs, (frame) => withUi((ui) => ui.placeholder(frame)));

  const script = (file: string): Promise<unknown> =>
    new Promise((loaded, failed) => {
      const element = document.createElement("script");
      element.src = new URL(file, base).href;
      element.onload = loaded;
      element.onerror = failed;
      document.head.append(element);
    });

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
    Promise.all([texts(), script(__UI_FILE__), parsed]).then(([texts]) => {
      ui = globals.__crumbUi?.({ config, texts, mode: () => mode, choices, accept, load: blocker.load, tcf: tcf || undefined });
      if (ui) for (const use of waiting ?? []) use(ui);
    }, console.error);
  }
  // The TCF layers load with the first layer that shows, beside the UI chunk: a placeholder or the settings button needs neither.
  let layers: Promise<unknown> | undefined;
  function show(settings: boolean): void {
    const loaded = (layers ??= tcf ? script(__TCF_FILE__) : parsed);
    withUi((ui) => loaded.then(() => ui.show(settings), console.error));
  }

  function accept(categories: string[], saved = false): void {
    const before = accepted;
    accepted = optional.filter(({ key }) => categories.includes(key)).map(({ key }) => key);
    stored = { id: stored?.id ?? experiment?.id ?? uuid(), scope: config.scopeVersion, version: config.version, at: now(), accepted };
    asking = false;
    write(stored, days, config.cookieDomain, config.state);
    // The TCF core reads the visitor's TCF switches before their layer closes.
    const strings = tcf && tcf.choose(accepted, saved);
    ui?.close();
    const beacon = { project: config.project, version: config.version, consentId: stored.id, choices: choices(), mode, region, gpc, variant: experiment?.variant(mode, gpc) };
    const send = (tcf: { tcString: string | null; acString?: string }): unknown => navigator.sendBeacon(config.endpoint, JSON.stringify({ ...beacon, ...tcf }));
    if (strings) strings.then(send, console.error);
    else send({ tcString: null });
    const revoked = config.services.filter(({ category }) => before.includes(category) && !accepted.includes(category));
    revoked.forEach(erase);
    // Scripts that already ran keep running until the page goes away.
    if (revoked.some((service) => !runs(service) && blocker.ran.has(service.key))) return location.reload();
    changed();
    parsed.then(() => embeds() || button());
  }

  /** Picks the mode once the region is known, then rejects for GPC or shows the banner. */
  function decide(): void {
    mode = pick();
    if (!asking) return;
    if (mode === "opt-out" && gpc) return accept([]);
    accepted = mode === "opt-out" ? optional.filter((category) => category.preselected).map(({ key }) => key) : [];
    if (accepted.length) changed();
    // A page with the cookie information asks inside it, above the declaration, instead of covering it. TCF projects
    // keep the first layer, whose TCF disclosure the embed does not carry.
    if (tcf) show(false);
    else withUi((ui) => embeds() || ui.show(false));
  }

  globals.crumb = {
    // On a TCF project only a click in the banner grants consent, so these open it: the first layer while a choice is
    // owed, the settings layer afterwards.
    acceptAll: () => (tcf ? show(!asking) : accept(optional.map(({ key }) => key))),
    rejectAll: () => accept([]),
    accept: (categories) => (tcf ? show(!asking) : accept(categories)),
    open: () => show(true),
    state,
    onChange: (listener) => addEventListener("crumb:change", () => listener(state())),
  } satisfies CrumbApi;

  // Without a CDN signal, projects with region overrides ask the control plane's lookup before deciding.
  if (asking && !region && !tcf && Object.keys(config.policy.regions).length) {
    fetch(`${config.endpoint}/region`, { signal: AbortSignal.timeout(1500) })
      .then((response) => response.json() as Promise<{ region?: unknown }>)
      .then((body) => (region = readRegion(body.region)))
      .catch(() => null)
      .then(decide);
  } else decide();
}

/** The page's language, then the browser's, then the project default. */
function locale({ locales }: Config): Locale {
  return pickLocale(locales.available, [document.documentElement.lang, ...navigator.languages], locales.default);
}
