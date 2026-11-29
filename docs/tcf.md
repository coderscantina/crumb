# TCF

IAB TCF 2.3 for projects that sell programmatic ads ([0007](decisions/0007-tcf-in-v1.md)). The semantics are in the [consent model](contracts/consent-model.md#tcf), the runtime side in [packages/runtime](../packages/runtime/README.md#tcf). This page is the operator's view.

## Turning it on

TCF stays off for every project until the installation has an IAB CMP ID. Every TC string names the CMP that made it, so a self-hoster uses their own registration or leaves TCF off; hosted crumb has no registration yet.

| Variable | Default | Is |
| --- | --- | --- |
| `CRUMB_TCF_CMP_ID` | unset | The IAB CMP ID. Unset: no project publishes TCF, `tcf:sync` never calls IAB |
| `CRUMB_TCF_CMP_VERSION` | `1` | The CMP version in every TC string. Raise it when the banner changes in a way vendors should tell apart |
| `CRUMB_TCF_GVL_URL` | `https://vendor-list.consensu.org/v3` | Where `tcf:sync` reads `vendor-list.json` and `purposes-<lang>.json` |
| `CRUMB_TCF_CMP_LIST_URL` | `https://cmp-list.consensu.org/v2/cmp-list.json` | IAB's list of registered CMPs, which a TCF publish checks the CMP ID against |
| `CRUMB_TCF_ATP_URL` | `https://storage.googleapis.com/tcfac/additional-consent-providers.csv` | Google's ad tech providers for Additional Consent |

Then, per project, the TCF tab. While TCF is off for the project it shows the status and what turning it on needs: the CMP ID on the installation, the publisher's country and the vendors. "Set up TCF" opens the form with TCF switched on: pick the vendors the publisher works with, enter the publisher's country, and link each service to its vendor; the save checks all three together. The vendor list opens on Google (755), the vendors the project's services belong to and the vendors the last finished scan saw on the site (`tcfSettings.suggestions`, by the linked vendor or the company's name, for findings the company the Open Cookie Database or the model named), each saying why it is suggested, and the selected vendors; a search reaches the rest of the list. It selects nothing by itself, and warns above `vendorWarningAt` (100) selected vendors ([0023](decisions/0023-tcf-certification-choices.md)). The same tab holds the publisher restrictions (four switches, labelled "Consent instead of legitimate interest"), Google's ad tech providers (a searchable list with each provider's privacy policy, none picked), the switch "Pages link to the cookie settings themselves" (`resurfaceLink`) where the theme's settings button is off, the review state of the TCF labels per language (`tcfDrafts` of `projects.textSources`: an AI draft nobody checked, checked by a person, or the source waiting for a legal review), and a status panel: the vendor list's version and age, the CMP ID and what IAB's CMP list says of it (`cmpListed`), and a suspension. The policy tab sets the re-ask after an accept (6 to 13 months) and Consent Mode, the service dialog the load mode of an ad service with a TCF vendor, and the project settings the page about the group of sites. A service added from the catalogue keeps the entry's `tcfVendor`, and on a TCF project its `load` (AdSense and Ad Manager run governed by TCF). The publish review links each problem to the section that fixes it. A publish writes the TCF config, the TCF texts in every locale file, the TCF core with `__tcfapi` in the project file, and the TCF layers, `crumb-tcf.<hash>.js`, beside it ([publishing](publishing.md)).

A publish refuses TCF while the installation's CMP ID is not on IAB's CMP list or IAB deleted it. The test ID 4095 passes only with `APP_ENV` `local` or `testing`.

The admin keeps these names out of its wording and points here instead. Where the TCF tab says the installation has no CMP ID registered with IAB, set `CRUMB_TCF_CMP_ID` to the installation's registration and run `php artisan tcf:sync`. Where its status calls the CMP ID a test ID that publishes only on a test install, it is 4095 and the install runs with `APP_ENV` other than `local` or `testing`: a live site needs a real registration.

## What a TCF project publishes

TCF projects follow stricter rules than others. The compiler enforces one and the review names the rest as publish problems, so nothing changes silently:

