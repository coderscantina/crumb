# Milestone 01 evidence: contracts, fixtures and pinned sources

Run on 2026-11-28 on branch `m01-contracts-and-fixtures`, based on `ade783b`. The commit that holds this report contains the code it describes.

Machine: Apple Silicon (arm64), macOS 27.2.1. Versions: bun 1.4.5, git 2.56.1, TypeScript 7.0.2, ajv 8.20.0 with ajv-formats 3.0.1, json-schema-to-typescript 16.0.0, Playwright 1.65.1 with Chrome Headless Shell 159.0.8154.6.

## What exists

- [docs/contracts/schema.v1.json](../docs/contracts/schema.v1.json): JSON Schema 2020-12 with `Config`, `LocaleFile`, `Beacon`, `ScanJob` and `ScanResult` under `$defs`, schema major 1.
- `packages/runtime/src/contract.ts`: TypeScript types generated from the schema by `bun run types`. `bun run validate` fails when it is out of date.
- [packages/fixtures](../packages/fixtures/README.md): three configs (opt-in EU, opt-out US-CA, TCF), six locale files, four beacons, three scan jobs with expected results, seven fixtures the schema must reject, two fixture sites with fake GA4, YouTube, Meta pixel, Ad Manager and a chat widget, a fixture server and a reference scan.
- `sources/checkout.ts`: checks out `sources/manifest.json` into `.sources/` and verifies it.
- `NOTICE`: the Open Cookie Database entry.

## Acceptance criteria

### Every fixture validates against its schema in one command

```
$ cd packages/fixtures && bun run validate
26 fixtures, 0 problems
```

19 fixtures validate against their `$defs` entry. The 7 under `invalid/` fail, each for the intended reason: a beacon with a raw IP, a beacon with a v1 UUID, a config without `necessary`, a bar layout in a corner, CSS in the font token, a `url()` in the shadow token, a scan result with a cookie value. The same command checks references between fixtures (service categories, locale keys against config keys, beacon choices against config categories, job ids) and that `contract.ts` matches the schema.

### The fixture sites set exactly the cookies the expected results list

```
$ cd packages/fixtures && bun run check:sites
ok   shop.localhost: 4 page loads
ok   blog.localhost: 4 page loads
ok   blog-tcf.localhost: 4 page loads
```

Each deployment runs both passes on both pages in fresh Chromium contexts. Each result validates against `ScanResult` and matches `expected/<host>.json` in cookies, storage keys and request hosts under the comparison rule in the [scanner protocol](../docs/contracts/scanner-protocol.md#comparing-results). Run time is about 13 s.

The expected results were written from the service table first, then checked. The first run differed in one place: Chromium caps cookie lifetimes at 400 days, so the fake `_ga` asks for 2 years and gets 34,560,000 s. The expected results now record the capped value.

Negative check: with the stub's injection blocking switched off, the shop comparison reports `_fbp` and `pixel.localhost` in the no-consent pass, so the check catches a runtime that lets the late-injected pixel through.

### `.sources/` checkouts match the pinned revisions

```
$ bun sources/checkout.ts
ok kit b144d0cc9be0704faf0f564494f33c10c079d914
ok open-cookie-database 7786335566460016f07a50705a92fc781c976f6f
ok iab-tcf-spec 703fc2964ba8fe1086b18a3c509c46a48c1aee1c
ok iabtcf-es 9530951dc989a5b8fb296706f4fd6895e91dd0c3
```

A fresh checkout took about 4 s (shallow fetch by commit). `--verify` failed as intended on an edited file in `.sources/kit` and on `iabtcf-es` moved to its parent commit; a normal run then put it back at the pin.

## Typecheck

`bun run typecheck` (tsc 7.0.2, strict, `noUncheckedIndexedAccess`) passes over the fixtures package and `contract.ts`. `bun run check` runs typecheck, validate and the site check together.

## Not verified

- The scan was run in Chromium only. Firefox and WebKit don't resolve `*.localhost` by themselves.
- The Cloudflare driver cannot reach `*.localhost`. Milestone 06 needs a tunnel or a public fixture host for that driver.
- The TC string in `beacons/tcf-accept.json` only has the right shape. It is not decoded. Milestone 07 replaces it.
- Opt-out behaviour and GPC are not exercised by the site check: the fixture server sends no region signal, so every scan is an opt-in scan. Milestone 03 adds the geo path.
- The PHP side (milestone 04) has not validated a document against the schema yet.
