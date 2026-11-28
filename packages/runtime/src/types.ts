import type { Choices, Config, LocaleFile, Mode, Region } from "./contract.ts";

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
}

/** What the loader hands the lazy UI chunk. */
export interface UiHost {
  config: Config;
  texts: LocaleFile;
  mode(): Mode;
  choices(): Choices;
  accept(categories: string[]): void;
  /** Loads a blocked iframe once, for this page view, after a click on its placeholder. */
  load(frame: HTMLIFrameElement): void;
}

/** What the UI chunk offers the loader. */
export interface Ui {
  /** Shows the first layer, or the settings layer with `settings`. */
  show(settings: boolean): void;
  close(): void;
  placeholder(frame: HTMLIFrameElement): void;
}

export type UiFactory = (host: UiHost) => Ui;

/** Globals the published project file and the UI chunk use. */
export interface CrumbGlobals {
  /** Inlined by the published project file before the loader. */
  crumbConfig?: Config;
  /** Set before the loader by an edge function or the site, from the CDN's country header. */
  crumbRegion?: unknown;
  /** Set by the UI chunk when it has loaded. */
  __crumbUi?: UiFactory;
  crumb?: CrumbApi;
  dataLayer?: unknown[];
}
