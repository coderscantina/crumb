/**
 * Wire formats of crumb, schema major 1. Generated from docs/contracts/schema.v1.json
 * by `bun run types` in packages/fixtures. Do not edit by hand.
 */

export type ProjectKey = string;
export type Mode = "opt-in" | "opt-out";
export type StorageType = "local" | "session";
export type ConsentModeSignal =
  | "ad_storage"
  | "ad_user_data"
  | "ad_personalization"
  | "analytics_storage"
  | "functionality_storage"
  | "personalization_storage"
  | "security_storage";
/**
 * One of the 24 official EU languages, or Norwegian, Turkish or Ukrainian.
 */
export type Locale =
  | "bg"
  | "cs"
  | "da"
  | "de"
  | "el"
  | "en"
  | "es"
  | "et"
  | "fi"
  | "fr"
  | "ga"
  | "hr"
  | "hu"
  | "it"
  | "lt"
  | "lv"
  | "mt"
  | "nl"
  | "no"
  | "pl"
  | "pt"
  | "ro"
  | "sk"
  | "sl"
  | "sv"
  | "tr"
  | "uk";
export type Theme = {
  layout: "bar" | "box" | "modal" | "inline";
  /**
   * bar: top or bottom. box: a corner or center. modal and inline: center.
   */
  position: "top" | "bottom" | "top-left" | "top-right" | "bottom-left" | "bottom-right" | "center";
  tokens: ThemeTokens;
  /**
   * Custom CSS, already scoped to the banner root and sanitized by the control plane.
   */
  css: string;
  /**
   * A small button that reopens the settings layer once the visitor chose, except on pages with the cookie information. bottom-left and bottom-right float near that corner; edge-left and edge-right sit flush against that edge of the window like a tab. Optional, added in schema 1: without it there is no button. The edge values were added later in schema 1.
   */
  settingsButton?: "bottom-left" | "bottom-right" | "edge-left" | "edge-right";
  /**
   * The settings button's distance in px from the side and from the bottom of the window. An edge button ignores the first. Optional, added in schema 1: without it both are three quarters of the spacing token.
   *
   * @minItems 2
   * @maxItems 2
   */
  settingsButtonMargin?: [number, number];
  /**
   * What the settings button shows: the crumb mark or a cookie. Optional, added in schema 1: without it the crumb mark.
   */
  settingsButtonIcon?: "crumb" | "cookie";
  /**
   * A select in the head of the first and the settings layer that redraws the banner in another of locales.available, for this page view. Shown only with more than one language. Optional, added in schema 1: without it there is no switcher.
   */
  languageSwitcher?: boolean;
  /**
   * Whether visitors choose per service as well as per category: a switch per service in the settings layer and "Always allow" on click-to-load placeholders (0028). Has no effect on TCF projects, which have neither. Optional, added in schema 1: without it they do.
   */
  serviceSwitches?: boolean;
};
export type Color = string;
export type Length = string;
/**
 * Category or service key.
 */
export type Key = string;
/**
 * ISO 3166-1 alpha-2 country, a group (EEA, UK, CH) or a US state as US-<state>.
 */
export type Region = string;
/**
 * Random v4 UUID generated in the browser and kept in the consent state.
 */
export type ConsentId = string;
/**
 * The experiment variant whose first layer the visitor answered: a is the main banner, b the experiment's variant. The beacon carries it only on a visitor's first choice while the config runs an experiment.
 */
export type Variant = "a" | "b";
export type Ulid = string;
export type ScanPass = "no-consent" | "accept-all";
export type Driver = "playwright-worker" | "cloudflare";

/**
 * The published config, inlined into p_<projectKey>.v<version>.js. Written by the control plane on publish, read by the runtime.
 */
