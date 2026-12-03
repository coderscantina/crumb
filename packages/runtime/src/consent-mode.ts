import type { Config, ConsentModeSignal, Service } from "./contract.ts";
import type { CrumbGlobals } from "./types.ts";

// Split from one string, which takes fewer bytes than an array of seven.
const SIGNALS = "ad_storage ad_user_data ad_personalization analytics_storage functionality_storage personalization_storage security_storage".split(" ") as ConsentModeSignal[];

/**
 * Pushes Google Consent Mode v2 signals to the dataLayer: granted when a service the visitor's categories allow lists
 * the signal. `default` runs before any Google tag, `update` after each change. On TCF projects the ad signals stay
 * denied here; the TCF core grants them from the visitor's TCF choices. In advanced mode Google tags run before a
 * choice with every signal denied, so the default also turns on `ads_data_redaction`. crumb never sets
 * `url_passthrough`.
 */
export function consentMode(command: "default" | "update", config: Config, consents: (service: Service) => boolean): void {
  const granted = new Set(config.services.filter(consents).flatMap((service) => service.consentMode));
  const layer = ((self as CrumbGlobals).dataLayer ??= []);
  // Google tags only read Arguments objects from the dataLayer, not arrays.
  function gtag(..._command: ["consent", string, Record<string, string>] | ["set", string, boolean]): void {
    layer.push(arguments);
  }
  gtag("consent", command, Object.fromEntries(SIGNALS.map((signal) => [signal, granted.has(signal) && !(config.tcf && signal.startsWith("ad_")) ? "granted" : "denied"])));
  if (command === "default" && config.consentMode === "advanced") gtag("set", "ads_data_redaction", true);
}
