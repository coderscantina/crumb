/**
 * The loader: the part of the published project file that runs on every page view.
 * It reads the inlined config and the stored choice, sets Consent Mode v2 defaults before any Google tag,
 * blocks what may not run yet, and loads the UI chunk only when there is something to show.
 */
import type { Choices, Config, Locale, LocaleFile, Service, Variant } from "./contract.ts";
import { createBlocker } from "./blocking.ts";
import { consentMode } from "./consent-mode.ts";
import { erase } from "./erase.ts";
import { assign } from "./experiment.ts";
import { modeFor, readRegion } from "./policy.ts";
import { handOff, receive } from "./share.ts";
import { asks, read, uuid, write } from "./state.ts";
import type { ConsentState, CrumbApi, CrumbGlobals, Ui } from "./types.ts";

const globals = self as typeof self & CrumbGlobals;
if (globals.crumbConfig?.schema === 1 && !globals.crumb) start(globals.crumbConfig);

function start(config: Config): void {
  const base = (document.currentScript as HTMLScriptElement | null)?.src || location.href;
  const optional = config.categories.filter((category) => category.key !== "necessary");
  const gpc = (navigator as Navigator & { globalPrivacyControl?: boolean }).globalPrivacyControl === true;
  const now = (): number => Math.floor(Date.now() / 1000);

  let region = readRegion(globals.crumbRegion);
  let mode = modeFor(config.policy, region);
  const handoff = config.sharing?.handoff ?? [];
  let stored = handoff.length ? receive(config, read(), handoff) : read();
  let asking = asks(stored, config, now());
  if (handoff.length) handOff(config, () => (asking ? null : stored), handoff);
  let accepted = (!asking && stored?.accepted) || [];
  // The consent ID exists before the choice, so a running experiment knows the variant before the banner shows.
  // It is stored only with the choice.
  const id = stored?.id ?? uuid();
  const experiment = config.experiment;
  const variant = experiment && assign(experiment, stored, id);
  if (experiment && variant === "b") config.theme = experiment.theme;
  // The variant a first answer counts for: set when the banner asks a visitor without a stored choice.
  let tested: Variant | undefined;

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
    (loadedTexts ??= fetch(`${config.locales.base}${locale(config)}${variant === "b" ? ".b" : ""}.json`).then((response) => response.json() as Promise<LocaleFile>));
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

  let ui: Ui | undefined;
  let waiting: ((ui: Ui) => void)[] | undefined;
  function withUi(use: (ui: Ui) => void): void {
    if (ui) return use(ui);
    if (waiting) return void waiting.push(use);
    waiting = [use];
    const parsed = new Promise((ready) =>
      document.readyState === "loading" ? document.addEventListener("DOMContentLoaded", ready) : ready(null),
    );
    Promise.all([texts(), script(__UI_FILE__), parsed, tcf]).then(([texts, , , tcf]) => {
      ui = globals.__crumbUi?.({ config, texts, mode: () => mode, choices, accept, load: blocker.load, tcf });
      if (ui) for (const use of waiting ?? []) use(ui);
    }, console.error);
  }

  function accept(categories: string[], saved = false): void {
    const before = config.services.filter(allows);
    accepted = optional.filter(({ key }) => categories.includes(key)).map(({ key }) => key);
    stored = { id, scope: config.scopeVersion, version: config.version, at: now(), accepted };
    asking = false;
    write(stored, config);
    ui?.close();
    const beacon = { project: config.project, version: config.version, consentId: id, choices: choices(), mode, region, gpc, variant: tested };
    tested = undefined;
    const send = (tcString: string | null): unknown => navigator.sendBeacon(config.endpoint, JSON.stringify({ ...beacon, tcString }));
    const chosen = accepted;
    if (tcf) tcf.then((tcf) => tcf?.choose(chosen, saved) ?? null).then(send, console.error);
    else send(null);
    const revoked = before.filter((service) => !allows(service));
    revoked.forEach(erase);
    // Scripts that already ran keep running until the page goes away.
    if (revoked.some((service) => blocker.ran.has(service.key))) return location.reload();
    floating();
    changed();
  }

  /** Shows the button that reopens the settings layer, on projects that have one, once the visitor has chosen. */
  function floating(): void {
    if (config.theme.floatingButton) withUi((ui) => ui.button());
  }

  /** Picks the mode once the region is known, then rejects for GPC or shows the banner. */
  function decide(): void {
    mode = modeFor(config.policy, region);
    // A returning visitor's button waits for the page's own load, so it never competes with the page.
    if (!asking) return void (document.readyState === "complete" ? floating() : addEventListener("load", floating, { once: true }));
    if (mode === "opt-out" && gpc) return accept([]);
    accepted = mode === "opt-out" ? optional.filter((category) => category.preselected).map(({ key }) => key) : [];
    if (accepted.length) changed();
    if (!stored) tested = variant;
    withUi((ui) => ui.show(false));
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