export interface Config {
  /**
   * Schema major version. A runtime reads every config of its own major.
   */
  schema: 1;
  project: ProjectKey;
  /**
   * Raised on every publish.
   */
  version: number;
  /**
   * Raised when a publish changes the consent scope: a service or category added, or a service moved to another category.
   */
  scopeVersion: number;
  /**
   * Where the runtime sends consent beacons.
   */
  endpoint: string;
  policy: Policy;
  /**
   * In display order. Always contains necessary.
   *
   * @minItems 1
   */
  categories: [Category, ...Category[]];
  services: Service[];
  locales: Locales;
  theme: Theme;
  /**
   * Null on projects without TCF. The runtime then loads no TCF code.
   */
  tcf: TcfConfig | null;
  /**
   * Managed scripts, in the order they are injected. Optional, added in schema 1: a config without it injects nothing.
   */
  scripts?: ManagedScript[];
  /**
   * The registrable domain whose subdomains share one consent, such as example.com: the runtime writes its crumb cookie with Domain=<cookieDomain> and does not use its localStorage mirror. Where a browser refuses that cookie, on a page outside the domain or for a public suffix, the page's host keeps its own. On a TCF project it also makes the TC string group-specific: it moves into the shared cookie and the banner shows the group-scope notice (0023). Optional, added in schema 1 (0021): without it the cookie belongs to the page's host alone.
   */
  cookieDomain?: string;
  /**
   * The name the runtime stores the visitor's choice under, as its cookie and localStorage mirror, in place of crumb. Only test environments publish it, as crumb-<project key>, so their choice never meets production's, even under a shared cookieDomain (0026). Optional, added in schema 1: without it the name is crumb.
   */
  state?: string;
  /**
   * Google Consent Mode implementation. basic: a service runs only once it is allowed, as every service does. advanced: every service that lists Consent Mode signals runs from the start of the page view, whatever its category and load mode, with its signals denied until it is allowed, so Google tags send cookieless pings before a choice and after a reject; ads_data_redaction is set to true with the default. Optional, added in schema 1 (0023): absent means basic.
   */
  consentMode?: "basic" | "advanced";
  experiment?: Experiment;
  /**
   * Keys of the services in this config that run Microsoft UET: a bat.bing.com host, the microsoft-ads catalogue entry or its managed script. With it the project file runs Microsoft UET Consent Mode: ad_storage denied by default, granted while the visitor's categories allow one of these services. Optional, added in schema 1: absent means no UET code.
   *
   * @minItems 1
   */
  uet?: [string, ...string[]];
}
export interface Policy {
  default: Mode;
  /**
   * Overrides per region. Without a region signal the runtime uses opt-in.
   */
  regions: {
    [k: string]: Mode;
  };
  /**
   * Days after a reject before the banner asks again.
   */
  reaskAfterRejectDays: number;
  /**
   * Days after a choice that accepted every category before the banner asks again: 6 to 13 months, the 13 months being the TCF cap. Optional, added in schema 1 (0023): absent means 365.
   */
  reaskAfterAcceptDays?: number;
}
export interface Category {
  /**
   * necessary, functional, analytics, marketing, or a custom key.
   */
  key: string;
  /**
   * Runs before a choice in opt-out regions. Ignored in opt-in regions and for necessary, which always runs.
   */
  preselected: boolean;
}
export interface Service {
  /**
   * Referenced by data-crumb on blocked scripts and iframes.
   */
  key: string;
  /**
   * Key of a category in this config.
   */
  category: string;
  /**
   * Hosts whose scripts and iframes belong to this service. Used to block tags injected without markup. *.example.com matches subdomains.
   */
  hosts: string[];
  cookies: ServiceCookie[];
  storage: ServiceStorage[];
  /**
   * Google Consent Mode v2 signals granted when this service is accepted.
   */
  consentMode: ConsentModeSignal[];
  /**
   * IAB Global Vendor List ID.
   */
  tcfVendor: number | null;
  /**
   * When the service runs. category: once its category is accepted. tcf: after any choice, accept or reject, with the vendor reading its TCF signals from __tcfapi, so an ad tag can serve limited ads after a reject; only for services with a tcfVendor on TCF projects. Optional, added in schema 1 (0023): absent means category.
   */
  load?: "category" | "tcf";
}
export interface ServiceCookie {
  /**
   * Exact name, or a prefix ending in *.
   */
  name: string;
  /**
   * Null for a session cookie.
   */
  retentionDays: number | null;
}
export interface ServiceStorage {
  type: StorageType;
  /**
   * Exact key, or a prefix ending in *.
   */
  key: string;
}
export interface Locales {
  default: Locale;
  /**
   * @minItems 1
   */
  available: [Locale, ...Locale[]];
  /**
   * Locale files live at <base><locale>.json.
   */
  base: string;
}
/**
 * Overrides of the default theme. Missing tokens keep the default.
 */
