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
 * One of the 24 official EU languages.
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
  | "pl"
  | "pt"
  | "ro"
  | "sk"
  | "sl"
  | "sv";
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
   * Where a small button that reopens the settings layer shows after the visitor chose. Absent: no button.
   */
  floatingButton?: "bottom-left" | "bottom-right";
};
export type Color = string;
export type Length = string;
/**
 * A lowercase hostname with at least two labels, without a port.
 */
export type Hostname = string;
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
  sharing?: Sharing;
  /**
   * Null on projects without TCF. The runtime then loads no TCF code.
   */
  tcf: TcfConfig | null;
  experiment?: Experiment;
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
   * Days after any choice before the banner asks again, and how long the consent cookie lives. Chromium caps cookies at 400 days. The runtime uses 365 when absent.
   */
  consentLifetimeDays?: number;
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
}
/**
 * How one choice reaches the project's other hosts. Absent when the project shares nothing.
 */
export interface Sharing {
  /**
   * Parent domain the consent cookie is stored on, so its subdomains share one choice. Never a public suffix. The runtime uses it only on hosts under it.
   */
  cookieDomain?: string;
  /**
   * Domains links hand the stored choice to, in a crumb query parameter. The receiving runtime adopts it only when the referrer is one of them.
   */
  handoff?: Hostname[];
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
}
/**
 * Present while the project runs a banner experiment, absent otherwise: variant b against the main banner (variant a). The runtime picks the variant from a hash of the experiment id and the consent ID, so it needs no storage of its own. theme is variant b's, with the main banner's custom CSS; its texts are full locale files at <locales.base><locale>.b.json.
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
/**
 * Sent by the runtime with navigator.sendBeacon after each choice. No cookies, no auth. The server adds the timestamp, the truncated IP and the browser family.
 */
export interface Beacon {
  project: ProjectKey;
  /**
   * The config version the visitor answered.
   */
  version: number;
  consentId: ConsentId;
  choices: Choices;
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
  variant?: Variant;
}
/**
 * One entry per non-necessary category of the config: true when accepted.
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
     * Text of the {privacyPolicy} link and of each service's privacy policy link. Without it the link shows the URL's host.
     */
    privacyPolicy?: string;
    /**
     * Text of the {imprint} link. Without it the link shows the URL's host.
     */
    imprint?: string;
    /**
     * Accessible name of the floating button that reopens the settings layer. Without it the button uses settings.
     */
    cookieSettings?: string;
  };
  links?: {
    privacyPolicy?: string;
    imprint?: string;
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
