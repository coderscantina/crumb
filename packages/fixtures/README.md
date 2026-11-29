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
| `configs/` | `opt-in-eu`, `opt-out-us-ca`, `tcf`, `managed-scripts`, `shared-domain`, and for TCF certification readiness ([0023](../../docs/decisions/0023-tcf-certification-choices.md)) `tcf-google`, `tcf-shared-domain`, `consent-mode-advanced` | `Config` |
| `locales/<config>/<locale>.json` | Texts per config and locale. Fixture text, not legal copy | `LocaleFile` |
| `beacons/` | Beacons for most configs, including a GPC reject, a TCF accept and a TCF accept with an Additional Consent string | `Beacon` |
| `tcf/` | `vendor-list.json`: GVL 172 from iabtcf-es, trimmed to six vendors. `purposes-de.json`: German purpose texts in the GVL translation format, taken from the TCF 2.0 translation iabtcf-es ships, so they predate TCF 2.2's wording and lack purpose 11, plus `standardTexts` from IAB's `purposes-de.json` (read 2026-11-29). `vectors.json`: TC strings from iabtcf-es's tests | |
| `scan-jobs/<host>.json` | One job per deployment | `ScanJob` |
| `expected/<host>.json` | What a scan of that job must find | `ScanResult` |
| `invalid/<Name>/` | Documents the schema must reject: a raw IP in a beacon, a cookie value in a result, CSS in a token, a managed script with both `src` and `inline`, a shared cookie domain written as a URL, a re-ask after accept under 183 or over 396 days, a `tcf` load mode on a project without TCF, a publisher restriction on purpose 1, an AC string of version 1, one without its disclosed segment and one without a TC string | `<Name>` |
| `sites/<site>/` | The fake sites. `_headers.json` sets response headers per path | |
| `vendors/<host>/` | Fake third parties: `tags` (GA4), `video` (YouTube), `pixel` (Meta), `ads` (Ad Manager), `widget` (an unlisted chat widget) | |

The TC string in `beacons/tcf-accept.json` is Accept all on the `tcf` config (vendors 8, 21 and 755 of the fixture GVL), encoded by the runtime; `packages/runtime/test/unit/tcstring.test.ts` decodes it with iabtcf-es. The `tcf` section of the `tcf` locale files is exactly what the control plane compiles from the fixture GVL with crumb's labels (`TcfPublishTest` compares them), so it has every label, `standardTexts` and each vendor's `deviceStorageDisclosureUrl`. Every TCF fixture uses CMP ID 4095, which IAB's CMP list does not contain ([TCF](../../docs/tcf.md#not-done-yet)).

The TCF certification fixtures carry the optional fields of 0023, which the `tcf` config leaves out:

| Config | Has |
| --- | --- |
| `tcf-google` | Publisher restrictions on purposes 2 and 7, Google ad tech providers 70, 89 and 108 (from Google's provider list) with their names in the locale file, the `ads` service on `load: "tcf"`, `reaskAfterAcceptDays`, every new TCF label, and each vendor's `deviceStorageDisclosureUrl` |
| `tcf-shared-domain` | `cookieDomain` on a TCF project (group scope), `links.group`, the group-scope labels (`groupIntro` included) and the settings button |
| `consent-mode-advanced` | The `opt-in-eu` project with `consentMode: "advanced"` |

`beacons/tcf-google-accept.json` is Accept all on `tcf-google`. Its TC string was encoded by iabtcf-es 1.5.22 with the fixture GVL, in English: purposes 1, 2, 3, 4 and 7 by consent, 7 to 10 by legitimate interest, and restrictions of type 1 (require consent) for purpose 2 on vendors 8, 21 and 755 and for purpose 7 on 21 and 755, the vendors that declare those purposes flexible. iabtcf-es writes the purpose 2 vendors as the range 8 to 21 plus 755, since the GVL has no vendor between 8 and 21, so compare restrictions decoded and limited to the config's vendors. Its AC string is `2~70.89.108~dv.`. They are served on hosts of their own, below.

## Deployments

A deployment is a site under a host with one config. URLs in fixtures carry no port; the server adds its own to every `http://<name>.localhost/` it serves, and `compareScans` ignores ports.

| Host | Site | Config | What it tests |
| --- | --- | --- | --- |
| `shop.localhost` | shop | `opt-in-eu` | GA4 in markup, the Meta pixel injected 500 ms after load without markup |
| `blog.localhost` | blog | `opt-out-us-ca` | GA4, a YouTube iframe, an ads tag the config doesn't list, an unlisted chat widget injected after load |
| `blog-tcf.localhost` | blog | `tcf` | The same page, with the ads tag as a TCF vendor |
| `managed.localhost` | managed | `managed-scripts` | Pages with nothing but the crumb snippet: GA4 and the Meta pixel are managed scripts of the config. `/privacy` embeds the cookie information |

Some hosts are served like deployments but not scanned (`unscannedHosts`): a scan ignores crumb's own cookie and has no pass for a reject, and the deployments above already cover their pages.

| Host | Site | Config | What it tests |
| --- | --- | --- | --- |
| `www.shared.localhost`, `shop.shared.localhost` | shop | `shared-domain` | Consent shared across `shared.localhost` ([0021](../../docs/decisions/0021-subdomain-consent.md)), with the settings button |
| `ads-tcf.localhost` | blog | `tcf-google` | Publisher restrictions, ad tech providers, the ads tag left to TCF (limited ads after a reject), every TCF label of 0023 |
| `news.shared.localhost`, `tv.shared.localhost` | blog | `tcf-shared-domain` | A TCF project whose TC string is shared across `shared.localhost`, with the group-scope notice |
| `advanced.localhost` | shop | `consent-mode-advanced` | Advanced Consent Mode: tags with Consent Mode signals run before a choice |

Chromium accepts `Domain=shared.localhost` cookies without a resolver rule.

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

Without `publish`, the server inlines `src/runtime-stub.js`: a stand-in for the runtime that blocks by markup and by host, adds managed scripts once their service is accepted and offers `window.crumb.acceptAll()`. On TCF configs, where only a click in the banner grants consent, it shows the first layer's two main choices instead and `referenceScan` clicks Accept all. It exists so the expected results can be checked before milestone 03; the runtime replaces it by passing `publish`.

`referenceScan` runs a job the way the [scanner protocol](../../docs/contracts/scanner-protocol.md) describes. It is the check for these fixtures, not the scanner.

Chromium resolves `*.localhost` to the loopback address on its own. Other browsers may need `--host-resolver-rules` or a hosts file.
