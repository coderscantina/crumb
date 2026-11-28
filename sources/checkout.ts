/**
 * Checks out every source in sources/manifest.json into .sources/<name> at its pinned revision,
 * then verifies each checkout: HEAD is the pinned commit and the tree has no local changes.
 *
 *   bun sources/checkout.ts            fetch what is missing or at another revision, then verify
 *   bun sources/checkout.ts --verify   verify only, fetch nothing
 */
import { existsSync } from "node:fs";
import { join } from "node:path";

interface Source {
  name: string;
  repository: string;
  revision: string;
}

interface Manifest {
  checkoutDir: string;
  sources: Source[];
}

const root = join(import.meta.dir, "..");
const manifest: Manifest = await Bun.file(join(import.meta.dir, "manifest.json")).json();
const verifyOnly = process.argv.includes("--verify");

function git(cwd: string, ...args: string[]): { ok: boolean; out: string } {
  const result = Bun.spawnSync(["git", ...args], { cwd, stderr: "pipe", stdout: "pipe" });
  return { ok: result.exitCode === 0, out: (result.success ? result.stdout : result.stderr).toString().trim() };
}

function head(dir: string): string | null {
  if (!existsSync(join(dir, ".git"))) return null;
  const result = git(dir, "rev-parse", "HEAD");
  return result.ok ? result.out : null;
}

function checkout(dir: string, source: Source): void {
  if (!existsSync(join(dir, ".git"))) {
    git(root, "init", "--quiet", dir);
    git(dir, "remote", "add", "origin", source.repository);
  }
  const fetched = git(dir, "fetch", "--quiet", "--depth", "1", "origin", source.revision);
  if (!fetched.ok) throw new Error(`fetching ${source.name} at ${source.revision} failed: ${fetched.out}`);
  const switched = git(dir, "checkout", "--quiet", "--detach", "--force", "FETCH_HEAD");
  if (!switched.ok) throw new Error(`checking out ${source.name} failed: ${switched.out}`);
}

const failures: string[] = [];
for (const source of manifest.sources) {
  const dir = join(root, manifest.checkoutDir, source.name);
  try {
    if (!verifyOnly && head(dir) !== source.revision) checkout(dir, source);
    const actual = head(dir);
    const dirty = actual ? git(dir, "status", "--porcelain").out : "";
    if (actual !== source.revision) failures.push(`${source.name}: at ${actual ?? "nothing"}, pinned ${source.revision}`);
    else if (dirty) failures.push(`${source.name}: local changes in ${manifest.checkoutDir}/${source.name}`);
    else console.log(`ok ${source.name} ${source.revision}`);
  } catch (error) {
    failures.push(`${source.name}: ${(error as Error).message}`);
  }
}

for (const failure of failures) console.error(`FAIL ${failure}`);
process.exit(failures.length ? 1 : 0);
