import type { Config } from "./contract.ts";

/** Name of the consent cookie and of its localStorage mirror. */
export const NAME = "crumb";
const DAY = 86400;
/** Days a choice lasts when the policy sets none. Chromium caps cookies at 400 days; rejects are asked again sooner by policy. */
const LIFETIME = 365;

/** A stored choice. `at` is in Unix seconds. */
export interface Stored {
  id: string;
  scope: number;
  version: number;
  at: number;
  accepted: string[];
}

/** `<consentId>.<scopeVersion>.<version>.<at>.<accepted keys joined by +>`. Keys never contain . or +. */
export function serialize(stored: Stored): string {
  return [stored.id, stored.scope, stored.version, stored.at, stored.accepted.join("+")].join(".");
}

export function parse(value: string | null | undefined): Stored | null {
  const [id = "", scope, version, at, accepted] = (value ?? "").split(".");
  if (!/^[0-9a-f-]{36}$/.test(id) || accepted === undefined) return null;
  return { id, scope: Number(scope), version: Number(version), at: Number(at), accepted: accepted ? accepted.split("+") : [] };
}

/**
 * Reads the newest consent cookie, then the localStorage mirror for browsers that dropped the cookie.
 * A host-only cookie and one on the shared parent domain can both be present; the newer choice wins.
 */
export function read(): Stored | null {
  const cookies = Array.from(document.cookie.matchAll(/(?:^|; )crumb=([^;]*)/g), ([, value]) => parse(value));
  return newest(...cookies) ?? parse(attempt(() => localStorage.getItem(NAME)));
}

/** Stores a choice for the policy's consent lifetime, on the shared parent domain when this host is under it. */
export function write(stored: Stored, config: Config): void {
  const value = serialize(stored);
  const domain = config.sharing?.cookieDomain;
  const shared = domain && within(location.hostname, domain);
  // A host-only cookie from before the project shared its domain would shadow the shared one.
  if (shared) document.cookie = `${NAME}=; path=/; max-age=0`;
  document.cookie = `${NAME}=${value}; path=/; max-age=${lifetime(config) * DAY}; samesite=lax${shared ? `; domain=${domain}` : ""}${location.protocol === "https:" ? "; secure" : ""}`;
  attempt(() => localStorage.setItem(NAME, value));
}

/** The later of several choices. */
export function newest(...stored: (Stored | null)[]): Stored | null {
  return stored.reduce<Stored | null>((latest, next) => (next && (!latest || next.at > latest.at) ? next : latest), null);
}

/** Whether a host is a domain or one of its subdomains. */
export function within(host: string, domain: string): boolean {
  return host === domain || host.endsWith(`.${domain}`);
}

/**
 * Whether the banner asks again: without a stored choice, when the consent scope changed since, when the policy's
 * consent lifetime has passed, or when the visitor rejected a category and the re-ask wait has passed.
 * `now` is in Unix seconds.
 */
export function asks(stored: Stored | null, config: Config, now: number): boolean {
  if (!stored || stored.scope !== config.scopeVersion || now - stored.at >= lifetime(config) * DAY) return true;
  const rejected = config.categories.some((category) => category.key !== "necessary" && !stored.accepted.includes(category.key));
  return rejected && now - stored.at >= config.policy.reaskAfterRejectDays * DAY;
}

function lifetime(config: Config): number {
  return config.policy.consentLifetimeDays ?? LIFETIME;
}

/** A random v4 UUID. crypto.randomUUID needs a secure context, getRandomValues does not. */
export function uuid(): string {
  const bytes = crypto.getRandomValues(new Uint8Array(16));
  bytes[6] = (bytes[6] ?? 0) & 15 | 64;
  bytes[8] = (bytes[8] ?? 0) & 63 | 128;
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
