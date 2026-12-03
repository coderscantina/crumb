import type { Choices, Config, LocaleFile, Mode, Region, Service, TcfConfig, Variant } from "./contract.ts";
import type { TcfApi } from "./tcf/api.ts";

/** What `crumb.state()` returns and `crumb:change` events carry. */
export interface ConsentState {
  /** Null until the visitor made a choice. */
  consentId: string | null;
  /** One entry per non-necessary category: true when all of it may run now. False also when only some of its services may. */
  choices: Choices;
  /** One entry per service: true when the visitor's choice allows it, with its category or on its own. */
  services: Record<string, boolean>;
  mode: Mode;
  region: Region | null;
  gpc: boolean;
  /** The project's Consent Mode, for Tag Manager templates that follow it. */
  consentMode: "basic" | "advanced";
}

/** `window.crumb`, the public API. */
export interface CrumbApi {
  acceptAll(): void;
  rejectAll(): void;
  /**
   * Accepts exactly these categories, and services on their own, and rejects the others. `necessary` always runs. On a
   * TCF project this and `acceptAll` open the banner instead, since only a click in it grants consent there.
   */
  accept(categories: string[], services?: string[]): void;
  /** Opens the settings layer. */
  open(): void;
  state(): ConsentState;
  /** Calls `listener` after every change with the new state, like `crumb:change`. For callers that cannot listen to window events, such as Tag Manager templates. */
  onChange(listener: (state: ConsentState) => void): void;
}

/** What the loader hands the lazy UI chunk. */
export interface UiHost {
  config: Config;
  texts: LocaleFile;
  mode(): Mode;
  /** What the current choice allows, or in opt-out before a choice the preselected categories: category keys, and `@<key>` per service allowed on its own. */
  accepted(): string[];
  /** Takes the same keys. `saved` when the visitor saved the settings layer's switches rather than accepting or rejecting all. */
  accept(categories: string[], saved?: boolean): void;
  /** The TCF core on TCF projects. */
  tcf?: Tcf;
  /** Loads a blocked iframe once, for this page view, after a click on its placeholder. */
  load(frame: HTMLIFrameElement): void;
}

/** What the UI chunk offers the loader. */
export interface Ui {
  /** Shows the first layer, or the settings layer with `settings`. */
  show(settings: boolean): void;
  close(): void;
  placeholder(frame: HTMLIFrameElement): void;
  /** Tells the visitor that their browser's GPC signal was honoured. */
  notice(): void;
}

export type UiFactory = (host: UiHost) => Ui;

/** What the loader hands the TCF core on TCF projects. */
export interface TcfHost {
  config: Config;
  tcf: TcfConfig;
  /** The locale file of the banner, fetched once per page view. */
  texts(): Promise<LocaleFile>;
  /** Whether the banner asks for a choice on this page view. */
  asking(): boolean;
  /** Whether the visitor's categories allow a service. */
  consents(service: Service): boolean;
}

/** The TC string and, on projects with ad tech providers, the Additional Consent string of a choice, as the beacon carries them. */
export interface TcfStrings {
  tcString: string;
  acString?: string;
}

/** What the TCF core offers the loader and the UI chunk. */
export interface Tcf {
  /** False without a stored TC string that passes the checks: the banner then asks, whatever the stored categories say. */
  valid: boolean;
  /**
   * Encodes, stores and announces the strings for a choice: the accepted categories, and whether the visitor saved
   * the settings layer's switches. It grants only what a TCF layer on screen offered, so the loader calls it before
   * the layer closes.
   */
  choose(accepted: string[], saved: boolean): Promise<TcfStrings>;
  /** CSS for the banner's first cascade layer, which keeps the TCF disclosures out of reach of custom CSS. */
  css(): string;
  /** The first layer's TCF disclosure. `settings` opens the settings layer. */
  first(texts: LocaleFile, settings: () => void): HTMLElement;
  /** Purposes, features, vendors and ad tech providers with their switches, for the settings layer. */
  settings(texts: LocaleFile): HTMLElement;
}

export type TcfFactory = (host: TcfHost) => Tcf;

/** What the TCF core hands the TCF layers, which load with the banner. */
export interface TcfCore {
  config: Config;
  tcf: TcfConfig;
  /** The choice keys of the visitor's strings, for the switches. Empty before a choice. */
  keys(): Set<string>;
  /**
   * A TCF layer is on screen. Before a choice this establishes the legitimate interests the layer discloses,
   * `legitimateInterests`, and nothing else.
   */
  shown(texts: LocaleFile, legitimateInterests: string[]): void;
  /** The last TCF layer closed without a choice. */
  hidden(): void;
}

/** What the TCF layers offer the core. */
export interface TcfUi {
  css: string;
  /** The choice keys a click grants: the settings layer's switches that are on with `saved`, otherwise everything offered. */
  chosen(saved: boolean): string[];
  first(texts: LocaleFile, settings: () => void): HTMLElement;
  settings(texts: LocaleFile): HTMLElement;
}

export type TcfUiFactory = (core: TcfCore) => TcfUi;

/** What the loader hands the cookie information chunk, on pages with a `data-crumb-cookies` element. */
export interface CookiesHost {
  config: Config;
  texts: LocaleFile;
  /** Whether the visitor still has to choose: the embed then asks itself, in place of the first layer. */
  asking(): boolean;
  /** The visitor's stored choice: the consent ID, when it was made in Unix seconds, and what it accepted: category keys, and `@<key>` per service accepted on its own. Null before a choice. */
  chosen(): { id: string; at: number; accepted: string[] } | null;
}

export type CookiesFactory = (host: CookiesHost) => void;

/** What a banner experiment's code, which its project file runs before the loader, hands the loader (decision 0024). */
export interface RunningExperiment {
  /** The consent ID a visitor without a stored choice gets with it, picked early because it picks the variant. */
  id: string;
  /** The variant a beacon carries: on the first choice of a visitor who had none and saw a banner, once. */
  variant(mode: Mode, gpc: boolean): Variant | undefined;
}

/** Globals the published project file and the UI chunk use. */
export interface CrumbGlobals {
  /** Inlined by the published project file before the loader. */
  crumbConfig?: Config;
  /** Set before the loader by an edge function or the site, from the CDN's country header. */
  crumbRegion?: unknown;
  /** Set by the UI chunk when it has loaded. */
  __crumbUi?: UiFactory;
  /** Set by the TCF core, which a TCF project's file runs before the loader. */
  __crumbTcf?: TcfFactory;
  /** Set by the experiment code, which the file of a project running a banner experiment runs before the loader. */
  __crumbExperiment?: RunningExperiment;
  /** Set by the settings button's chunk when it has loaded. Draws the button, once. */
  __crumbButton?: (config: Config, texts: LocaleFile) => void;
  /** Set by the TCF layers' chunk when it has loaded. */
  __crumbTcfUi?: TcfUiFactory;
  /** Set by the cookie information chunk when it has loaded. */
  __crumbCookies?: CookiesFactory;
  /** The CMP API, set by the TCF core. */
  __tcfapi?: TcfApi;
  crumb?: CrumbApi;
  dataLayer?: unknown[];
  /** Microsoft UET's queue, which the UET code pushes its Consent Mode to. */
  uetq?: { push(...command: unknown[]): unknown };
}