export interface ThemeTokens {
  background?: Color;
  text?: Color;
  primary?: Color;
  secondary?: Color;
  border?: Color;
  /**
   * A font stack.
   */
  font?: string;
  radius?: Length;
  spacing?: Length;
  /**
   * A box-shadow value. Never loads a resource.
   */
  shadow?: string;
  /**
   * How Reject all and Accept all are drawn: filled in the primary colour, or outlined in it on the background. Missing: filled.
   */
  buttons?: "filled" | "outline";
  dark?: ThemeColors;
}
/**
 * Colours for visitors in dark mode, over the light ones. With it, the banner follows the visitor's colour scheme even when colours are set; without it, a project that sets any colour gets exactly that palette in both.
 */
export interface ThemeColors {
  background?: Color;
  text?: Color;
  primary?: Color;
  secondary?: Color;
  border?: Color;
}
/**
 * The installation's CMP and the project's vendor selection. Inlined into every page view of a TCF project, so it holds only what the loader and the __tcfapi ping need; texts and vendor declarations are in LocaleFile.tcf.
 */
export interface TcfConfig {
  /**
   * The installation's IAB CMP ID. Projects get TCF only when it is set.
   */
  cmpId: number;
  cmpVersion: number;
  /**
   * The Global Vendor List version the vendor selection was made against.
   */
  gvlVersion: number;
  /**
   * tcfPolicyVersion of that GVL, encoded into every TC string. Absent means 5, the policy version of TCF 2.3.
   */
  policyVersion?: number;
  /**
   * Selected GVL vendor IDs.
   */
  vendors: number[];
  publisherCountryCode: string;
  /**
   * Publisher restrictions in the simple form of 0023: for each of these purposes, every selected vendor that declares it flexible must use consent instead of legitimate interest (restriction type 1 in the TC string). Optional, added in schema 1: absent means no restrictions.
   *
   * @minItems 1
   */
  requireConsentPurposes?: [2 | 7 | 9 | 10, ...(2 | 7 | 9 | 10)[]];
  /**
   * Google ad tech provider IDs for Additional Consent v2, from Google's provider list and none the GVL lists, in ID order. Their names and privacy URLs are in LocaleFile.tcf.atps. Optional, added in schema 1 (0023): absent means no Additional Consent string.
   *
   * @minItems 1
   */
  atps?: [number, ...number[]];
}
/**
 * One script element the runtime adds to <head> once its service is allowed, and never before. The control plane renders it from a script template and the project's parameters. It has either src or inline.
 */
export interface ManagedScript {
  /**
   * Key of a service in this config. The script runs when that service's category is accepted.
   */
  service: string;
  /**
   * URL of an external script. Loaded async, as every script added by a script is.
   */
  src?: string;
  /**
   * Code of an inline script.
   */
  inline?: string;
  /**
   * Attributes a vendor's script reads from its own element, such as id or data-site.
   */
  attributes?: {
    [k: string]: string;
  };
}
/**
 * Present while the project runs a banner experiment, absent otherwise: variant b against the main banner (variant a). The runtime picks the variant from a hash of the experiment id and the consent ID, so it needs no storage of its own. theme is variant b's, with the main banner's custom CSS; its texts are full locale files at <locales.base>b/<locale>.json. The project file of a config with it runs the experiment code before the loader; other projects carry none of it.
 */
