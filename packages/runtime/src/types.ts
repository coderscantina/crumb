import type { Choices, Config, LocaleFile, Mode, Region, TcfConfig } from "./contract.ts";
import type { TcfApi } from "./tcf/api.ts";

/** What `crumb.state()` returns and `crumb:change` events carry. */
export interface ConsentState {
  /** Null until the visitor made a choice. */
  consentId: string | null;
  /** One entry per non-necessary category: true when it may run now. */
  choices: Choices;
  mode: Mode;
  region: Region | null;
  gpc: boolean;
}

/** `window.crumb`, the public API. */
export interface CrumbApi {
  acceptAll(): void;
  rejectAll(): void;
  /** Accepts exactly these categories and rejects the others. `necessary` always runs. */
  accept(categories: string[]): void;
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
  choices(): Choices;
  /** `saved` when the visitor saved the settings layer's switches rather than accepting or rejecting all. */
  accept(categories: string[], saved?: boolean): void;
  /** The TCF module on TCF projects. */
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
  /** Shows the settings button in the theme's corner, once. */
  button(): void;
}

export type UiFactory = (host: UiHost) => Ui;

/** What the loader hands the TCF module on TCF projects. */
export interface TcfHost {
  config: Config;
  tcf: TcfConfig;
  /** The locale file of the banner, fetched once per page view. */
  texts(): Promise<LocaleFile>;
  /** Whether the banner asks for a choice on this page view. */
  asking(): boolean;
  choices(): Choices;
}

/** What the TCF module offers the loader and the UI chunk. */
export interface Tcf {
  /**
   * Encodes, stores and announces the TC string for a choice: the accepted categories, and whether the visitor
   * saved the settings layer's switches. Resolves to the TC string for the beacon.
   */
  choose(accepted: string[], saved: boolean): Promise<string>;
  /** The first layer's TCF disclosure. `vendors` opens the settings layer at the vendor list. */
  first(texts: LocaleFile, vendors: () => void): HTMLElement;
  /** Purposes, features and vendors with their switches, for the settings layer. */
  settings(texts: LocaleFile): HTMLElement;
}

export type TcfFactory = (host: TcfHost) => Tcf;

/** What the loader hands the cookie information chunk, on pages with a `data-crumb-cookies` element. */
export interface CookiesHost {
  config: Config;
  texts: LocaleFile;
  /** Whether the visitor still has to choose: the embed then asks itself, in place of the first layer. */
  asking(): boolean;
  /** The visitor's stored choice: the consent ID, when it was made in Unix seconds, and the accepted categories. Null before a choice. */
  chosen(): { id: string; at: number; accepted: string[] } | null;
}

export type CookiesFactory = (host: CookiesHost) => void;

/** Globals the published project file and the UI chunk use. */
export interface CrumbGlobals {
  /** Inlined by the published project file before the loader. */
  crumbConfig?: Config;
  /** Set before the loader by an edge function or the site, from the CDN's country header. */
  crumbRegion?: unknown;
  /** Set by the UI chunk when it has loaded. */
  __crumbUi?: UiFactory;
  /** Set by the TCF chunk when it has loaded. */
  __crumbTcf?: TcfFactory;
  /** Set by the cookie information chunk when it has loaded. */
  __crumbCookies?: CookiesFactory;
  /** The CMP API, set by the stub and replaced by the TCF module. */
  __tcfapi?: TcfApi;
  crumb?: CrumbApi;
  dataLayer?: unknown[];
}
