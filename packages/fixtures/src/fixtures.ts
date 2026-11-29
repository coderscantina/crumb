import { Glob } from "bun";
import { join } from "node:path";
import type { Config } from "../../runtime/src/contract.ts";
import { paths } from "./paths.ts";
import { type DocumentName, type Documents, schemaErrors, validator } from "./schema.ts";

/**
 * A fixture site served under a host with one fixture config.
 * Each one has a scan job in scan-jobs/<host>.json and its expected result in expected/<host>.json.
 */
export interface Deployment {
  host: string;
  site: string;
  config: string;
}

export const deployments = [
  { host: "shop.localhost", site: "shop", config: "opt-in-eu" },
  { host: "blog.localhost", site: "blog", config: "opt-out-us-ca" },
  { host: "blog-tcf.localhost", site: "blog", config: "tcf" },
  { host: "managed.localhost", site: "managed", config: "managed-scripts" },
] as const satisfies Deployment[];

/**
 * Hosts that are served like deployments but not scanned: a scan ignores crumb's own cookie and has no pass for a
 * reject, and the scanned deployments already cover their pages.
 *
 * - Two subdomains of shared.localhost that share one consent (decision 0021).
 * - TCF certification readiness (decision 0023): the blog with Google's ad tag left to TCF, publisher restrictions
 *   and ad tech providers; two more subdomains of shared.localhost with a TCF project whose TC string is shared;
 *   the shop with advanced Consent Mode.
 */
export const unscannedHosts = [
  { host: "www.shared.localhost", site: "shop", config: "shared-domain" },
  { host: "shop.shared.localhost", site: "shop", config: "shared-domain" },
  { host: "ads-tcf.localhost", site: "blog", config: "tcf-google" },
  { host: "news.shared.localhost", site: "blog", config: "tcf-shared-domain" },
  { host: "tv.shared.localhost", site: "blog", config: "tcf-shared-domain" },
  { host: "advanced.localhost", site: "shop", config: "consent-mode-advanced" },
] as const satisfies Deployment[];

/** Which document type each fixture directory holds. invalid/<Name>/ holds documents that must fail. */
export const fixtureDirectories = {
  configs: "Config",
  beacons: "Beacon",
  locales: "LocaleFile",
  "scan-jobs": "ScanJob",
  expected: "ScanResult",
} as const satisfies Record<string, DocumentName>;

/** Reads a fixture and validates it, so callers get a typed document or an error naming the file. */
export async function readFixture<Name extends DocumentName>(name: Name, path: string): Promise<Documents[Name]> {
  const data: unknown = await Bun.file(join(paths.fixtures, path)).json();
  if (validator(name)(data)) return data;
  throw new Error(`${path} is not a valid ${name}:\n${schemaErrors(name, data).join("\n")}`);
}

export async function readConfigs(): Promise<Map<string, Config>> {
  const configs = new Map<string, Config>();
  for await (const file of new Glob("configs/*.json").scan(paths.fixtures)) {
    configs.set(file.slice("configs/".length, -".json".length), await readFixture("Config", file));
  }
  return configs;
}
