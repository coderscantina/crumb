import type { Mode, Policy, Region } from "./contract.ts";

/** EU members plus Iceland, Liechtenstein and Norway. */
const EEA: string[] = "ATBEBGHRCYCZDKEEFIFRDEGRHUIEITLVLTLUMTNLPLPTROSKSIESSEISLINO".match(/../g) ?? [];
const REGION = /^([A-Z]{2}|EEA|US-[A-Z]{2})$/;

/** Reads a region signal, or null when it is missing or not a region key. */
export function readRegion(signal: unknown): Region | null {
  const region = typeof signal === "string" ? signal.toUpperCase() : "";
  return REGION.test(region) ? region : null;
}

/**
 * The mode for a region: the region's own override, then its country's, then its group's (EEA, UK), then the default.
 * Without a region signal it is opt-in, whatever the default.
 */
export function modeFor(policy: Policy, region: Region | null): Mode {
  if (!region) return "opt-in";
  const country = region.slice(0, 2);
  const group = country === "GB" ? "UK" : EEA.includes(country) ? "EEA" : "";
  return policy.regions[region] ?? policy.regions[country] ?? policy.regions[group] ?? policy.default;
}


/**
 * The first language tag a project offers, matched on its first two letters, else the project default.
 * Norwegian Bokmål (`nb`) and Nynorsk (`nn`) use the project's Norwegian (`no`).
 */
export function pickLocale<L extends string>(available: readonly L[], tags: readonly string[], fallback: L): L {
  for (const tag of tags) {
    const code = tag.slice(0, 2).toLowerCase();
    const found = available.find((offered) => offered === (code === "nb" || code === "nn" ? "no" : code));
    if (found) return found;
  }
  return fallback;
}
