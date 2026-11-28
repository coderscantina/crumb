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
}
