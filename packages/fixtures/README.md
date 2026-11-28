# @crumb-consent/fixtures

Fixtures every milestone tests against: configs, locale files, beacons, scan jobs, expected scan results, two fake sites with known services, and a server that runs them on `*.localhost`. Owned by Compliance. Schemas live in [docs/contracts/schema.v1.json](../../docs/contracts/schema.v1.json).

## Commands

Run from this directory after `bun install`. The site check needs Chromium once: `bunx playwright install chromium-headless-shell`.

| Command | Does |
| --- | --- |
| `bun run validate` | Validates every fixture against its schema entry, checks that `invalid/` fixtures fail, checks references between fixtures, and fails when `contract.ts` is out of date |
| `bun run check:sites` | Scans every deployment in Chromium and compares with `expected/` |
| `bun run typecheck` | `tsc` over this package and `contract.ts` |
| `bun run check` | All three |
| `bun run types` | Regenerates `packages/runtime/src/contract.ts` from the schema |
| `bun run serve` | Runs the fixture server on port 4400 (`PORT` overrides) |

## Layout

| Path | Holds | Schema entry |
| --- | --- | --- |
| `configs/` | `opt-in-eu`, `opt-out-us-ca`, `tcf`, `managed-scripts`, `shared-domain` | `Config` |
| `locales/<config>/<locale>.json` | Texts per config and locale. Fixture text, not legal copy | `LocaleFile` |
| `beacons/` | One beacon per config, including a GPC reject and a TCF accept | `Beacon` |
| `tcf/` | `vendor-list.json`: GVL 172 from iabtcf-es, trimmed to six vendors. `purposes-de.json`: German purpose texts in the GVL translation format, taken from the TCF 2.0 translation iabtcf-es ships, so they predate TCF 2.2's wording and lack purpose 11. `vectors.json`: TC strings from iabtcf-es's tests | |
| `scan-jobs/<host>.json` | One job per deployment | `ScanJob` |
| `expected/<host>.json` | What a scan of that job must find | `ScanResult` |
| `invalid/<Name>/` | Documents the schema must reject: a raw IP in a beacon, a cookie value in a result, CSS in a token, a managed script with both `src` and `inline`, a shared cookie domain written as a URL | `<Name>` |
| `sites/<site>/` | The fake sites. `_headers.json` sets response headers per path | |
| `vendors/<host>/` | Fake third parties: `tags` (GA4), `video` (YouTube), `pixel` (Meta), `ads` (Ad Manager), `widget` (an unlisted chat widget) | |

The TC string in `beacons/tcf-accept.json` is Accept all on the `tcf` config (vendors 8, 21 and 755 of the fixture GVL, CMP ID 2, a test ID), encoded by the runtime; `packages/runtime/test/unit/tcstring.test.ts` decodes it with iabtcf-es. The `tcf` locale files carry the TCF texts the control plane compiles from the fixture GVL.

## Deployments

A deployment is a site under a host with one config. URLs in fixtures carry no port; the server adds its own to every `http://<name>.localhost/` it serves, and `compareScans` ignores ports.

| Host | Site | Config | What it tests |
| --- | --- | --- | --- |
| `shop.localhost` | shop | `opt-in-eu` | GA4 in markup, the Meta pixel injected 500 ms after load without markup |
| `blog.localhost` | blog | `opt-out-us-ca` | GA4, a YouTube iframe, an ads tag the config doesn't list, an unlisted chat widget injected after load |
| `blog-tcf.localhost` | blog | `tcf` | The same page, with the ads tag as a TCF vendor |
| `managed.localhost` | managed | `managed-scripts` | Pages with nothing but the crumb snippet: GA4 and the Meta pixel are managed scripts of the config. `/privacy` embeds the cookie information |

`www.shared.localhost` and `shop.shared.localhost` serve the shop site with the `shared-domain` config, whose consent is shared across `shared.localhost` ([0021](../../docs/decisions/0021-subdomain-consent.md)) and which shows the settings button. They are served like deployments but not scanned: a scan ignores crumb's own cookie, and `shop.localhost` already covers the page. Chromium accepts `Domain=shared.localhost` cookies on them without a resolver rule.

All sites set a necessary `sid` cookie from the server. The managed site also writes the storage keys `cart` and `theme` its necessary service lists. The chat widget is on no config, so it fires before consent on the blog: the violation milestone 06 must flag. With no geo signal the runtime falls back to opt-in, so every expected result is an opt-in result.

`crumb.localhost` plays the crumb install: `p_<project>.js` redirects to `p_<project>.v<version>.js`, locale files are under `/l/<project>.v<version>/`, and `POST /api/consent` validates and records beacons.

## Using it from another package

```ts
import { chromium } from "playwright";
import { compareScans, readFixture, referenceScan, startFixtureServer } from "@crumb-consent/fixtures";

const server = await startFixtureServer({ publish: (config) => buildProjectFile(config) });
await page.goto(server.url("http://shop.localhost/"));
server.beacons; // what the runtime sent
```

Without `publish`, the server inlines `src/runtime-stub.js`: a stand-in for the runtime that blocks by markup and by host, adds managed scripts once their service is accepted and offers `window.crumb.acceptAll()`. It exists so the expected results can be checked before milestone 03; the runtime replaces it by passing `publish`.

`referenceScan` runs a job the way the [scanner protocol](../../docs/contracts/scanner-protocol.md) describes. It is the check for these fixtures, not the scanner.

Chromium resolves `*.localhost` to the loopback address on its own. Other browsers may need `--host-resolver-rules` or a hosts file.
