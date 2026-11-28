# Milestone 07 evidence: IAB TCF 2.3

Run on 2026-11-28 on branch `m07-tcf`, based on `8678ac1` (`integration` with milestones 01 to 04). The numbers below were taken at `18a7a6b`; the commit that holds this report differs from it only by this report.

Machine: Apple M1 Pro (arm64), macOS 27.2.1. Versions: PHP 8.5.13 (CLI), Composer 2.11.3, Laravel 13.30.1, bun 1.4.5, Playwright 1.65.1 with Chromium 159.0.8154.6, `@iabtechlabtcf/core` 1.5.22 from npm (the release of the pinned iabtcf-es revision `9530951`), ajv 8.20.0 and opis/json-schema 2.6 for schema validation. The TCF spec was read in the pinned checkout `iab-tcf-spec` at `703fc29` (`TCFv2/`: string and GVL formats, CMP API v2, implementation guidelines). The TCF Policy itself is not in that checkout.

## What exists

1. **GVL sync and vendor selection.** `php artisan tcf:sync` (`app/Actions/Tcf/SyncVendorList.php`) fetches `vendor-list.json` and `purposes-<lang>.json` for every shipped locale on the server, honours IAB's `Cache-Control` max-age (a week without one), keeps the newest version in `tcf_vendor_lists`, and does nothing while the installation has no CMP ID. It runs hourly from the scheduler, so on a shared host the cron line that runs `schedule:run` covers it. Per project, `tcf_settings` holds whether TCF is on, the selected GVL vendors and the publisher's country; `services.tcf_vendor` links a service to its vendor. The admin's new TCF tab edits all three (`tcfSettings.show`, `tcfSettings.vendors`, `tcfSettings.update`). Tests never fetch the live GVL: they serve `packages/fixtures/tcf/vendor-list.json` (GVL 172 from iabtcf-es, trimmed to six vendors) through `Http::fake`.
2. **Stub and lazy module.** `packages/runtime/src/tcf/stub.ts` is inlined into a TCF project's file between the config and the loader; it answers `ping` with `cmpLoaded: false`, queues other calls, proxies `postMessage` calls and adds the hidden `__tcfapiLocator` frame. The loader loads `crumb-tcf.<hash>.js` on TCF projects only. The module answers `ping`, `addEventListener` and `removeEventListener` (CMP API 2.2), refuses version 1 and unknown commands, fires `tcloaded`, `cmpuishown` and `useractioncomplete`, and adds the TCF layer to the banner: on the first layer the vendor count, purposes, special purposes, features and special features by name and a link to the vendor list; in the settings layer consent and legitimate interest switches per purpose, special feature and vendor, each vendor with its declarations, retention per purpose, data categories, device storage and links. Choices stay in view while the TCF text scrolls.
3. **TC strings.** `src/tcf/tcstring.ts` encodes and decodes the core segment and the disclosed vendors segment, which TCF 2.3 makes mandatory, with no publisher restrictions and no publisher TC segment. The string is stored in localStorage under `crumb-tcf` and sent as the beacon's `tcString`, so milestone 05's consent records keep it. The fixture beacon `beacons/tcf-accept.json` now carries a real string for the fixture choices.
4. **CMP ID per installation.** `CRUMB_TCF_CMP_ID` (`config/crumb.php`, [docs/tcf.md](../docs/tcf.md)). Unset, no project publishes TCF, turning TCF on is refused, and `tcf:sync` never calls IAB. Tests and fixtures use CMP ID 2 as a test ID; hosted crumb has no IAB registration (decision 0007).
5. **Consent Mode v2 alongside TCF.** On TCF projects the loader keeps `ad_storage`, `ad_user_data` and `ad_personalization` denied; the TCF module grants each from Google's purpose mapping (1; 1 and 7; 3 and 4, by consent or a legitimate interest not objected to), only with consent for vendor 755 and only when an accepted service lists the signal. `analytics_storage` and the rest stay category based.

## Acceptance criteria