export interface Experiment {
  /**
   * The experiment's ULID, lowercase as the control plane stores it.
   */
  id: string;
  /**
   * The first config version that ran this experiment. A visitor whose stored choice is older keeps the main banner.
   */
  since: number;
  /**
   * Percent of visitors shown variant b.
   */
  split: number;
  theme: Theme;
}
export interface ThemeColors1 {
  background?: Color;
  text?: Color;
  primary?: Color;
  secondary?: Color;
  border?: Color;
}
/**
 * Sent by the runtime with fetch and keepalive after each choice. No cookies, no auth. The server adds the timestamp, the truncated IP and the browser family.
 */
export interface Beacon {
  project: ProjectKey;
  /**
   * The config version the visitor answered.
   */
  version: number;
  consentId: ConsentId;
  choices: Choices;
  /**
   * Services accepted on their own: their category's choice is false, since not all of it was accepted. Absent when there are none. Optional, added in schema 1 (0028).
   *
   * @minItems 1
   * @maxItems 200
   */
  services?: [Key, ...Key[]];
  mode: Mode;
  /**
   * The region the mode was picked for. Null without a region signal.
   */
  region: Region | null;
  /**
   * Whether the browser sent a Global Privacy Control signal.
   */
  gpc: boolean;
  /**
   * The TC string on TCF projects, else null.
   */
  tcString: string | null;
  /**
   * Google's Additional Consent v2 string, 2~<consented ATP IDs>~dv.<disclosed ATP IDs not consented>, IDs joined by dots, on TCF projects with atps, else null or absent. Only beside a TC string. Optional, added in schema 1 (0023).
   */
  acString?: string | null;
  variant?: Variant;
}
/**
 * One entry per non-necessary category of the config: true when all of it was accepted. The services accepted on their own are in the beacon's services.
 */
export interface Choices {
  [k: string]: boolean;
}
/**
 * Texts for one project, version and locale, served at <locales.base><locale>.json. Loaded with the banner UI only when there is no stored consent.
 */
export interface LocaleFile {
  schema: 1;
  locale: Locale;
  /**
   * False for translations no lawyer has reviewed. The admin labels them; the banner does not.
   */
  reviewed: boolean;
  banner: {
    title: string;
    /**
     * May contain the links {privacyPolicy} and {imprint}.
     */
    description: string;
    acceptAll: string;
    rejectAll: string;
    settings: string;
    save: string;
    close: string;
    /**
     * Text of a click-to-load placeholder. {service} is replaced by the service name.
     */
    placeholder: string;
    /**
     * Button of a click-to-load placeholder.
     */
    placeholderLoad: string;
    /**
     * Second button of a click-to-load placeholder: accepts the service, as saving it on in the settings layer does. {service} is replaced by the service name. Without it the placeholder offers only placeholderLoad. Optional, added in schema 1.
     */
    placeholderAllow?: string;
    /**
     * Accessible name of the language switcher. Without it the runtime says "Language". Optional, added in schema 1.
     */
    language?: string;
    /**
     * Notice in an opt-out region that the browser's Global Privacy Control signal was honoured, shown once with the close button. Without it there is no notice. Optional, added in schema 1 (0028).
     */
    gpc?: string;
    /**
     * Settings layer: shown beside the necessary category in place of a switch. Without it the runtime shows "Always on". Optional, added in schema 1.
     */
    alwaysOn?: string;
    /**
     * Settings layer: how many services a category has, ahead of their names. One form per plural category the locale needs (Intl.PluralRules), each `<category>:<text>` with {count}, joined by |, for example `one:{count} service|other:{count} services`. `other` is the fallback for a category without a form. Without it the row shows the names only. Optional, added in schema 1.
     */
    serviceCount?: string;
    /**
     * Text of the {privacyPolicy} link and of each service's privacy policy link. Without it the link shows the URL's host.
     */
    privacyPolicy?: string;
    /**
     * Text of the {imprint} link. Without it the link shows the URL's host.
     */
    imprint?: string;
    /**
     * Cookie information: heading of the column with cookie and storage key names.
     */
    cookieName?: string;
    /**
     * Cookie information: heading of the column that says cookie, localStorage or sessionStorage.
     */
    cookieType?: string;
    /**
     * Cookie information: heading of the column with how long an entry is kept.
     */
    cookieRetention?: string;
    /**
     * Cookie information: retention of an entry that ends with the browser session.
     */
    cookieSession?: string;
    /**
     * Cookie information: retention of a localStorage entry, kept until it is deleted.
     */
    cookiePersistent?: string;
    /**
     * Cookie information: label of a service's vendor.
     */
    cookieProvider?: string;
    /**
     * Cookie information: label of the visitor's consent ID.
     */
    consentId?: string;
    /**
     * Cookie information: label of the date of the visitor's current choice.
     */
    consentDate?: string;
    /**
     * Cookie information: shown instead of the consent ID before the visitor chose.
     */
    consentNone?: string;
    /**
     * Cookie information: label of the categories the visitor's current choice allows.
     */
    consentAllowed?: string;
    /**
     * Cookie information and the settings button: label of the button that opens the settings layer after a choice.
     */
    consentChange?: string;
    /**
     * Cookie information: heading of the entry for crumb's own storage under the necessary category, the choice in the cookie crumb and on TCF projects the TC string in crumb-tcf. Optional, added in schema 1.
     */
    cookieChoices?: string;
    /**
     * Cookie information: what the storage under cookieChoices is for. Optional, added in schema 1.
     */
    cookieChoicesDescription?: string;
  };
  links?: {
    privacyPolicy?: string;
    imprint?: string;
    /**
     * TCF projects with cookieDomain: the page with information about the group of sites that share the TC string, linked from the group-scope notice (TCF Policy Appendix B C(b)(VII), D(c)(II)). Optional, added in schema 1 (0023).
     */
    group?: string;
  };
  /**
   * One entry per category of the config.
   */
  categories: {
    [k: string]: CategoryText;
  };
  /**
   * One entry per service of the config.
   */
  services: {
    [k: string]: ServiceText;
  };
  tcf?: TcfTexts;
}
export interface CategoryText {
  name: string;
  description: string;
}
export interface ServiceText {
  name: string;
  vendor: string;
  description: string;
  privacyPolicyUrl: string;
}
/**
 * Present on TCF projects: the GVL texts in this locale and the declarations of the selected vendors.
 */
