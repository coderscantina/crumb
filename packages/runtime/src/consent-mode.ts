import type { Config, ConsentModeSignal, Service } from "./contract.ts";
import type { CrumbGlobals } from "./types.ts";

const SIGNALS = [
  "ad_storage",
  "ad_user_data",
  "ad_personalization",
  "analytics_storage",
  "functionality_storage",
  "personalization_storage",
  "security_storage",
] as const satisfies ConsentModeSignal[];

/**
 * Pushes Google Consent Mode v2 signals to the dataLayer: granted when an allowed service lists the signal.
 * Projects with ad services also get Microsoft UET's consent mode in its own queue.
 * `default` runs before any Google tag, `update` after each change. On TCF projects the ad signals stay denied here;
 * the TCF module grants them from the visitor's TCF choices.
 */
export function consentMode(command: "default" | "update", config: Config, allows: (service: Service) => boolean): void {
  const granted = new Set(config.services.filter(allows).flatMap((service) => service.consentMode));
  const layer = ((self as CrumbGlobals).dataLayer ??= []);
  // Google tags only read Arguments objects from the dataLayer, not arrays.
  function gtag(_command: "consent", _type: string, _signals: Record<string, string>): void {
    layer.push(arguments);
  }
  gtag("consent", command, Object.fromEntries(SIGNALS.map((signal) => [signal, granted.has(signal) && !(config.tcf && signal.startsWith("ad_")) ? "granted" : "denied"])));
  // Microsoft UET consent mode reads only ad_storage. It follows the categories, also on TCF projects.
  if (config.services.some(uet)) {
    const uetq = ((self as CrumbGlobals).uetq ??= []);
    uetq.push("consent", command, { ad_storage: config.services.some((service) => uet(service) && allows(service)) ? "granted" : "denied" });
  }
}

/** A service that loads Microsoft UET, or any service that stores ad cookies. */
function uet(service: Service): boolean {
  return service.consentMode.includes("ad_storage") || service.hosts.includes("bat.bing.com");
}