### TC strings for the fixture choices decode to the same choices with the reference decoder

`packages/runtime/test/unit/tcstring.test.ts` (in `bun run check`), against `@iabtechlabtcf/core` 1.5.22:

- The fixture choices (Accept all on the `tcf` fixture: purposes 1, 3, 4 by consent, 2, 7, 8, 9, 10 by legitimate interest, special feature 1, vendors 8, 21, 755) encode to `CQuZP8AQuZP8AACABBDECsFoALAAAEPAAACYF5wAwAEAAVAXmBecAMABAAFQF5gAAAAA.IF5wAwAEAAVAXmAA`, which `TCString.decode` reads back field for field, with IsServiceSpecific 1, UseNonStandardTexts 0, PurposeOneTreatment 0 and no publisher restrictions. `beacons/tcf-accept.json` holds exactly this string.
- 200 seeded random choices over the fixture GVL: the reference decodes every crumb string to the same model, crumb decodes every string the reference encoder writes to what the reference reads, and crumb's segments are never longer (both pick bit field or ranges; the reference sometimes picks the longer one, crumb always the shorter, as the spec asks).
- The test vectors in iabtcf-es's `ReportedIssues.test.ts` that the reference accepts decode identically with crumb's decoder; the v1 string and the one with a bit field shorter than its MaxVendorId are refused by both.

