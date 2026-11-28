import type { Config } from "./contract.ts";

/** Name of the consent cookie and of its localStorage mirror. */
export const NAME = "crumb";
const DAY = 86400;
/** How long the browser keeps a choice. Chromium caps cookies at 400 days; rejects are asked again sooner by policy. */
const MAX_AGE = 365 * DAY;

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

/** Reads the cookie, then the localStorage mirror for browsers that dropped the cookie. */
export function read(): Stored | null {
  return parse(document.cookie.match(/(?:^|; )crumb=([^;]*)/)?.[1]) ?? parse(attempt(() => localStorage.getItem(NAME)));
}

export function write(stored: Stored): void {
  const value = serialize(stored);
  document.cookie = `${NAME}=${value}; path=/; max-age=${MAX_AGE}; samesite=lax${location.protocol === "https:" ? "; secure" : ""}`;
  attempt(() => localStorage.setItem(NAME, value));
}

/**
 * Whether the banner asks again: without a stored choice, when the consent scope changed since,
 * or when the visitor rejected a category and the policy's re-ask wait has passed. `now` is in Unix seconds.
 */
export function asks(stored: Stored | null, config: Config, now: number): boolean {
  if (!stored || stored.scope !== config.scopeVersion) return true;
  const rejected = config.categories.some((category) => category.key !== "necessary" && !stored.accepted.includes(category.key));
  return rejected && now - stored.at >= config.policy.reaskAfterRejectDays * DAY;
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