export interface TcfTexts {
  labels: {
    /**
     * First layer text. {vendors} is replaced by the number of vendors.
     */
    intro: string;
    purposes: string;
    specialPurposes: string;
    features: string;
    specialFeatures: string;
    /**
     * Heading of the vendor list and text of the first layer's link to it.
     */
    vendors: string;
    /**
     * Label of a consent switch.
     */
    consent: string;
    /**
     * Label of a legitimate interest switch; switching it off objects.
     */
    legitimateInterest: string;
    /**
     * Retention after a purpose's name. {days} is replaced by the days the vendor keeps data for it.
     */
    retention: string;
    /**
     * {days} is replaced by the vendor's longest cookie lifetime in days.
     */
    cookies: string;
    /**
     * Shown for vendors that use device storage other than cookies.
     */
    otherStorage: string;
    dataCategories: string;
    /**
     * Text of the link to a vendor's legitimate interest claim.
     */
    legIntClaim: string;
    /**
     * How and how long crumb stores the TC string and the choices on the device (TCF Policy Appendix B D(c)(VII)). {days} is replaced by the longest storage duration in days. Optional, added in schema 1 (0023).
     */
    storage?: string;
    /**
     * First layer: how to open the settings again to change or withdraw the choices (Appendix B C(b)(VIII)). Optional, added in schema 1 (0023).
     */
    resurface?: string;
    /**
     * The notice of TCF Policy Appendix B(f): vendor choices cover purposes and special features only, special purposes cannot be objected to, and special features may be used for special purpose 1 regardless of the choice. Optional, added in schema 1 (0023).
     */
    specialPurposesNotice?: string;
    /**
     * First layer: text of the link that opens the legitimate interest controls. Optional, added in schema 1 (0023).
     */
    legitimateInterestLink?: string;
    /**
     * First layer and legitimate interest controls on projects with cookieDomain: the choices apply to the group of sites. {domain} is replaced by cookieDomain; the link to links.group follows it. Optional, added in schema 1 (0023).
     */
    groupScope?: string;
    /**
     * Text of the link to links.group. Optional, added in schema 1 (0023).
     */
    groupInfo?: string;
    /**
     * First layer text on projects with cookieDomain, in place of intro: its scope sentence names the group of sites instead of this website only. {vendors} is replaced by the number of vendors, {domain} by cookieDomain; the link to links.group follows it. Optional, added in schema 1 (0023).
     */
    groupIntro?: string;
    /**
     * Per purpose: how many vendors ask for consent. {count} is replaced by the number; opens those vendors. Optional, added in schema 1 (0023).
     */
    consentVendors?: string;
    /**
     * Per purpose: how many vendors rely on legitimate interest. {count} is replaced by the number; opens those vendors. Optional, added in schema 1 (0023).
     */
    legitimateInterestVendors?: string;
    /**
     * Shown after a vendor's cookie lifetime when the vendor refreshes its cookies (cookieRefresh). Optional, added in schema 1 (0023).
     */
    cookieRefresh?: string;
    /**
     * Text of the link to a vendor's device storage disclosure (deviceStorageDisclosureUrl). Optional, added in schema 1 (0023).
     */
    storageDisclosure?: string;
    /**
     * Heading of the Additional Consent section, which lists Google's ad tech providers apart from the TCF vendors. Optional, added in schema 1 (0023).
     */
    additionalConsent?: string;
    /**
     * Intro of the Additional Consent section. {providers} is replaced by the number of providers; also counted on the first layer. Optional, added in schema 1 (0023).
     */
    additionalConsentIntro?: string;
    /**
     * Shown when Google (vendor 755) is selected: how Google uses the data, with ads personalisation named, and the link to Google's privacy page (the vendor's privacyUrl). Optional, added in schema 1 (0023).
     */
    google?: string;
    /**
     * Label and placeholder of the field that filters the settings layer's partners by name. Without it the field is left out. Optional, added in schema 1.
     */
    vendorSearch?: string;
  };
  /**
   * GVL purposes by ID.
   */
  purposes: {
    [k: string]: TcfText;
  };
  /**
   * GVL special purposes by ID.
   */
  specialPurposes: {
    [k: string]: TcfText;
  };
  /**
   * GVL features by ID.
   */
  features: {
    [k: string]: TcfText;
  };
  /**
   * The GVL's standardTexts, translated by IAB Europe where a translation exists. Absent when the GVL has none. Optional, added in schema 1 (0023).
   */
  standardTexts?: {
    /**
     * IAB's standard text shown with the features: they serve only purposes the visitor has a choice about.
     */
    features: string;
  };
  /**
   * GVL special features by ID.
   */
  specialFeatures: {
    [k: string]: TcfText;
  };
  /**
   * GVL data categories by ID. Their illustrations are always empty.
   */
  dataCategories: {
    [k: string]: TcfText;
  };
  /**
   * The selected vendors that are in the GVL and not deleted, in ID order.
   */
  vendors: TcfVendor[];
  /**
   * Google's ad tech providers of the config's tcf.atps, in ID order, as Google's provider list names them. Present exactly when the config has atps. Optional, added in schema 1 (0023).
   */
  atps?: TcfAtp[];
}
export interface TcfText {
  name: string;
  description: string;
  illustrations: string[];
}
/**
 * One vendor as the GVL declares it, with its URLs in this locale's language where the vendor gives them.
 */
