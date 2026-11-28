/**
 * Regenerates resources/data/open-cookie-database.json, the cookie catalogue the app matches scan findings against,
 * from the pinned Open Cookie Database checkout (Apache-2.0, attribution in NOTICE).
 *
 *   bun sources/checkout.ts && bun packages/scanner/scripts/open-cookie-database.ts
 *
 * One row per entry: [name, prefix, category, platform, controller, description, retention, privacy link].
 * `prefix` is 1 when the name matches every cookie that starts with it. The category is mapped onto crumb's keys.
 */
import { join } from "node:path";

const root = new URL("../../../", import.meta.url).pathname;
const manifest: { checkoutDir: string; sources: { name: string; repository: string; revision: string; license: string }[] } =
  await Bun.file(join(root, "sources/manifest.json")).json();
const source = manifest.sources.find((entry) => entry.name === "open-cookie-database");
if (!source) throw new Error("sources/manifest.json does not pin open-cookie-database");

const checkout = join(root, manifest.checkoutDir, source.name);
const head = (await Bun.$`git -C ${checkout} rev-parse HEAD`.text()).trim();
if (head !== source.revision) throw new Error(`${checkout} is at ${head}, the manifest pins ${source.revision}. Run bun sources/checkout.ts`);

interface Entry {
  category: string;
  cookie: string;
  description: string;
  retentionPeriod: string;
  dataController: string;
  privacyLink: string;
  wildcardMatch: string;
}

const categories: Record<string, string> = {
  Necessary: "necessary",
  Security: "necessary",
  Functional: "functional",
  Personalization: "functional",
  Analytics: "analytics",
  Marketing: "marketing",
};

const database: Record<string, Entry[]> = await Bun.file(join(checkout, "open-cookie-database.json")).json();
const rows = Object.entries(database).flatMap(([platform, entries]) =>
  entries
    .filter((entry) => entry.cookie.trim() !== "")
    .map((entry) => {
      const category = categories[entry.category];
      if (!category) throw new Error(`unknown Open Cookie Database category ${entry.category} on ${entry.cookie}`);
      return [
        entry.cookie.trim(),
        entry.wildcardMatch === "1" ? 1 : 0,
        category,
        platform,
        entry.dataController.trim(),
        entry.description.trim(),
        entry.retentionPeriod.trim(),
        entry.privacyLink.trim(),
      ] as const;
    }),
);
rows.sort((a, b) => a[0].localeCompare(b[0]) || a[3].localeCompare(b[3]));

const out = join(root, "resources/data/open-cookie-database.json");
const body = [
  "{",
  `  "source": ${JSON.stringify({ repository: source.repository, revision: source.revision, license: source.license })},`,
  '  "rows": [',
  rows.map((row) => `    ${JSON.stringify(row)}`).join(",\n"),
  "  ]",
  "}",
  "",
].join("\n");
await Bun.write(out, body);
console.log(`${rows.length} entries written to ${out}`);