In the browser (`test/browser/tcf.test.ts`), the strings the real runtime makes on the fixture blog decode with the reference decoder to: before a choice, legitimate interests only (`cmpuishown`); Accept all, the fixture choices; Reject all, nothing but the disclosed vendors; the settings layer, exactly the switches set (purpose 1, vendor 755 by consent, Emerse's legitimate interest objected to).

End to end in the real app (a scratch script, not committed): `php artisan tcf:sync` against the fixture GVL served locally, a project for the seeded client with a service from the catalogue, the TCF tab set to vendors 8, 21 and 755 and country AT, publish with the client's approval, then the published files on the fixture blog in Chromium:

```
✓ the TCF settings saved
✓ the published config carries the TCF config
✓ the published config validates
✓ the project file carries the stub
✓ the TCF chunk is published
✓ l/lisrwo8cm3x7.v1/de.json validates
✓ l/lisrwo8cm3x7.v1/en.json validates
✓ the site answers __tcfapi ping as CMP 2
✓ the ads tag is blocked before a choice
✓ the reference decoder reads the visitor's TC string (CQuZP8AQuZP8AACABBENCsFoALAAAEPAAACYF5wAwAEAAVAXmBecAMABAAFQF5gAAAAA.IF5wAwAEAAVAXmAA)
✓ the beacon carries the same TC string
✓ the ads tag runs after Accept all
✓ TCF end to end
```

`tests/Feature/Publishing/TcfPublishTest.php` also checks that the compiler's TCF section of each published locale file equals the fixture locale files byte for byte, so fixtures and compiler cannot drift apart.

### A non-TCF fixture site loads no TCF code

`test/browser/tcf.test.ts`, "a non-TCF site loads no TCF code": on `shop.localhost` and `blog.localhost` the network log has no request for `crumb-tcf.*.js` or the stub, `window.__tcfapi` is undefined and there is no `__tcfapiLocator` frame. `bun run budget` lists every request (below): the shop's requests are the same four files as before this milestone. What a non-TCF project does carry is the loader's TCF hook, about 140 B gzipped of code that never runs there (sizes below).

### IAB's CMP validation tooling

Not run. IAB Europe's CMP Validator is a Chrome extension used against a live site by a registered CMP; nothing in the pinned sources or on npm runs it offline, and crumb has no registration. Checked instead:

- Every string through the reference decoder, as above.
- The CMP API behaviour the spec states, in the browser suite: the stub answers `ping` before the module (`cmpLoaded: false`, `cmpStatus: stub`, `apiVersion: 2.2`), the module replaces it and answers with CMP ID, CMP version, GVL version and policy version; `addEventListener` callbacks registered through the stub queue get `cmpuishown`, `useractioncomplete` and on a return visit only `tcloaded`; `removeEventListener` reports success; version 1 and unknown commands get `success: false`; a sandboxed cross-origin frame finds the `__tcfapiLocator` frame and gets its `ping` answer through `postMessage`.
- What the spec requires of the string: version 2, Created equal to LastUpdated at day precision, IsServiceSpecific 1, the policy version from the GVL (5), the disclosed vendors segment always present, no legitimate interest bits for purposes 1 and 3 to 6, vendor consent only for vendors that declare consent purposes and vendor legitimate interest only for vendors that declare legitimate interest purposes.
- axe (WCAG 2.2 AA) on the TCF first layer and settings layer, light and dark, with every `details` open: no violation.

## Runtime size and requests

`bun run budget` before (`8678ac1`) and after (`18a7a6b`), gzip level 9:

| | Before | After | Why |
| --- | --- | --- | --- |
| Loader | 3,151 B | 3,288 B | +137 B, measured by removing each part: about 80 B to wait for the TC string before sending the beacon on TCF projects, the settings layer's "saved" flag and handing the module to the UI; about 45 B to load the TCF chunk and give it the host; 13 B to keep the ad signals denied on TCF projects; the rest the shared `texts()` and `script()` helpers |
| UI chunk | 3,793 B | 3,822 B | +29 B: the "saved" flag and the two calls that add the TCF layer when a module is present |
| TCF module | none | 4,121 B | TCF projects only: encoder and decoder, CMP API, TCF layer and its CSS, Consent Mode mapping |
| TCF stub | none | 462 B | inlined into TCF project files only |
| Project file, `opt-in-eu` | 3,510 B | 3,644 B | the loader's growth |
| Project file, `tcf` | 3,665 B | 4,135 B | the loader's growth, the stub, the TCF config's policy version |

Requests, Chromium cache on:

| Visit | Before | After |
| --- | --- | --- |
| shop.localhost (no TCF), first visit | 4 from the network: pointer, project file, locale file, UI chunk | the same 4 |
| shop.localhost, returning visitor | 1 from the network (pointer), 1 from cache | the same |
| blog-tcf.localhost, first visit | not measured (the budget covered the shop only; no TCF code existed) | 6: pointer, project file, region lookup, locale file and UI chunk as on any project with region overrides, plus `crumb-tcf.<hash>.js`, loaded at once because ad tags call `__tcfapi` on every page view |
| blog-tcf.localhost, returning visitor | not measured | the TCF chunk comes from the browser cache, no extra network request |

A TCF project's locale file grows by its TCF section: 7.1 KB gzipped for the fixture's three vendors (from 0.5 KB), most of it the GVL's purpose and feature texts with their illustrations, plus about 0.3 KB per vendor. It loads only with the banner, as before. Main-thread tasks and CLS are unchanged (longest task 28 to 44 ms with 4x throttling, CLS 0).

## Checks

| Check | Result |
| --- | --- |
| `bun run check` in `packages/runtime` | green: typecheck, 16 unit tests (1,146 expects), 50 browser tests (13 of them TCF), budget |
| `bun run check` in `packages/fixtures` | green: 26 fixtures, 0 problems; 3 sites scan as expected |
| `bin/gate` | green: oxlint, pint, oxfmt, phpstan, typecheck, vitest (169), phpunit (368 tests, 2,227 assertions on SQLite), types, generators. `tests/Reactive` not run: `REACTIVE_TEST_DB` unset, as before |
| `bin/gate --changed` | fails pint on `public/index.php`, which this milestone does not touch; known from milestone 04, the full gate passes it |
| `bun run build`, then `bin/smoke-shared-host` | green (the `awk` warning about a missing cookie file predates this milestone) |
| `bun tests/e2e/publish.ts` | green: milestone 04's publishing end to end still passes |
| `bun run screenshots --tcf` in `packages/runtime` | wrote the banner screenshots below |

New PHP tests: `tests/Feature/Tcf/SyncVendorListTest.php` (5: stores list and translations, honours max-age, newer version replaces, never calls IAB without a CMP ID, refuses a list of the wrong shape), `tests/Feature/Tcf/TcfSettingsTest.php` (7: first save and version lock, CMP ID required, vendors from the list and services only to selected vendors, list required, the show query and its push, the vendors query, a read-only client), `tests/Feature/Tcf/CrossTeamTcfTest.php` (every `tcfSettings.*` operation from another team answers 404 and changes nothing; a new operation without a case fails it), `tests/Feature/Publishing/TcfPublishTest.php` (5).

## Screenshots

[evidence/m07/](m07/), looked at:

- Banner, `bun run screenshots --tcf`: `tcf-modal`, `tcf-box`, `tcf-bar` (first layer), `tcf-purposes` and `tcf-vendors` (settings layer with a purpose and a vendor open), each at 360 and 1280 px in light and dark. The first pass showed Reject all and Accept all below the fold at 360 px; the TCF CSS now keeps the choices in view while the text scrolls. It also showed a single standard retention per vendor, which hid retention per purpose; the vendor format now carries retention per purpose and special purpose.
- Admin, from the scratch end-to-end script: `admin-tcf` at 360, 768 and 1280 px in light and dark. At 360 px the shell's fixed bottom bar sits over the full-page shot, the capture artefact milestone 04 noted.

## Decisions taken inside the brief

- **Own encoder, iabtcf-es only in tests.** `@iabtechlabtcf/core` alone bundles to 9,327 B gzipped (32.8 KB minified, without its CMP API module), more than twice crumb's whole TCF module with its UI, and crumb needs only the core and disclosed vendors segments. It is a dev dependency of `packages/runtime`.
- **The stub is published, not built into the loader**, so non-TCF projects carry no stub.
- **Texts in the locale file, not the config.** The config runs on every page view; the GVL texts and vendor declarations load with the banner. A return visit decodes the stored TC string and needs no texts.
- **GDPR applies to all traffic of a TCF project**, which the CMP API allows a publisher to state.
- **Categories still gate scripts.** A service with a TCF vendor runs when its category is accepted; the vendor then reads its TCF signals. The fixture's expected scans (ads blocked before consent) stay as they were.

## Interface changes

Schema major stays 1; all changes are additive optional fields:

- `$defs/TcfConfig.policyVersion` (optional, absent means 5).
- `$defs/LocaleFile.tcf` (optional), with the new `$defs/TcfTexts`, `$defs/TcfText` and `$defs/TcfVendor`.
- Runtime build: `dist/crumb-tcf.<hash>.js` and `dist/tcf-stub.js`, named in `manifest.json` as `tcf` and `tcfStub`; `projectFile()` in `scripts/build.ts` takes the build.
- Scanner protocol: `crumb-tcf` in localStorage is crumb's own state, never a finding (`compareScans` in `packages/fixtures` already skips it). Milestone 06's matching must do the same.
- `UiHost.accept(categories, saved?)` and `UiHost.tcf` in `packages/runtime/src/types.ts`.

## Not verified

- IAB's CMP Validator and any real ad tag (Google Publisher Tag, AdSense) reading the TC string or the Consent Mode signals. No IAB registration; CMP ID 2 is a test value and must not go to production.
- The live GVL. Every test and run used the fixture GVL 172 from iabtcf-es; the HTTP caching was checked against faked responses.
- The German purpose texts in the fixture are the TCF 2.0 translation iabtcf-es ships, so their wording predates TCF 2.2 and purpose 11 falls back to English. Production syncs IAB's current `purposes-de.json`.
- The TCF Policy's UI requirements (first layer, vendor list) were implemented from my reading of the policy, which is not in the pinned sources, and from the implementation guidelines; no lawyer or IAB review. The labels in `locales/tcf/` are unreviewed drafts.
- MySQL: the gate ran on SQLite only this time.
- Chromium only.
