/**
 * The loader: the part of the published project file that runs on every page view.
 * It reads the inlined config and the stored choice, sets Consent Mode v2 defaults before any Google tag,
 * blocks what may not run yet, adds managed scripts once they may run, and loads the UI chunk only when there is
 * something to show, the cookie information chunk only on pages that embed it and the settings button's only once the
 * visitor chose. On TCF projects the TCF core runs
 * before it in the same file, and so does the experiment code during a banner experiment; the TCF layers load with
 * the banner. On projects with Microsoft UET the UET code follows it. The build writes it three times, for TCF projects,
 * for projects with an opt-out region and for the rest (`__TCF__`, `__REGIONS__`).
 */
import type { Choices, Config, Locale, LocaleFile, Mode, Service } from "./contract.ts";
import { create, createBlocker } from "./blocking.ts";
import { consentMode } from "./consent-mode.ts";
import { erase } from "./erase.ts";
import { modeFor, pickLocale, readRegion } from "./policy.ts";
import { asks, keepDays, read, type Stored, uuid, write } from "./state.ts";
import type { ConsentState, CrumbApi, CrumbGlobals, Ui } from "./types.ts";

const globals = self as typeof self & CrumbGlobals;
if (globals.crumbConfig?.schema === 1 && !globals.crumb) start(globals.crumbConfig);