export interface TcfVendor {
  id: number;
  name: string;
  /**
   * Purposes on the legal basis of consent.
   */
  purposes: number[];
  /**
   * Purposes on the legal basis of legitimate interest.
   */
  legIntPurposes: number[];
  flexiblePurposes: number[];
  specialPurposes: number[];
  features: number[];
  specialFeatures: number[];
  /**
   * The GVL's dataDeclaration.
   */
  dataCategories: number[];
  /**
   * The GVL's dataRetention in days: a standard period, and periods per purpose and special purpose that override it.
   */
  retention: {
    standard: number | null;
    purposes: {
      [k: string]: number;
    };
    specialPurposes: {
      [k: string]: number;
    };
  };
  privacyUrl: string;
  legIntClaimUrl: string | null;
  /**
   * Null when the vendor uses no cookies.
   */
  cookieMaxAgeSeconds: number | null;
  cookieRefresh: boolean;
  usesNonCookieAccess: boolean;
  /**
   * The GVL's link to the vendor's device storage disclosure, a JSON file of what it stores, for how long and on which domains. Optional, added in schema 1 (0023): absent where the GVL gives none.
   */
  deviceStorageDisclosureUrl?: string;
}
/**
 * One Google ad tech provider for Additional Consent.
 */
export interface TcfAtp {
  id: number;
  name: string;
  privacyUrl: string;
}
/**
 * The TCF layer of a locale file. Purpose, feature and data category texts are the GVL's, translated by IAB Europe where a translation exists; the labels are crumb's.
 */
