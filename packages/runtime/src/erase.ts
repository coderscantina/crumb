import type { Service } from "./contract.ts";

/**
 * Deletes the cookies and storage keys a service lists, after the visitor revoked it.
 * Reaches first-party cookies on this host and its parent domains; HttpOnly and third-party cookies are out of reach.
 */
export function erase(service: Service): void {
  for (const cookie of document.cookie.split("; ")) {
    const name = cookie.split("=")[0]!;
    if (!service.cookies.some((pattern) => matches(pattern.name, name))) continue;
    const expired = `${name}=; max-age=0; path=/`;
    document.cookie = expired;
    location.hostname.split(".").forEach((_, i, labels) => (document.cookie = `${expired}; domain=${labels.slice(i).join(".")}`));
  }
  for (const { type, key } of service.storage) {
    try {
      const store = self[`${type}Storage`];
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