function start(config: Config): void {
  const own = document.currentScript as HTMLScriptElement | null;
  const base = own?.src || location.href;
  // The site's CSP nonce on the crumb tag, passed on to the scripts crumb adds itself.
  const nonce = own?.nonce ?? "";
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
  const tcfConfig = __TCF__ && config.tcf;
  const tcf = tcfConfig && globals.__crumbTcf?.({ config, tcf: tcfConfig, texts, asking: (): boolean => asking, consents });
  // A TCF project is opt-in in every region, and so is one without an opt-out region.
  const pick = (): Mode => (__REGIONS__ ? modeFor(config.policy, region) : "opt-in");

  let region = readRegion(globals.crumbRegion);
  let mode = pick();
  let stored = read(config);
  // A TCF choice whose TC string is lost, foreign or out of date is no choice.
  let asking = asks(stored, config, now()) || (!!tcf && !tcf.valid);
  // With GPC, an opt-out region turns a choice made without GPC into a reject (0006), so such a choice grants nothing
  // until the mode is known.
  let held = __REGIONS__ && !asking && gpc && !stored?.gpc && !!stored?.accepted[0];
  let accepted = (!asking && !held && stored?.accepted) || [];

  /** Whether the visitor's choice allows a service: with its category or on its own. */
  function consents(service: Service): boolean {
    return service.category === "necessary" || accepted.includes(service.category) || accepted.includes(`@${service.key}`);
  }
  /**
   * Whether a service runs: when the choice allows it, or after any choice when it leaves its signals to TCF (`load: "tcf"`),
   * or from the start when it is a Consent Mode tag in advanced mode, which then runs with its signals denied.
   */
  const runs = (service: Service): boolean =>
    consents(service) || (service.load === "tcf" && !asking) || (config.consentMode === "advanced" && !!service.consentMode[0]);
  const choices = (): Choices => Object.fromEntries(optional.map(({ key }) => [key, accepted.includes(key)]));
  const state = (): ConsentState => ({
    consentId: stored?.id ?? null,
    choices: choices(),
    services: Object.fromEntries(config.services.map((service) => [service.key, consents(service)])),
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
  const blocker = createBlocker(config, runs, (frame) => withUi((ui) => ui.placeholder(frame)), nonce, (removed) => {
    if (!removed || marked) frame ||= requestAnimationFrame(page);
  });

  const scripts: Record<string, Promise<unknown>> = {};
  /** Loads one of the runtime's chunks, once per page view. */
  const script = (file: string): Promise<unknown> =>
    (scripts[file] ??= new Promise((onload, onerror) => document.head.append(create("script", { src: new URL(file, base).href, nonce, onload, onerror }))));

  const parsed = new Promise((ready) =>
    document.readyState === "loading" ? document.addEventListener("DOMContentLoaded", ready) : ready(0),
  );
  // The frame page() waits for. Not 0 before the page has been parsed, so nothing asks for one until then.
  let frame = 1;
  // Whether the page had the cookie information or wanted no first layer when last looked at.
  let marked = false;
  // Set once the mode is known and the visitor owes a choice.
  let due = false;
  // Whether the page wants no first layer, undefined until that is first looked at.
  let quiet: boolean | undefined;
  /**
   * Brings crumb in line with the page: when it has been parsed, after a choice, and when one of the elements it looks
   * for comes or goes, since a client-side route change brings no new page. It loads the cookie information where the page embeds it, shows the
   * settings button elsewhere once the visitor chose, and keeps the first layer off a page with `data-crumb-quiet` or
   * with the cookie information, which asks itself. TCF projects keep the first layer there, whose TCF disclosure the
   * embed does not carry.
   */
  function page(): void {
    frame = 0;
    const embed = document.querySelector("[data-crumb-cookies]");
    const silent = document.querySelector("[data-crumb-quiet]");
    marked = !!(embed || silent);
    if (embed && !embed.shadowRoot) {
      Promise.all([texts(), script(__COOKIES_FILE__)]).then(
        ([texts]) => globals.__crumbCookies?.({ config, texts, asking: () => asking, chosen: () => stored }),
        console.error,
      );
    }
    if (!embed && config.theme.settingsButton && !asking) {
      Promise.all([texts(), script(__BUTTON_FILE__)]).then(([texts]) => globals.__crumbButton?.(config, texts), console.error);
    }
    if (!due || !asking) return;
    const before = quiet;
    quiet = !!(silent || (embed && !tcf));
    if (quiet !== before) show(quiet ? null : false);
  }
  parsed.then(() => {
    blocker.release();
    page();
  });

  let ui: Ui | undefined;
  let loadedUi: Promise<Ui | undefined> | undefined;
  function withUi(use: (ui: Ui) => void): void {
    loadedUi ??= Promise.all([texts(), script(__UI_FILE__), parsed]).then(
      ([texts]) => (ui = globals.__crumbUi?.({ config, texts, mode: () => mode, accepted: () => accepted, accept, load: blocker.load, tcf: tcf || undefined })),
    );
    loadedUi.then((ui) => ui && use(ui)).catch(console.error);
  }
  // The TCF layers load with the first layer that shows, beside the UI chunk: a placeholder or the settings button needs neither.
  const layers = (): Promise<unknown> => (tcf ? script(__TCF_FILE__) : parsed);
  /** Shows the first layer, or the settings layer with `settings`. Null closes both. */
  function show(settings: boolean | null): void {
    const loaded = layers();
    withUi((ui) => loaded.then(() => (settings === null ? ui.close() : ui.show(settings)), console.error));
  }

  /**
   * Stores, applies and reports a choice: the keys of the accepted categories, and `@<key>` for each service accepted
   * on its own. A category whose services are all accepted counts as accepted, and its services are not listed beside it.
   */
  function accept(keys: string[], saved = false): void {
    const chosen = optional.flatMap(({ key }) => {
      const services = config.services.filter(({ category }) => category === key).map(({ key }) => `@${key}`);
      const alone = services.filter((service) => keys.includes(service));
      return keys.includes(key) || (alone[0] && alone.length === services.length) ? key : alone;
    });
    const next = { id: stored?.id ?? experiment?.id ?? uuid(), scope: config.scopeVersion, version: config.version, at: now(), accepted: chosen, gpc };
    write(next, days, config);
    // The TCF core reads the visitor's TCF switches before their layer closes.
    const strings = tcf && tcf.choose(chosen, saved);
    adopt(next);
    const services = chosen.flatMap((key) => (key[0] === "@" ? key.slice(1) : []));
    const beacon = { project: config.project, version: config.version, consentId: next.id, choices: choices(), services: services[0] && services, mode, region, gpc, variant: experiment?.variant(mode, gpc) };
    const send = (tcf: { tcString: string | null; acString?: string }): void => deliver(next, JSON.stringify({ ...beacon, ...tcf }));
    if (strings) strings.then(send, console.error);
    else send({ tcString: null });
  }

  /**
   * Sends a beacon and waits for the answer. Without a 2xx it tries again twice in this page view, after 2 and 4
   * seconds, unless the visitor chose again by then: the endpoint drops a repeat of the latest record only. A beacon that was not recorded in the end is
   * logged to the console. `keepalive` lets it finish after the page goes away.
   */
  function deliver(choice: Stored, body: string, tries = 0): void {
    if (tries && stored !== choice) return;
    fetch(config.endpoint, { method: "POST", body, keepalive: true })
      .then((response) => response.ok || Promise.reject())
      .catch(() => (tries < 2 ? setTimeout(deliver, 2000 << tries, choice, body, tries + 1) : console.warn("crumb: choice not recorded")));
  }

  /**
   * Makes a choice the page's: deletes what revoked services stored and reloads when a script of theirs already ran,
   * since it keeps running until the page goes away, else tells the page and lets the blocker stop their iframes.
   */
  function adopt(next: Stored): void {
    const before = config.services.filter(consents);
    stored = next;
    accepted = next.accepted;
    asking = held = false;
    ui?.close();
    const revoked = before.filter((service) => !consents(service));
    revoked.forEach(erase);
    if (revoked.some((service) => !runs(service) && blocker.ran.has(service.key))) return location.reload();
    changed();
    parsed.then(page);
  }

  /** Takes over a newer choice another tab of the site stored. A TCF project reloads, since its strings changed too. */
  function sync(): void {
    const newer = read(config);
    if (newer && newer.at > (stored?.at ?? 0) && !asks(newer, config, now())) tcf ? location.reload() : adopt(newer);
  }
  // Another tab of the origin writes the localStorage mirror; a tab of another subdomain is noticed on coming back.
  addEventListener("storage", sync);
  addEventListener("focus", sync);

  /** Picks the mode once the region is known, then applies GPC or shows the banner. */
  function decide(): void {
    if (__REGIONS__) {
      mode = pick();
      // The reject also deletes what an earlier choice's categories stored.
      if (mode === "opt-out" && gpc && (asking || held)) {
        accepted = stored?.accepted ?? [];
        accept([]);
        return withUi((ui) => ui.notice());
      }
      if (held && stored) return adopt(stored);
    }
    if (!asking) return;
    if (__REGIONS__) {
      accepted = optional.filter(({ preselected }) => mode === "opt-out" && preselected).map(({ key }) => key);
      if (accepted[0]) changed();
    }
    due = true;
    // The chunks load while the page is still being parsed; only then is it known whether it wants the first layer.
    layers();
    withUi(page);
  }

  globals.crumb = {
    // On a TCF project only a click in the banner grants consent, so these open it: the first layer while a choice is
    // owed, the settings layer afterwards.
    acceptAll: () => (tcf ? show(!asking) : accept(optional.map(({ key }) => key))),
    rejectAll: () => accept([]),
    accept: (categories, services = []) => (tcf ? show(!asking) : accept([...categories, ...services.map((key) => `@${key}`)])),
    open: () => show(true),
    state,
    onChange: (listener) => addEventListener("crumb:change", () => listener(state())),
  } satisfies CrumbApi;

  // Without a CDN signal, projects with region overrides ask the control plane's lookup before deciding, also for a
  // held choice. Without an answer the mode is opt-in, where the held choice counts. The consent record keeps the
  // region also where every region is opt-in.
  if (!__TCF__ && (asking || held) && !region && Object.keys(config.policy.regions).length) {
    // The banner, or the GPC notice in its place, shows in every region, so its files need not wait for the answer.
    if (asking) withUi(() => {});
    fetch(`${config.endpoint}/region`, { signal: AbortSignal.timeout(1500) })
      .then((response) => response.json() as Promise<{ region?: unknown }>)
      .then((body) => (region = readRegion(body.region)))
      .then(decide, decide);
  } else decide();
}

/** The page's language, then the browser's, then the project default. */
function locale({ locales }: Config): Locale {
  return pickLocale(locales.available, [document.documentElement.lang, ...navigator.languages], locales.default);
}
