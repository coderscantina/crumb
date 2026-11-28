import type { Service } from "./contract.ts";

/**
 * Deletes the cookies and storage keys a service lists, after the visitor revoked it.
 * Reaches first-party cookies on this host and its parent domains; HttpOnly and third-party cookies are out of reach.
 */
export function erase(service: Service): void {
  const labels = location.hostname.split(".");
  const domains = ["", ...labels.slice(0, -1).map((_, i) => `; domain=${labels.slice(i).join(".")}`)];
  for (const cookie of document.cookie.split("; ")) {
    const name = cookie.split("=")[0] ?? "";
    if (!service.cookies.some((pattern) => matches(pattern.name, name))) continue;
    for (const domain of domains) document.cookie = `${name}=; max-age=0; path=/${domain}`;
  }
  for (const { type, key } of service.storage) {
    try {
      const store = type === "local" ? localStorage : sessionStorage;
      for (const name of Object.keys(store)) if (matches(key, name)) store.removeItem(name);
    } catch {
      // Storage is unavailable in this context, so there is nothing to delete.
    }
  }
}

/** Exact name, or a prefix ending in *. */
export function matches(pattern: string, name: string): boolean {
  return pattern.endsWith("*") ? name.startsWith(pattern.slice(0, -1)) : name === pattern;
}