export interface TcfTexts1 {
  labels: {
    /**
     * First layer text. {vendors} is replaced by the number of vendors.
     */
    intro: string;
    purposes: string;
    specialPurposes: string;
    features: string;
    specialFeatures: string;
    /**
     * Heading of the vendor list and text of the first layer's link to it.
     */
    vendors: string;
    /**
     * Label of a consent switch.
     */
    consent: string;
    /**
     * Label of a legitimate interest switch; switching it off objects.
     */
    legitimateInterest: string;
    /**
     * Retention after a purpose's name. {days} is replaced by the days the vendor keeps data for it.
     */
    retention: string;
    /**
     * {days} is replaced by the vendor's longest cookie lifetime in days.
     */
    cookies: string;
    /**
     * Shown for vendors that use device storage other than cookies.
     */
    otherStorage: string;
    dataCategories: string;
    /**
     * Text of the link to a vendor's legitimate interest claim.
     */
    legIntClaim: string;
    /**
     * How and how long crumb stores the TC string and the choices on the device (TCF Policy Appendix B D(c)(VII)). {days} is replaced by the longest storage duration in days. Optional, added in schema 1 (0023).
     */
    storage?: string;
    /**
     * First layer: how to open the settings again to change or withdraw the choices (Appendix B C(b)(VIII)). Optional, added in schema 1 (0023).
     */
    resurface?: string;
    /**
     * The notice of TCF Policy Appendix B(f): vendor choices cover purposes and special features only, special purposes cannot be objected to, and special features may be used for special purpose 1 regardless of the choice. Optional, added in schema 1 (0023).
     */
    specialPurposesNotice?: string;
    /**
     * First layer: text of the link that opens the legitimate interest controls. Optional, added in schema 1 (0023).
     */
    legitimateInterestLink?: string;
    /**
     * First layer and legitimate interest controls on projects with cookieDomain: the choices apply to the group of sites. {domain} is replaced by cookieDomain; the link to links.group follows it. Optional, added in schema 1 (0023).
     */
    groupScope?: string;
    /**
     * Text of the link to links.group. Optional, added in schema 1 (0023).
     */
    groupInfo?: string;
    /**
     * First layer text on projects with cookieDomain, in place of intro: its scope sentence names the group of sites instead of this website only. {vendors} is replaced by the number of vendors, {domain} by cookieDomain; the link to links.group follows it. Optional, added in schema 1 (0023).
     */
    groupIntro?: string;
    /**
     * Per purpose: how many vendors ask for consent. {count} is replaced by the number; opens those vendors. Optional, added in schema 1 (0023).
     */
    consentVendors?: string;
    /**
     * Per purpose: how many vendors rely on legitimate interest. {count} is replaced by the number; opens those vendors. Optional, added in schema 1 (0023).
     */
    legitimateInterestVendors?: string;
    /**
     * Shown after a vendor's cookie lifetime when the vendor refreshes its cookies (cookieRefresh). Optional, added in schema 1 (0023).
     */
    cookieRefresh?: string;
    /**
     * Text of the link to a vendor's device storage disclosure (deviceStorageDisclosureUrl). Optional, added in schema 1 (0023).
     */
    storageDisclosure?: string;
    /**
     * Heading of the Additional Consent section, which lists Google's ad tech providers apart from the TCF vendors. Optional, added in schema 1 (0023).
     */
    additionalConsent?: string;
    /**
     * Intro of the Additional Consent section. {providers} is replaced by the number of providers; also counted on the first layer. Optional, added in schema 1 (0023).
     */
    additionalConsentIntro?: string;
    /**
     * Shown when Google (vendor 755) is selected: how Google uses the data, with ads personalisation named, and the link to Google's privacy page (the vendor's privacyUrl). Optional, added in schema 1 (0023).
     */
    google?: string;
    /**
     * Label and placeholder of the field that filters the settings layer's partners by name. Without it the field is left out. Optional, added in schema 1.
     */
    vendorSearch?: string;
  };
  /**
   * GVL purposes by ID.
   */
  purposes: {
    [k: string]: TcfText;
  };
  /**
   * GVL special purposes by ID.
   */
  specialPurposes: {
    [k: string]: TcfText;
  };
  /**
   * GVL features by ID.
   */
  features: {
    [k: string]: TcfText;
  };
  /**
   * The GVL's standardTexts, translated by IAB Europe where a translation exists. Absent when the GVL has none. Optional, added in schema 1 (0023).
   */
  standardTexts?: {
    /**
     * IAB's standard text shown with the features: they serve only purposes the visitor has a choice about.
     */
    features: string;
  };
  /**
   * GVL special features by ID.
   */
  specialFeatures: {
    [k: string]: TcfText;
  };
  /**
   * GVL data categories by ID. Their illustrations are always empty.
   */
  dataCategories: {
    [k: string]: TcfText;
  };
  /**
   * The selected vendors that are in the GVL and not deleted, in ID order.
   */
  vendors: TcfVendor[];
  /**
   * Google's ad tech providers of the config's tcf.atps, in ID order, as Google's provider list names them. Present exactly when the config has atps. Optional, added in schema 1 (0023).
   */
  atps?: TcfAtp[];
}
/**
 * Returned by GET /api/scanner/jobs to a worker, or handed to the Cloudflare driver.
 */
