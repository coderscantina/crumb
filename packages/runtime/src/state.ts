import type { Config, Policy } from "./contract.ts";

/** Name of the consent cookie and of its localStorage mirror, unless the config names its own (`state`). */
export const NAME = "crumb";
const DAY = 86400;

/**
 * Days until a choice that accepted every category is asked again, 365 unless the policy says otherwise. Also how
 * long the browser keeps a choice: no choice is used past it, and rejects are asked again sooner by policy. The
 * schema allows up to 396 days, under the 400 Chromium caps cookies at.
 */
export function keepDays(policy: Policy): number {
  return policy.reaskAfterAcceptDays ?? 365;
}

/**
 * A stored choice. `at` is in Unix seconds, `accepted` holds category keys and `@<key>` per service accepted on its
 * own, `gpc` says whether the browser sent a GPC signal when the visitor made it.
 */
export interface Stored {
  id: string;
  scope: number;
  version: number;
  at: number;
  accepted: string[];
  gpc: boolean;
}

/** The name a project stores its choice under: the config's `state` on a test environment, else crumb. */
export const stateName = (config: Pick<Config, "state">): string => config.state ?? NAME;

/**
 * `<consentId>.<scopeVersion>.<version>.<at>.<accepted keys joined by +>.<project key>.<1 with GPC, else 0>`. Keys
 * never contain ., + or @.
 */
export function serialize(stored: Stored, project: string): string {
  return [stored.id, stored.scope, stored.version, stored.at, stored.accepted.join("+"), project, +stored.gpc].join(".");
}

/**
 * Reads a value written for `project`. A value of another project, which shares the origin or the cookie domain or
 * had the site before, is no choice here, since its scope versions count another project's publishes. Neither is a
 * value from before the project key was stored, since nothing tells whose it was: the banner asks again.
 */
export function parse(value: string | null | undefined, project: string): Stored | null {
  const [id = "", scope = "", version = "", at = "", accepted, key, gpc] = (value ?? "").split(".");
  if (!/^[0-9a-f-]{36}$/.test(id) || key !== project) return null;
  return { id, scope: +scope, version: +version, at: +at, accepted: accepted ? accepted.split("+") : [], gpc: gpc === "1" };
}

/**
 * Reads the project's newest choice from the cookies and, unless consent is shared across subdomains (`cookieDomain`),
 * from the localStorage mirror for browsers that dropped the cookie. A host's own cookie can sit beside the shared
 * one from before sharing was turned on or after it was turned off, so the newest wins.
 */
export function read(config: Pick<Config, "cookieDomain" | "state" | "project">): Stored | null {
  const state = stateName(config);
  const values = document.cookie.split("; ").map((cookie) => cookie.split("=")).map(([name, value]) => (name === state ? value : ""));
  if (!config.cookieDomain) values.push(attempt(() => localStorage.getItem(state)) ?? "");
  return values
    .map((value) => parse(value, config.project))
    .reduce<Stored | null>((newest, stored) => (stored && stored.at >= (newest?.at ?? 0) ? stored : newest), null);
}

/**
 * Writes the project's cookie for `days` days, for every subdomain of `cookieDomain` when given. A browser drops that
 * cookie on a page outside the domain or for a public suffix; then, as without a domain, the page's host keeps its own
 * cookie and its localStorage mirror.
 */
export function write(stored: Stored, days: number, config: Pick<Config, "cookieDomain" | "state" | "project">): void {
  const { cookieDomain } = config;
  const state = stateName(config);
  const value = serialize(stored, config.project);
  const set = (scope: string): unknown =>
    (document.cookie = `${state}=${value}; path=/; max-age=${days * DAY}; samesite=lax${scope}${location.protocol === "https:" ? "; secure" : ""}`);
  if (cookieDomain) set(`; domain=${cookieDomain}`);
  if (!cookieDomain || !document.cookie.includes(value)) {
    set("");
    attempt(() => localStorage.setItem(state, value));
  }
}

/**
 * Whether the banner asks again: without a stored choice, when the consent scope changed since, or when the policy's
 * wait has passed, which is one wait after a choice that declined any category and another after one that accepted
 * them all. `now` is in Unix seconds.
 */
export function asks(stored: Stored | null, { scopeVersion, categories, policy }: Config, now: number): boolean {
  if (!stored || stored.scope !== scopeVersion) return true;
  const rejected = categories.some((category) => category.key !== "necessary" && !stored.accepted.includes(category.key));
  return now - stored.at >= (rejected ? policy.reaskAfterRejectDays : keepDays(policy)) * DAY;
}

/** A random v4 UUID. crypto.randomUUID needs a secure context, getRandomValues does not. */
export function uuid(): string {
  const bytes = crypto.getRandomValues(new Uint8Array(16));
  bytes[6] = bytes[6]! & 15 | 64;
  bytes[8] = bytes[8]! & 63 | 128;
  const hex = Array.from(bytes, (byte) => (byte | 256).toString(16).slice(1)).join("");
  return hex.replace(/^(.{8})(.{4})(.{4})(.{4})/, "$1-$2-$3-$4-");
}

/** localStorage throws in some sandboxed frames and privacy modes. */
function attempt<T>(use: () => T): T | undefined {
  try {
    return use();
  } catch {
    return undefined;
  }
}
