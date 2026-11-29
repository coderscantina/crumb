/**
 * Validates every fixture against its schema entry and checks the references between fixtures.
 * Documents under invalid/<Name>/ must fail. Also fails when contract.ts is out of date with the schema.
 */
import { Glob } from "bun";
import type { Config } from "../../runtime/src/contract.ts";
import { deployments, fixtureDirectories, readConfigs } from "../src/fixtures.ts";
import { paths } from "../src/paths.ts";
import { type DocumentName, documentNames, schemaErrors } from "../src/schema.ts";
import { generateContract } from "./types.ts";

const problems: string[] = [];
let count = 0;

async function* files(pattern: string) {
  for await (const file of new Glob(pattern).scan(paths.fixtures)) {
    count++;
    yield { file, data: await Bun.file(`${paths.fixtures}/${file}`).json() };
  }
}

for (const [directory, name] of Object.entries(fixtureDirectories)) {
  for await (const { file, data } of files(`${directory}/**/*.json`)) {
    problems.push(...schemaErrors(name, data).map((error) => `${file}: ${error}`));
  }
}

for (const name of documentNames) {
  for await (const { file, data } of files(`invalid/${name}/*.json`)) {
    if (schemaErrors(name satisfies DocumentName, data).length === 0) problems.push(`${file}: valid, but must fail`);
  }
}

const configs = await readConfigs().catch((error: Error) => {
  problems.push(error.message);
  return new Map<string, Config>();
});
const byProject = new Map([...configs.values()].map((config) => [config.project, config]));
const optional = (config: Config) => config.categories.filter((c) => c.key !== "necessary").map((c) => c.key);
const sameKeys = (a: string[], b: string[]) => [...a].sort().join() === [...b].sort().join();

for (const [name, config] of configs) {
  const categories = config.categories.map((c) => c.key);
  const services = config.services.map((s) => s.key);
  if (new Set(categories).size !== categories.length) problems.push(`configs/${name}: duplicate category key`);
  if (new Set(services).size !== services.length) problems.push(`configs/${name}: duplicate service key`);
  for (const service of config.services) {
    if (!categories.includes(service.category)) problems.push(`configs/${name}: ${service.key} has unknown category ${service.category}`);
    if (service.tcfVendor !== null && !config.tcf?.vendors.includes(service.tcfVendor)) {
      problems.push(`configs/${name}: ${service.key} has TCF vendor ${service.tcfVendor} outside tcf.vendors`);
    }
  }
  for (const script of config.scripts ?? []) {
    if (!services.includes(script.service)) problems.push(`configs/${name}: a managed script names the unknown service ${script.service}`);
  }
  if (!config.locales.available.includes(config.locales.default)) problems.push(`configs/${name}: default locale not available`);
  for (const locale of config.locales.available) {
    const file = Bun.file(`${paths.fixtures}/locales/${name}/${locale}.json`);
    if (!(await file.exists())) {
      problems.push(`locales/${name}/${locale}.json: missing`);
      continue;
    }
    const texts = await file.json();
    if (texts.locale !== locale) problems.push(`locales/${name}/${locale}.json: locale is ${texts.locale}`);
    if (!sameKeys(Object.keys(texts.categories), categories)) problems.push(`locales/${name}/${locale}.json: categories differ from the config`);
    if (!sameKeys(Object.keys(texts.services), services)) problems.push(`locales/${name}/${locale}.json: services differ from the config`);
    if (!texts.tcf !== !config.tcf) problems.push(`locales/${name}/${locale}.json: has a tcf section exactly when the config has tcf`);
    for (const vendor of texts.tcf?.vendors ?? []) {
      if (!config.tcf?.vendors.includes(vendor.id)) problems.push(`locales/${name}/${locale}.json: vendor ${vendor.id} outside tcf.vendors`);
    }
    const atps: { id: number }[] = texts.tcf?.atps ?? [];
    if (atps.map((atp) => atp.id).join() !== (config.tcf?.atps ?? []).join()) {
      problems.push(`locales/${name}/${locale}.json: tcf.atps differ from the config's tcf.atps`);
    }
    if (config.tcf && config.cookieDomain && !texts.links?.group) {
      problems.push(`locales/${name}/${locale}.json: a TCF project with cookieDomain needs links.group`);
    }
  }
}

for await (const { file, data } of files("beacons/*.json")) {
  count--;
  const config = byProject.get(data.project);
  if (!config) problems.push(`${file}: no fixture config for project ${data.project}`);
  else if (data.version !== config.version) problems.push(`${file}: version ${data.version}, config has ${config.version}`);
  else if (!sameKeys(Object.keys(data.choices), optional(config))) problems.push(`${file}: choices differ from the config's categories`);
  else if (typeof data.acString === "string") {
    const [, consented = "", disclosed = ""] = data.acString.split("~");
    const ids = [...consented.split("."), ...disclosed.slice("dv.".length).split(".")].filter(Boolean).map(Number);
    const atps = config.tcf?.atps ?? [];
    if (new Set(ids).size !== ids.length || !sameKeys(ids.map(String), atps.map(String))) {
      problems.push(`${file}: acString must name every ATP of the config's tcf.atps exactly once`);
    }
  }
}

for (const { host, config } of deployments) {
  const job = await Bun.file(`${paths.fixtures}/scan-jobs/${host}.json`).json();
  const expected = await Bun.file(`${paths.fixtures}/expected/${host}.json`).json();
  if (job.project !== configs.get(config)?.project) problems.push(`scan-jobs/${host}.json: project is not ${config}'s`);
  if (expected.job !== job.job) problems.push(`expected/${host}.json: job id differs from its scan job`);
}

if ((await Bun.file(paths.contract).text()) !== (await generateContract())) {
  problems.push("packages/runtime/src/contract.ts is out of date. Run `bun run types`.");
}

for (const problem of problems) console.error(problem);
console.log(`${count} fixtures, ${problems.length} problems`);
process.exit(problems.length ? 1 : 0);
