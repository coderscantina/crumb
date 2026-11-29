# TCF

IAB TCF 2.3 for projects that sell programmatic ads ([0007](decisions/0007-tcf-in-v1.md)). The semantics are in the [consent model](contracts/consent-model.md#tcf), the runtime side in [packages/runtime](../packages/runtime/README.md#tcf). This page is the operator's view.

## Turning it on

TCF stays off for every project until the installation has an IAB CMP ID. Every TC string names the CMP that made it, so a self-hoster uses their own registration or leaves TCF off; hosted crumb has no registration yet.

| Variable | Default | Is |
| --- | --- | --- |
| `CRUMB_TCF_CMP_ID` | unset | The IAB CMP ID. Unset: no project publishes TCF, `tcf:sync` never calls IAB |
| `CRUMB_TCF_CMP_VERSION` | `1` | The CMP version in every TC string. Raise it when the banner changes in a way vendors should tell apart |
| `CRUMB_TCF_GVL_URL` | `https://vendor-list.consensu.org/v3` | Where `tcf:sync` reads `vendor-list.json` and `purposes-<lang>.json` |

Then, per project, the TCF tab: switch TCF on, pick the vendors the publisher works with, enter the publisher's country, and link each service to its vendor. A publish writes the TCF config, the TCF texts in every locale file, the `__tcfapi` stub in the project file, and `crumb-tcf.<hash>.js` beside it ([publishing](publishing.md)).

## The Global Vendor List

`php artisan tcf:sync` runs hourly from the scheduler. IAB requires CMPs to fetch the GVL on the server and to honour its `Cache-Control`, so the command asks IAB only once the `max-age` of the last answer has passed (a week when IAB sends none), and does nothing without a CMP ID. It stores the newest `vendor-list.json` and the purpose translations for every shipped locale (`purposes-<lang>.json`, English for a locale IAB does not translate) in `tcf_vendor_lists`. A newer version replaces the stored one; what earlier publishes compiled stays in `publications`.

Browsers never load the GVL: a publish compiles the selected vendors' declarations and the purpose texts into the project's locale files. Projects pick up a new GVL version on their next publish. Adding a vendor or a new TCF policy version asks visitors again; a new GVL version alone does not, which the spec leaves to the CMP.

crumb's own labels around the GVL texts are in `locales/tcf/<locale>.json`; a locale without that file uses English.

## Not done yet

- No IAB registration, so no real CMP ID. Tests and fixtures use CMP ID 4095, the largest a TC string can hold, as a test ID: IAB's CMP list (https://cmp-list.consensu.org/v2/cmp-list.json, `lastUpdated` 2026-11-26, read 2026-11-29) has no CMP 4095, its highest ID is 529. It must not be used in production. The earlier test ID 2 is AppConsent by SFBX, a registered CMP.
- IAB's CMP Validator (a browser extension against a live site) was not run; see `evidence/m07-tcf.md` for what was checked instead.
- The contract has publisher restrictions, Additional Consent, the re-ask after an accepted choice, the limited ads load mode, advanced Consent Mode, group scope and the new TCF labels ([0023](decisions/0023-tcf-certification-choices.md), [consent model](contracts/consent-model.md#tcf)); the runtime and the control plane do not implement them yet. The table below tracks that.
- No publisher TC segment, no stacks on the first layer, no `getVendorList` command.

## Certification readiness

Every requirement of IAB TCF CMP validation and of Google's CMP certification that the [gap analysis](../evidence/compliance/google-cmp-gap.md#requirements) found ([0022](decisions/0022-google-cmp-certification.md)), with its source (the gap analysis's source keys), what meets it and the check that proves it. W0 to W8 are the workstreams of its [plan](../evidence/compliance/google-cmp-gap.md#plan). A workstream that meets a requirement fills in its code and check; a requirement is done when its check is named and green.

### Technical API and TC string

| # | Requirement | Source | Field or code | Check |
| --- | --- | --- | --- | --- |
| A1 | `__tcfapi` always a function, stub before any tag, postMessage proxy, locator frame | API | `src/tcf/stub.ts` | `test/browser/tcf.test.ts`: the stub answers ping; a cross-origin frame reaches `__tcfapi` |
| A2 | `ping`, `addEventListener`, `removeEventListener` | CC tech 4 | `src/tcf/api.ts` | `test/browser/tcf.test.ts`: refuses version 1, unknown commands and listeners |
| A3 | `addEventListener` calls back on registration, no region wait | API; G-ERR 2.1a; G-CM | W1: TCF core | Open (W1, W7) |
| A4 | `displayStatus` correct after closing a layer | API | W1 | Open (W1, W7) |
| A5 | `getTCData` for older vendor tags | API | W1 | Open (W1) |
| A6 | Core plus disclosed vendors segment, Google (755) disclosed | CC tech 13; G-ERR 1.4 | `src/tcf/tcstring.ts` | `test/unit/tcstring.test.ts` against iabtcf-es |
| A7 | Created equals LastUpdated at day precision | CC tech 10, 11 | `src/tcf/tcstring.ts` | `test/unit/tcstring.test.ts`: `day()` |
| A8 | Service-specific scope | STR; G-ERR 5.1, 5.2 | `src/tcf/tcstring.ts` | `test/unit/tcstring.test.ts`: `isServiceSpecific` |
| A9 | No legitimate interest for purposes 1, 3 to 6 | CC tech 9 | TCF module | `test/browser/tcf.test.ts`: before a choice, legitimate interests only |
| A10 | Consent only after a clear affirmative action in the UI | CC tech 1, 3; POL 5(3) | W1: public API on TCF projects; a lost TC string asks again | Open (W1, W7). Today `test/browser/tcf.test.ts` asserts the opposite (the crumb API's `acceptAll`) |
| A11 | Reject all sets every consent signal off | CC tech 2 | TCF module | `test/browser/tcf.test.ts`: Reject all withholds every consent |
| A12 | Signals match the disclosures, deleted vendors 0 | CC tech 3, 12; POL 5(8) | W1: validation on restore | Open (W1) |
| A13 | GVL in use is current or penultimate | CC tech 6, 7 | W2: system republish on a new GVL | Open (W2) |
| A14 | GVL fetched on the server, cached | STR | `app/Actions/Tcf/SyncVendorList.php` | `tests/Feature/Tcf/SyncVendorListTest.php` |
| A15 | A policy version change asks again | STR; POL 5(7) | Consent scope | `tests/Feature/Publishing/TcfPublishTest.php`: a new policy version asks again |
| A16 | Registered CMP ID, not deleted; no real CMP's ID in tests | CC tech 5; G-ERR 3.1 | Fixture CMP ID 4095 (W0); W2: CMP list guard | `bun run validate` in `packages/fixtures`; guard open (W2) |
| A17 | Publisher restrictions | POL 5(9); G-TCF | `TcfConfig.requireConsentPurposes` (W0); W1 encoding; W5 editor | Fixture `beacons/tcf-google-accept.json`; open (W1) |
| A19 | Valid language code, publisher country | G-ERR 7.7 | `src/tcf/tcstring.ts` | `test/unit/tcstring.test.ts` |
| A20 | Special-purpose-only vendors without a legitimate interest bit | STR | TCF module | `test/unit/tcstring.test.ts`: the reference drops such signals, crumb never sets them |

### Additional Consent

| # | Requirement | Source | Field or code | Check |
| --- | --- | --- | --- | --- |
| B1 | ACv2 string `2~<consented>~dv.<disclosed>`, no repeats | G-AC | `Beacon.acString` pattern (W0); W4 encoder | Invalid fixtures `invalid/Beacon/ac-string-*`; encoder open (W4) |
| B2 | Only IDs from Google's ATP file, none the GVL lists | G-AC | `TcfConfig.atps` (W0); W4 sync of the provider list | Open (W4) |
| B3 | `addtlConsent` in `TCData` | G-AC | W4 | Open (W4) |
| B4 | Only beside a TC string; each provider named with its privacy link | G-AC | `Beacon` rule (W0); `TcfTexts.atps` (W0); W4 UI | Invalid fixture `invalid/Beacon/ac-string-without-tc-string.json`; UI open (W4) |
| B5 | Providers outside the TCF visibly separate | G-AC | Labels `additionalConsent`, `additionalConsentIntro` (W0); W4 UI | Open (W4) |
| B6 | AC string in the records | G-AC | `Beacon.acString` (W0); W4 endpoint and records | Open (W4) |

### UI and disclosures

| # | Requirement | Source | Field or code | Check |
| --- | --- | --- | --- | --- |
| C1 | Modal or banner covering substantially all content | CC pol 1 | W2: publish problem for other layouts | Open (W2) |
| C2 | First layer: storage, personal data, vendor count, vendor list link, purposes, special features, scope | CC pol 3-8, 12 | TCF module, label `intro`; group scope: `cookieDomain`, label `groupScope` (W0) | `test/browser/tcf.test.ts`; locales: C13 |
| C3 | First layer says how to resurface the UI | CC pol 9 | Label `resurface` (W0); W3 | Open (W3) |
| C4 | Calls to action to consent and to customise | CC pol 10 | Banner | `test/browser/tcf.test.ts` |
| C5 | Primary buttons share treatment, 5:1 contrast | CC pol 11 | W2: 5:1 publish problem on TCF projects | Open (W2) |
| C6 | Legitimate interest notice, right to object, link from the first layer | CC pol 17, 18 | Label `legitimateInterestLink` (W0); W3 | Open (W3) |
| C7 | Standard names and texts; features without controls; special purposes notice | CC pol 14, 15; POL B(f) | `TcfText.description`; label `specialPurposesNotice` (W0); W2 sync of feature texts; W3 | Open (W2, W3) |
| C8 | Vendors per purpose by consent and legitimate interest | CC pol 25 | Labels `consentVendors`, `legitimateInterestVendors` (W0); W3 | Open (W3) |
| C9 | Vendor list details and switches, defaults off | CC pol 19-27 | Settings layer | `test/browser/tcf.test.ts`: the settings layer saves single vendors |
| C10 | Data categories with standard text | CC pol 28 | `TcfTexts.dataCategories` descriptions; W3 | Open (W3) |
| C11 | Device storage: duration, refresh, details | CC pol 24 | `TcfVendor.cookieRefresh`, `TcfVendor.deviceStorageDisclosureUrl`, labels `cookieRefresh`, `storageDisclosure` (W0); W2 compile; W3 | Open (W2, W3) |
| C12 | How and how long the CMP stores the TC string | CC pol 30; POL B D(c)(VII); G-CMP | Label `storage` (W0); W3 | Open (W3) |
| C13 | Every translation and customisation meets the criteria | G-AGR 3(a) | W2: checked locales and no custom CSS on TCF projects | Open (W2); `bun tests/e2e/locales.ts --tcf` for overflow |
| C14 | Resurface from every page | CC pol 31 | `theme.settingsButton`; W2: required on TCF projects | Open (W2) |
| C15 | Withdraw as easily as accept | CC pol 32 | Settings layer | `test/browser/tcf.test.ts` |
| C16 | Google: ads personalisation named, data sharing disclosed, business.safety.google/privacy link | G-UCP | Label `google` (W0); W3; W6 catalogue links | Open (W3, W6) |

### Storage and re-consent

| # | Requirement | Source | Field or code | Check |
| --- | --- | --- | --- | --- |
| D1 | Remind users at least every 13 months | STR; regulators | `Policy.reaskAfterAcceptDays`, 183 to 396 (W0); W1 | Invalid fixtures `invalid/Config/reask-after-accept-*`; runtime open (W1) |
| D2 | Records of consent | POL | Consent records with the TC string; AC string: B6 | `bun tests/e2e/consent.ts` |

### Scope and regions

| # | Requirement | Source | Field or code | Check |
| --- | --- | --- | --- | --- |
| E1 | Banner for EEA, UK and Swiss users | POL | `gdprApplies` always true | `test/browser/tcf.test.ts` |
| E2 | TCF traffic never uses opt-out behaviour | POL; 0023 | W1 and W2: opt-in in every region on TCF projects | Open (W1, W2) |
| E3 | Group scope with its notice and link | POL I(1)(20)(b), B C(b)(VII), D(c)(II) | `cookieDomain` on a TCF config, `LocaleFile.links.group`, labels `groupScope`, `groupInfo` (W0); W1 storage; W2 stops refusing it; W3 notice | Fixture `configs/tcf-shared-domain.json`; open (W1, W2, W3) |
| E4 | Swiss PurposeOneTreatment | STR | n/a | None |

### Consent Mode

| # | Requirement | Source | Field or code | Check |
| --- | --- | --- | --- | --- |
| F1 | Default before any tag, update after each choice | G-CM | Loader | `bun run test:browser` in `packages/runtime` |
| F2 | TCF mapping to Consent Mode signals | G-CM | TCF module | `test/browser/tcf.test.ts`: ad signals follow the TCF choices for Google |
| F3 | Tag Manager template | G-CM | Gallery submission (Mike) | None |
| F4 | Limited ads after a reject | G-LTD | `Service.load: "tcf"` (W0); W1; W6 templates | Fixture `configs/tcf-google.json`, invalid fixture `invalid/Config/limited-ads-without-tcf.json`; open (W1, W6) |
| F5 | Advanced mode with `ads_data_redaction` | G-CM | `Config.consentMode: "advanced"` (W0); W1; W5 editor | Fixture `configs/consent-mode-advanced.json`; open (W1, W5) |

### Operations and process

| # | Requirement | Source | Field or code | Check |
| --- | --- | --- | --- | --- |
| G1 | IAB CMP membership and ID after a passed validator CSV | JOIN, VAL | Operator | None (operator) |
| G2 | Public attestation naming the CMP ID | JOIN | Operator | None (operator) |
| G3 | Suspend publishers who misuse the CMP, notify IAB | POL | W5: operator suspension switch; W8 runbook | Open (W5, W8) |
| G4 | Fix breaches within 10 business days | POL | W8 runbook | Open (W8) |
| G5 | Google application: CMP ID, documentation, test login, live sites | G-FORM | W8 publisher documentation; operator | Open (W8) |
| G6 | Recertify every 12 months, notify Google before material changes | G-CMP | W8 process | Open (W8) |
| G7 | Certification is per entity | G-CMP | W8: docs for self-hosters | Open (W8) |