- Opt-in in every region: the compiler writes `opt-in` for the default and every region override, whatever the policy tab says. TCF traffic never uses opt-out behaviour.
- The modal layout, which covers the page until the visitor chooses (controls catalogue pol 1).
- A way back to the settings from every page (pol 31): the settings button, or the agency's confirmation in the TCF tab that every page links to them, for example through the cookie information embed or a footer link (`tcfSettings.update` with `resurfaceLink`).
- At least 5:1 for the main buttons, light and dark (pol 11), where every other theme needs 4.5:1.
- No custom CSS, which could hide what visitors must see (Google's requirement that every customisation meets the criteria).
- With consent shared across subdomains (`cookieDomain`), the page about the group of sites in the settings, published as `links.group` (TCF Policy Appendix B C(b)(VII)).
- A service that runs governed by TCF (`load: "tcf"`, for limited ads) needs its TCF vendor. Without TCF it waits for its category. Moving a service to `load: "tcf"` asks visitors again, since it then runs after a reject too; moving it back, or losing TCF, does not.
- Advanced Consent Mode (`consentMode: "advanced"`) is refused while a service that is not a Google tag lists Consent Mode signals: advanced runs such services before consent, and only Google tags answer with cookieless pings. A Google tag is a service added from a catalogue entry marked `"google": true` in `resources/catalog/services.json` (Google Analytics 4, Google Ads, Google Tag Manager, AdSense, Ad Manager); YouTube, Maps and reCAPTCHA are Google's but not marked.

The project's publisher restrictions (purposes 2, 7, 9 and 10 that flexible vendors must ask consent for), Google's ad tech providers and the re-ask after an accept (183 to 396 days) are compiled as the [consent model](contracts/consent-model.md#tcf) describes. A TCF label a locale lacks comes from English, the GVL's standard text for features (`standardTexts.features`) comes from IAB's translation where it has one and from English otherwise, and each vendor's `deviceStorageDisclosureUrl` is trimmed of the white space the GVL sometimes has around it. With `cookieDomain` the first layer uses the label `groupIntro`, which names the group of sites instead of "this website only".

## The Global Vendor List

`php artisan tcf:sync` runs hourly from the scheduler. IAB requires CMPs to fetch the GVL on the server and to honour its `Cache-Control`, so the command asks IAB only once the `max-age` of the last answer has passed (a week when IAB sends none), and does nothing without a CMP ID. It stores the newest `vendor-list.json` and the purpose translations for every shipped locale (`purposes-<lang>.json` with its texts and `standardTexts`, English for a locale IAB does not translate) in `tcf_vendor_lists`. A newer version replaces the stored one; what earlier publishes compiled stays in `publications`.

The same command keeps two more lists in `tcf_lists`, each fetched once its own `max-age` has passed: IAB's CMP list (a week) and Google's ad tech providers (an hour). The ad tech provider picker (`tcfSettings.atps`) leaves out providers the GVL lists under the same company name, since they take part through the TC string. One list failing does not stop the others; the command then exits with an error.

Browsers never load the GVL: a publish compiles the selected vendors' declarations and the purpose texts into the project's locale files. When `tcf:sync` stores a new GVL version, every project whose live publication has TCF is republished at once as a system publication ([0023](decisions/0023-tcf-certification-choices.md)), so the list in use is always the current or the penultimate one (controls catalogue tech 6 and 7). Only the TCF part of the live publication is compiled again, with the vendors and country it was published with, so the project's unpublished edits stay unpublished and no client approves it; a request waiting for approval moves to the new list too. A vendor that left the list leaves its services. Adding a vendor or an ad tech provider, changing the publisher restrictions or a new TCF policy version asks visitors again; a new GVL version alone does not, which the spec leaves to the CMP. A project the command could not republish is named in its output.

A new GVL keeps the runtime each project's live version was published with, which is the one validated under its CMP version: an upgrade of crumb does not reach visitors with the next list by itself. Once the operator raised `CRUMB_TCF_CMP_VERSION`, the next list publishes with the installed runtime and the new CMP version, the output names those projects and the history shows the publication as `cmp-version` instead of `vendor-list`. A project whose live project file is gone from the publish disk cannot keep its runtime and is named as not republished.

To ship the installed runtime to every TCF project at once, for an urgent fix, republish them on purpose:

```
php artisan tcf:republish --dry-run   # the projects it would republish
php artisan tcf:republish
```

It compiles the TCF part again the same way, needs no client approval, writes each publication as `tcf-republished` in the history and logs each project with its version, CMP version and GVL version. Raise `CRUMB_TCF_CMP_VERSION` first when the fix changes the TCF screens, texts, signals or `__tcfapi` ([the CMP version](google-certification.md#the-cmp-version)).

crumb's own labels around the GVL texts are in `locales/tcf/<locale>.json`; a locale without that file, or a label a locale lacks, uses English.

## Suspending a publisher

The TCF Policy expects a CMP to stop a publisher who misuses it and to tell IAB. The operator's switch turns TCF off at once for one project or every project of a team:

```
php artisan tcf:suspend --project=<key> --reason="…"   # or --team=<team id>
php artisan tcf:suspend                                  # the active suspensions
php artisan tcf:suspend --project=<key> --lift
```

Root does the same in the admin under Settings, TCF suspensions: pick a project with TCF or a team (`tcfSuspensions.targets`), give the reason, confirm on a review step that says what happens, and lift from the list of active and lifted suspensions (`tcfSuspensions.create`, `tcfSuspensions.lift`, `tcfSuspensions.list`; ability `tcf.suspend`, which no role grants). Suspending writes each affected live publication again without TCF, as a system publication, and supersedes a request waiting for approval that would bring TCF back; who and why stay on record, also after lifting. While suspended a publish compiles no TCF, and the TCF tab shows since when (`suspendedAt`). Lifting publishes nothing: the next publish brings TCF back.

## Not done yet

- No IAB registration, so no real CMP ID. Tests and fixtures use CMP ID 4095, the largest a TC string can hold, as a test ID: IAB's CMP list (https://cmp-list.consensu.org/v2/cmp-list.json, `lastUpdated` 2026-11-26, read 2026-11-29) has no CMP 4095, its highest ID is 529. It must not be used in production. The earlier test ID 2 is AppConsent by SFBX, a registered CMP.
- IAB's CMP Validator 2.4.0 ran against a staging-like install synced from IAB's lists ([evidence](../evidence/tcf-certification.md#iabs-cmp-validator)): every automatic check passes except tech 5, which needs a registered CMP ID. Its manual checks are for the operator who applies.
- The contract has publisher restrictions, Additional Consent, the re-ask after an accepted choice, the limited ads load mode, advanced Consent Mode, group scope and the new TCF labels ([0023](decisions/0023-tcf-certification-choices.md), [consent model](contracts/consent-model.md#tcf)). The control plane compiles and records them, the runtime implements them and the admin offers them. The table below tracks each.
- No publisher TC segment, no stacks on the first layer, no `getVendorList` command.

## Certification readiness

Every requirement of IAB TCF CMP validation and of Google's CMP certification that the [gap analysis](../evidence/compliance/google-cmp-gap.md#requirements) found ([0022](decisions/0022-google-cmp-certification.md)), with its source (the gap analysis's source keys), what meets it and the check that proves it. W0 to W8 are the workstreams of its [plan](../evidence/compliance/google-cmp-gap.md#plan). A workstream that meets a requirement fills in its code and check; a requirement is done when its check is named and green.

The runtime's checks are in `packages/runtime` and run with `bun run check` there; a test's name starts with the requirement and, where there is one, the check of IAB's controls catalogue it proves ("CC tech" for its technical checks, "CC pol" for its policy checks).

`bun tests/e2e/tcf-validate.ts` checks a banner the app published, end to end, and prints one line per check with its catalogue number and the requirement it proves; `tcf-validate` in the table names those lines. With `--validator` it also runs IAB's CMP Validator, whose automatic checks are "Validator tech" below. The run, the Validator's results and what stays manual are in [the certification evidence](../evidence/tcf-certification.md).

### Technical API and TC string

| # | Requirement | Source | Field or code | Check |
| --- | --- | --- | --- | --- |
| A1 | `__tcfapi` always a function before any tag, postMessage proxy, locator frame | API | `src/tcf/index.ts`: the TCF core is in the project file, so there is no stub phase | `test/browser/tcf.test.ts`: "A1: the CMP API is loaded before any tag runs", "A1: a cross-origin frame reaches __tcfapi"; `tcf-validate`: A1 |
| A2 | `ping`, `addEventListener`, `removeEventListener` | CC tech 4 | `src/tcf/index.ts` | `test/browser/tcf.test.ts`: "CC tech 4, A2: refuses version 1, unknown commands and unknown listeners"; `tcf-validate`: CC tech 4; Validator tech 4 |
| A3 | `addEventListener` calls back on registration, no region wait | API; G-ERR 2.1a; G-CM | `src/tcf/index.ts`: callback in the registration tick, pre-choice TCData from the config; `src/loader.ts`: no region lookup on TCF projects | `test/browser/tcf.test.ts`: "A3: addEventListener calls back in the registration tick", "A3, E2: a TCF project asks no region lookup". The validator run is W7's; `test/browser/tcf.test.ts`: "A3: addEventListener calls back in the registration tick", "A3, E2: a TCF project asks no region lookup"; `tcf-validate`: A3, CC tech 4; Validator tech 4 |
| A4 | `displayStatus` correct after closing a layer | API | `src/tcf/ui.ts` tells the core when the last layer closes | `test/browser/tcf.test.ts`: "A4: displayStatus follows the layers"; `tcf-validate`: A4 |
| A5 | `getTCData` for older vendor tags | API | `src/tcf/index.ts` | `test/browser/tcf.test.ts`: "A5: the deprecated getTCData answers"; `tcf-validate`: A5 |
| A6 | Core plus disclosed vendors segment, Google (755) disclosed | CC tech 13; G-ERR 1.4 | `src/tcf/tcstring.ts` | `test/unit/tcstring.test.ts` against iabtcf-es; `tcf-validate`: CC tech 13; Validator tech 13 |
| A7 | Created equals LastUpdated at day precision | CC tech 10, 11 | `src/tcf/tcstring.ts` | `test/unit/tcstring.test.ts`: `day()`; `tcf-validate`: CC tech 10 and 11; Validator tech 10 and 11 |
| A8 | Service-specific scope | STR; G-ERR 5.1, 5.2 | `src/tcf/tcstring.ts` | `test/unit/tcstring.test.ts`: `isServiceSpecific`; `tcf-validate`: CC pol 13, A8 |
| A9 | No legitimate interest for purposes 1, 3 to 6 | CC tech 9 | `src/tcf/ui.ts`; TCF module | `test/browser/tcf.test.ts`: "CC tech 1, A9: before a choice no TC string, then legitimate interests only"; `test/browser/tcf.test.ts`: before a choice, legitimate interests only; `tcf-validate`: CC tech 9; Validator tech 9 |
| A10 | Consent only after a clear affirmative action in the UI | CC tech 1, 3; POL 5(3) | `src/loader.ts`: the public API opens the banner on TCF projects; `src/tcf/index.ts`: consent only from a click in a TCF layer on screen, a lost TC string asks again; a lost TC string asks again | `test/browser/tcf.test.ts`: "A10: the crumb API cannot grant consent on a TCF project", "A10: a lost TC string asks again", "CC tech 3"; `tcf-validate`: CC tech 1 (before a choice, the crumb API and Escape, a reload), CC proc 1 |
| A11 | Reject all sets every consent signal off | CC tech 2 | `src/tcf/index.ts`; TCF module | `test/browser/tcf.test.ts`: "CC tech 2, A11: Reject all withholds every consent"; `test/browser/tcf.test.ts`: Reject all withholds every consent; `tcf-validate`: CC tech 2 |
| A12 | Signals match the disclosures, deleted vendors 0 | CC tech 3, 12; POL 5(8) | `src/tcf/index.ts`: a stored TC string counts only with this CMP ID, the config's policy version and vendors the config has | `test/browser/tcf.test.ts`: the three "A12: ... asks again" tests; `tcf-validate`: CC tech 3, CC tech 12 (vendor 8 leaves the list); Validator tech 12 |
| A13 | GVL in use is current or penultimate | CC tech 6, 7 | `app/Actions/Tcf/RepublishTcfProjects.php`: system republish on a new GVL (W2) | `tests/Feature/Tcf/RepublishTcfProjectsTest.php`; `tcf-validate`: CC tech 6 and 7 on every string and across GVL 173 and 174; Validator tech 6 and 7 |
| A14 | GVL fetched on the server, cached | STR | `app/Actions/Tcf/SyncVendorList.php` | `tests/Feature/Tcf/SyncVendorListTest.php`; `tcf-validate`: A14 |
| A15 | A policy version change asks again | STR; POL 5(7) | Consent scope; the system republish | `tests/Feature/Publishing/TcfPublishTest.php`: a new policy version asks again; `RepublishTcfProjectsTest`: a new policy version asks again; `tcf-validate`: A13, A15: a new GVL alone asks nobody again |
| A16 | Registered CMP ID, not deleted; no real CMP's ID in tests | CC tech 5; G-ERR 3.1 | Fixture CMP ID 4095 (W0); `app/Actions/Tcf/SyncCmpList.php`, `CompileTcf::cmpProblem` (W2) | `bun run validate` in `packages/fixtures`; `tests/Feature/Tcf/CmpListTest.php`; `tcf-validate`: CC tech 5 is left to the operator; Validator tech 5 fails on the test ID |
| A17 | Publisher restrictions | POL 5(9); G-TCF | `TcfConfig.requireConsentPurposes` (W0); `src/tcf/tcstring.ts`, `index.ts` and `ui.ts`: type 1 per purpose for the flexible vendors, in the string, in `TCData.publisher.restrictions` and in the layers' legal bases; `TcfConfig.requireConsentPurposes` (W0), compiled from `tcf_settings.require_consent_purposes` (W2); W1 encoding; `TcfRestrictions.vue`: four switches in the TCF tab (W5) | `test/unit/tcstring.test.ts`: decoded with iabtcf-es, and the fixture `beacons/tcf-google-accept.json`; `tests/Feature/Tcf/TcfOptionsTest.php`: publisher restrictions; fixture `beacons/tcf-google-accept.json`; `bun tests/e2e/project.ts`: "TCF keeps the picked vendor, one publisher restriction, …"; `tcf-validate`: A17, CC pol 25 |
| A19 | Valid language code, publisher country | G-ERR 7.7 | `src/tcf/tcstring.ts` | `test/unit/tcstring.test.ts`; `tcf-validate`: CC pol 13, A19 |
| A20 | Special-purpose-only vendors without a legitimate interest bit | STR | TCF module | `test/unit/tcstring.test.ts`: the reference drops such signals, crumb never sets them |

### Additional Consent

| # | Requirement | Source | Field or code | Check |
| --- | --- | --- | --- | --- |
| B1 | ACv2 string `2~<consented>~dv.<disclosed>`, no repeats | G-AC | `Beacon.acString` pattern (W0); `src/tcf/ac.ts` | `test/unit/ac.test.ts`: the four examples of Google's specification; invalid fixtures `invalid/Beacon/ac-string-*`; Invalid fixtures `invalid/Beacon/ac-string-*`; `tcf-validate`: B1 after Reject all, Accept all and the settings |
| B2 | Only IDs from Google's ATP file, none the GVL lists | G-AC | `TcfConfig.atps` (W0); W4 sync of the provider list; `app/Actions/Tcf/SyncAtpList.php`, `TcfList::atps`, `CompileTcf` (W2) | `tests/Feature/Tcf/AdditionalConsentTest.php`; `tcf-validate`: CC tech 5 (A16): `tcf:sync` stores Google's providers |
| B3 | `addtlConsent` in `TCData` | G-AC | `src/tcf/index.ts` | `test/browser/tcf.test.ts`: "B1, B3: TCData carries the AC string beside the TC string"; `tcf-validate`: B1, B3 |
| B4 | Only beside a TC string; each provider named with its privacy link | G-AC | `Beacon` rule (W0); `TcfTexts.atps` (W0); `src/tcf/index.ts` and `ui.ts`; `TcfTexts.atps` compiled with name and privacy URL (W2); the ad tech provider picker in the TCF tab, nothing picked, each with its privacy link (W5) | Invalid fixture `invalid/Beacon/ac-string-without-tc-string.json`; `test/browser/tcf-layers.test.ts`: "CC pol 16, B4, B5"; `AdditionalConsentTest`: the picked providers are compiled; `bun tests/e2e/project.ts`: "TCF keeps … one ad tech provider …"; `tcf-validate`: CC pol 16 (B4, B5) |
| B5 | Providers outside the TCF visibly separate | G-AC | Labels `additionalConsent`, `additionalConsentIntro` (W0); `src/tcf/ui.ts`: a section of their own after the vendors, counted on the first layer | `test/browser/tcf-layers.test.ts`: "CC pol 16, B4, B5"; `tcf-validate`: CC pol 16 (B5) on both layers |
| B6 | AC string in the records | G-AC | `Beacon.acString` (W0); `src/loader.ts` sends it; `RecordConsent`, `consent_records.ac_string`, the exports (W2) | `test/browser/tcf.test.ts`: "B1, B6: single providers are saved, sent and kept"; `tests/Feature/Consent/BeaconTest.php`: an Additional Consent string is recorded; `ExportTest`; `tcf-validate`: D2, B6, CC proc 1 |

### UI and disclosures

| # | Requirement | Source | Field or code | Check |
| --- | --- | --- | --- | --- |
| C1 | Modal or banner covering substantially all content | CC pol 1 | `src/tcf/index.ts` forces the modal layout; `CompileProject::tcfProblems`: publish problem for other layouts (W2) | `test/browser/tcf-layers.test.ts`: "CC pol 1, C1"; `tests/Feature/Publishing/TcfPublishTest.php`: the banner rules of TCF are publish problems; `tcf-validate`: CC pol 1 |
| C2 | First layer: storage, personal data, vendor count, vendor list link, purposes, special features, scope | CC pol 3-8, 12 | `src/tcf/ui.ts`, label `intro`; group scope: `cookieDomain` with label `groupIntro` in place of `intro`, the group's scope sentence, in all 27 locales (DE and EN sources, 25 AI drafts, unreviewed) | `test/browser/tcf-layers.test.ts`: "CC pol 3 to 7 and 12, C2", "CC pol 8"; `test/browser/tcf.test.ts`: "E3, C2, CC pol 8, CC pol 22"; locales: C13; `tcf-validate`: CC pol 3 to 8 and 12 |
| C3 | First layer says how to resurface the UI | CC pol 9 | Label `resurface` (W0); `src/tcf/ui.ts` | `test/browser/tcf-layers.test.ts`: "CC pol 9, C3"; `tcf-validate`: CC pol 9 |
| C4 | Calls to action to consent and to customise | CC pol 10 | Banner | `test/browser/tcf-layers.test.ts`: "CC pol 10, C4"; `test/browser/tcf.test.ts`; `tcf-validate`: CC pol 10 |
| C5 | Primary buttons share treatment, 5:1 contrast | CC pol 11 | `src/tcf/ui.ts` and `tcf.css`: a pair under 5:1 is drawn in black and white; `Theme::buttonContrast`, publish problem on TCF projects (W2); shared treatment: runtime | `test/browser/tcf-layers.test.ts`: "CC pol 11, C5"; `TcfPublishTest`: the main buttons need five to one in both modes; `tcf-validate`: CC pol 11, light and dark |
| C6 | Legitimate interest notice, right to object, link from the first layer | CC pol 17, 18 | Label `legitimateInterestLink` (W0); `src/tcf/ui.ts` | `test/browser/tcf-layers.test.ts`: "CC pol 17 and 18, C6"; `tcf-validate`: CC pol 17, 18 |
| C7 | Standard names and texts; features without controls; special purposes notice | CC pol 14, 15; POL B(f) | `TcfText.description` from the GVL; `TcfTexts.standardTexts.features` from the GVL's `standardTexts`, IAB's translation where synced, shown under the features heading; label `specialPurposesNotice`, filled from English where a locale lacks it; `src/tcf/ui.ts`, `CompileTcf` | `test/browser/tcf-layers.test.ts`: "CC pol 14 and 15, C7"; `TcfPublishTest`: the TCF texts match the fixture locale files (German features text from IAB's translation), a label a locale lacks is filled from English; `tcf-validate`: CC pol 14, 15, 29 |
| C8 | Vendors per purpose by consent and legitimate interest | CC pol 25 | Labels `consentVendors`, `legitimateInterestVendors` (W0); `src/tcf/ui.ts` | `test/browser/tcf-layers.test.ts`: "CC pol 25, C8"; `tcf-validate`: CC pol 25 |
| C9 | Vendor list details and switches, defaults off | CC pol 19-27 | `src/tcf/ui.ts`; Settings layer | `test/browser/tcf-layers.test.ts`: "CC pol 19, 26 and 27, C9", "CC pol 20, 21 and 23"; `test/browser/tcf.test.ts`: the settings layer saves single vendors; `tcf-validate`: CC pol 19 to 23 |
| C10 | Data categories with standard text | CC pol 28 | `TcfTexts.dataCategories` descriptions; `src/tcf/ui.ts`; `TcfTexts.dataCategories` with the GVL's descriptions, compiled (W2) | `test/browser/tcf-layers.test.ts`: "CC pol 28, C10"; `TcfPublishTest`: the TCF texts match the fixture locale files; `tcf-validate`: CC pol 28 |
| C11 | Device storage: duration, refresh, details | CC pol 24 | `TcfVendor.cookieRefresh`, `TcfVendor.deviceStorageDisclosureUrl`, labels `cookieRefresh`, `storageDisclosure` (W0); `src/tcf/ui.ts`; W2 compile; `TcfVendor.cookieRefresh`, `TcfVendor.deviceStorageDisclosureUrl` compiled and trimmed (W2); labels `cookieRefresh`, `storageDisclosure` (W0) | `test/browser/tcf-layers.test.ts`: "CC pol 24, C11"; `TcfPublishTest`: each vendor links its device storage disclosure; `tcf-validate`: CC pol 24, 26, 27 |
| C12 | How and how long the CMP stores the TC string | CC pol 30; POL B D(c)(VII); G-CMP | Label `storage` (W0); `src/tcf/ui.ts` | `test/browser/tcf-layers.test.ts`: "CC pol 30, C12"; `tcf-validate`: CC pol 30 |
| C13 | Every translation and customisation meets the criteria | G-AGR 3(a) | `src/tcf/tcf.css`: a cascade layer custom CSS cannot reach; labels in all 27 locales, unreviewed ([0023](decisions/0023-tcf-certification-choices.md)); No custom CSS on TCF projects (W2); all 27 locales allowed, unreviewed (0023) | `test/browser/tcf-layers.test.ts`: the two "C13" tests; `php artisan locales:check`; `bun tests/e2e/locales.ts --tcf` for overflow; `TcfPublishTest`: the banner rules of TCF are publish problems |
| C14 | Resurface from every page | CC pol 31 | `src/tcf/index.ts`: the settings button always shows on TCF projects, in the theme's corner or bottom left; pages with the cookie information have its button instead; `theme.settingsButton` or `tcf_settings.resurface_link`, else a publish problem (W2); the confirmation in the TCF tab where the settings button is off (W5) | `test/browser/tcf-layers.test.ts`: "CC pol 31, C14"; `TcfPublishTest`: the banner rules of TCF are publish problems; `bun tests/e2e/project.ts`: "TCF keeps … the confirmed way back"; `tcf-validate`: CC pol 31 |
| C15 | Withdraw as easily as accept | CC pol 32 | Settings layer | `test/browser/tcf-layers.test.ts`: "CC pol 32, C15"; `test/browser/tcf.test.ts`; `tcf-validate`: CC pol 32 |
| C16 | Google: ads personalisation named, data sharing disclosed, business.safety.google/privacy link | G-UCP | Label `google` (W0); `src/tcf/ui.ts`; W6 catalogue links | `test/browser/tcf-layers.test.ts`: "C16"; `tcf-validate`: C16 |

### Storage and re-consent

| # | Requirement | Source | Field or code | Check |
| --- | --- | --- | --- | --- |
| D1 | Remind users at least every 13 months | STR; regulators | `Policy.reaskAfterAcceptDays`, 183 to 396 (W0); `src/state.ts`: the wait after an accepted choice; `src/tcf/index.ts`: the TC string's own age, at most 396 days; `Policy.reaskAfterAcceptDays`, 183 to 396 (W0), compiled from `projects.reask_after_accept_days` (W2); the policy tab offers 6 to 13 months, 12 by default, and says TCF caps it (W5) | `test/unit/state.test.ts`; `test/browser/consent.test.ts` and `tcf.test.ts`: the "D1" tests; invalid fixtures `invalid/Config/reask-after-accept-*`; Invalid fixtures `invalid/Config/reask-after-accept-*`; `TcfOptionsTest`: the re-ask after an accept; `bun tests/e2e/project.ts`: "the policy offers the re-ask after an accept, says TCF caps it, …", "thirteen months … are kept"; `tcf-validate`: D1, with the page clock moved past the accept and the reject re-ask |
| D2 | Records of consent | POL | Consent records with the TC string; AC string: B6; Consent records with the TC string and the AC string | `bun tests/e2e/consent.ts`; B6; `tcf-validate`: D2, B6, CC proc 1 |

### Scope and regions

| # | Requirement | Source | Field or code | Check |
| --- | --- | --- | --- | --- |
| E1 | Banner for EEA, UK and Swiss users | POL | `gdprApplies` always true | `test/browser/tcf.test.ts`; `tcf-validate`: E1, E2 |
| E2 | TCF traffic never uses opt-out behaviour | POL; 0023 | `src/loader.ts`: opt-in in every region on TCF projects; `CompileProject`: opt-in for every region on TCF projects (W2) | `test/browser/tcf.test.ts`: "A3, E2"; `TcfPublishTest`: a TCF project is opt-in in every region; `tcf-validate`: E1, E2 |
| E3 | Group scope with its notice and link | POL I(1)(20)(b), B C(b)(VII), D(c)(II) | `cookieDomain` on a TCF config; `LocaleFile.links.group` from `projects.group_url`, required with `cookieDomain`; `src/tcf/index.ts`: the strings in the shared cookie; `src/tcf/ui.ts`: label `groupIntro` on the first layer in place of the "this website only" intro, `groupScope` with the legitimate interest controls, each followed by the `groupInfo` link; `cookieDomain` on a TCF config, `LocaleFile.links.group`, labels `groupScope`, `groupInfo` (W0); `src/tcf/ui.ts`: the notice on both layers; W2 stops refusing it; `cookieDomain` on a TCF config, `LocaleFile.links.group` from `projects.group_url`, required with `cookieDomain` (W2); labels `groupScope`, `groupInfo` (W0); W1 storage; W3 notice; the group page field in the project settings, required on TCF projects (W5) | `test/browser/tcf.test.ts`: the two "E3" tests; fixture `configs/tcf-shared-domain.json`; `TcfPublishTest`: a TCF project shares consent across subdomains; Fixture `configs/tcf-shared-domain.json`; `bun tests/e2e/project.ts`: "sharing consent asks for the page about the group of sites, …"; `tcf-validate`: CC pol 8 (E3), E3 |
| E4 | Swiss PurposeOneTreatment | STR | n/a | None |

### Consent Mode

| # | Requirement | Source | Field or code | Check |
| --- | --- | --- | --- | --- |
| F1 | Default before any tag, update after each choice | G-CM | Loader | `test/browser/consent.test.ts`; `test/browser/tcf.test.ts`: "F1, F2"; `bun run test:browser` in `packages/runtime`; `tcf-validate`: F1, F2, F4 |
| F2 | TCF mapping to Consent Mode signals | G-CM | `src/tcf/index.ts`; TCF module; the config has no `enableAdvertiserConsentMode` (schema) | `test/browser/tcf.test.ts`: the "F2" tests and "A17, F2"; `test/browser/tcf.test.ts`: ad signals follow the TCF choices for Google; `tcf-validate`: F1, F2 |
| F3 | Tag Manager template | G-CM | Gallery submission (Mike) | None |
| F4 | Limited ads after a reject | G-LTD | `Service.load: "tcf"` (W0); `src/loader.ts`; W6 templates; `Service.load: "tcf"` (W0), compiled from `services.load` with a TCF vendor only (W2); the load mode in the service dialog for an ad service with a TCF vendor on a TCF project, and the catalogue's `load` copied on TCF projects (`AddCatalogService::tcf`, W5) | `test/browser/tcf.test.ts`: the two "F4" tests on the fixture `configs/tcf-google.json`; invalid fixture `invalid/Config/limited-ads-without-tcf.json`; Fixture `configs/tcf-google.json`, invalid fixture `invalid/Config/limited-ads-without-tcf.json`; `TcfOptionsTest`: an ad service can run governed by TCF; `tests/Feature/Tcf/CatalogServiceTcfTest.php`; `bun tests/e2e/project.ts`: "an ad tag added from the catalogue loads after any choice, governed by TCF, …"; `tcf-validate`: F4 before a choice, after Reject all and after Accept all |
| F5 | Advanced mode with `ads_data_redaction` | G-CM | `Config.consentMode: "advanced"`, compiled from `projects.consent_mode`; `src/loader.ts`, `src/consent-mode.ts`; refused while a service lists signals that is not from a catalogue entry marked `"google": true` (`CompileProject::isGoogleTag`); `Config.consentMode: "advanced"` (W0); `Config.consentMode: "advanced"` (W0), compiled from `projects.consent_mode`, refused with signals on non-Google services (W2); basic or advanced in the policy tab, with what Google tags send before consent, `ads_data_redaction` and no `url_passthrough` (W5) | `test/browser/consent.test.ts`: the three "F5" tests on the fixture `configs/consent-mode-advanced.json`; `TcfOptionsTest`: advanced Consent Mode needs every service with signals to be a Google tag (YouTube is not); Fixture `configs/consent-mode-advanced.json`; `TcfOptionsTest`: advanced Consent Mode; `bun tests/e2e/project.ts`: "… explains advanced Consent Mode", "… advanced Consent Mode are kept" |

### Operations and process

| # | Requirement | Source | Field or code | Check |
| --- | --- | --- | --- | --- |
| G1 | IAB CMP membership and ID after a passed validator CSV | JOIN, VAL | Operator: [register](google-certification.md#1-register-with-iab-europe), [pass the Validator](google-certification.md#2-pass-the-cmp-validator-on-a-staging-site), [set the ID](google-certification.md#3-set-the-cmp-id), [renew](google-certification.md#keep-it); Operator | None (operator) |
| G2 | Public attestation naming the CMP ID | JOIN | Operator: [the CMP's attestation](google-certification.md#5-publish-your-attestation), [the publisher's](google-certification.md#the-publishers-attestation); Operator | None (operator) |
| G3 | Suspend publishers who misuse the CMP, notify IAB | POL | `app/Actions/Tcf/SuspendTcf.php`, `tcf:suspend`, `tcfSuspensions.*` (W2); W5 switch; [publisher terms](google-certification.md#4-terms-and-data-processing-agreement) and the [suspension runbook](google-certification.md#suspend-a-publisher); Settings, TCF suspensions with `tcfSuspensions.targets`, root only, and the suspension in the TCF tab's status (W5); W8 runbook | `tests/Feature/Tcf/TcfSuspensionTest.php`; `tests/Feature/Tcf/TcfSuspensionTargetsTest.php`; screenshots `evidence/compliance/admin/suspen*` |
| G4 | Fix breaches within 10 business days | POL, CC | Operator: [audit finding runbook](google-certification.md#an-audit-finding); W8 runbook | None (operator) |
| G5 | Google application: CMP ID, documentation, test login, live sites | G-FORM | Operator: [apply to Google](google-certification.md#6-apply-to-google), [publisher documentation](google-certification.md#publisher-documentation); W8 publisher documentation; operator | None (operator) |
| G6 | Recertify every 12 months, notify Google before material changes | G-CMP, G-AGR | Operator: [keep it](google-certification.md#keep-it), [material changes](google-certification.md#before-a-material-change), [recertification](google-certification.md#recertification); W8 process | None (operator) |
| G7 | Certification is per entity | G-AGR 2(f) | [Who applies](google-certification.md#who-applies): each operator applies with their own CMP ID | None (operator) |