export interface ScanJob {
  job: Ulid;
  project: ProjectKey;
  /**
   * The pointer file p_<projectKey>.js the site embeds.
   */
  configUrl: string;
  /**
   * Sitemap pages, then start URLs, at most maxPages.
   *
   * @minItems 1
   */
  pages: [string, ...string[]];
  maxPages: number;
  /**
   * @minItems 1
   */
  passes: [ScanPass, ...ScanPass[]];
}
/**
 * Posted to POST /api/scanner/results, signed with HMAC-SHA256 over the raw body in X-Crumb-Signature.
 */
export interface ScanResult {
  job: Ulid;
  driver: Driver;
  startedAt: string;
  finishedAt: string;
  /**
   * One entry per page and pass that loaded.
   */
  pages: PageScan[];
  errors: ScanError[];
}
export interface PageScan {
  url: string;
  pass: ScanPass;
  /**
   * Every cookie in the browser context after the page settled, first and third party.
   */
  cookies: FoundCookie[];
  /**
   * localStorage and sessionStorage keys of the page origin.
   */
  storage: FoundStorage[];
  /**
   * Requests to hosts other than the page host, one entry per host and initiator.
   */
  requests: FoundRequest[];
}
/**
 * Never the value.
 */
export interface FoundCookie {
  name: string;
  /**
   * As the browser reports it: a leading dot for domain cookies.
   */
  domain: string;
  path: string;
  /**
   * Seconds from when the page settled to expiry, rounded down. Null for a session cookie.
   */
  lifetime: number | null;
  httpOnly: boolean;
  secure: boolean;
  sameSite: "Strict" | "Lax" | "None";
}
export interface FoundStorage {
  type: StorageType;
  key: string;
}
export interface FoundRequest {
  /**
   * Hostname without port.
   */
  host: string;
  /**
   * URL of the script that started the request, where the browser reports one.
   */
  initiator: string | null;
}
export interface ScanError {
  url: string | null;
  pass: ScanPass | null;
  message: string;
}
