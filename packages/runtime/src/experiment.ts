import type { Experiment, Variant } from "./contract.ts";
import type { Stored } from "./state.ts";

/**
 * The banner variant a visitor sees in a running experiment, from the consent ID alone: FNV-1a over the experiment id
 * and the consent ID, read as a share of 2^32. The same visitor keeps the same variant for one experiment, and each
 * experiment splits visitors anew. A visitor whose stored choice predates the experiment keeps the main banner.
 */
export function assign(experiment: Experiment, stored: Stored | null, consentId: string): Variant | undefined {
  if (stored && stored.version < experiment.since) return undefined;
  let hash = 2166136261;
  for (const char of experiment.id + consentId) hash = Math.imul(hash ^ char.charCodeAt(0), 16777619);
  return hash >>> 0 < experiment.split * 42949673 ? "b" : "a";
}
