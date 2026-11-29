# TCF certification evidence

What proves that a banner crumb publishes passes IAB's TCF CMP validation and meets Google's CMP requirements, for [decision 0022](../docs/decisions/0022-google-cmp-certification.md) and workstream W7 of the [gap analysis](compliance/google-cmp-gap.md#plan). Run on 2026-11-29 on branch `tcf-validate`, macOS, Chromium of Playwright 1.65.1.

## How it was checked

`bun run build && bun tests/e2e/tcf-validate.ts` boots the app in shared mode on SQLite with a fake IAB serving the fixture GVL (version 172, six vendors), IAB's CMP list and Google's ad tech providers (trimmed copies in `tests/Fixtures/tcf`). `tcf:sync` stores them, and the admin's own mutations set up two TCF projects that the client's person approves:

- **TCF blog** on `blog-tcf.localhost`: vendors 8, 21 and Google (755), publisher restrictions on purposes 2 and 7, ad tech providers 70, 89 and 108, Google Ad Manager left to TCF (limited ads), GA4 and Google Ads by category, re-ask after 200 days for an accept and 180 for a reject.
- **TCF group** on `news.shared.localhost` and `tv.shared.localhost`: consent shared across `shared.localhost`, with the page about the group.

Chromium visits the fixture blog with the published files and prints one line per check with its controls catalogue number ("CC tech", "CC pol", "CC proc") and the requirement of [docs/tcf.md](../docs/tcf.md#certification-readiness) it proves. Every TC string is decoded with iabtcf-es 1.5.22, every AC string with the runtime's decoder. The fake IAB then publishes GVL 173, GVL 174 and GVL 175 (vendor 8 deleted), and `tcf:sync` must republish both projects. A check a machine cannot decide prints `–` with its reason.

Result: 143 checks passed, 1 left to the operator (CC tech 5, the registered CMP ID), on 2026-11-29 after the fixes for a stale TC string and Google's legitimate interest. With `--validator` an earlier run of the same harness (129 checks) added IAB's CMP Validator: 138 passed; the Validator was not run again.

## Controls catalogue, CMP checklist

The catalogue is [IAB's controls catalogue for TCF Policies 5.0.b](https://iabeurope.eu/wp-content/uploads/261104-Controls-Catalogue-TCF.pdf) (file dated 2026-11-04, read 2026-11-29). "Harness" names the lines of `tcf-validate.ts`; where one check is printed for several strings, the count is in brackets. "Validator" is IAB's CMP Validator 2.4.0 on a staging-like install synced from IAB's real lists ([below](#iabs-cmp-validator)), where its check is automatic.

### Technical checks

| Check | What IAB audits | Harness | Result | Validator |
| --- | --- | --- | --- | --- |
| CC tech 1 | Consent signals only after an affirmative action: no TC string, or every consent off | Before a choice first no TC string, then one with every consent off; `crumb.acceptAll()`, `crumb.accept()` and Escape write nothing and send no record; a reload still stores nothing | Pass (3) | Manual |
| CC tech 2 | Reject all sets every consent off | Reject all: no purpose, vendor or special feature consent, every legitimate interest objected to | Pass | Manual |
| CC tech 3 | The API answers an updated string that maps the choices | Accept all consents to exactly the disclosed vendors and their purposes; switches changed in the settings give a new string from `getTCData` that maps them; the Accept all after vendor 8 left maps 21 and 755 | Pass (3) | Manual |
| CC tech 4 | `ping`, `addEventListener`, `removeEventListener` answer correctly | All three as CMP API 2.2 asks, the listener called in the registration tick; an unknown listener and version 1 refused | Pass | Pass |
| CC tech 5 | The CMP is registered and on the CMP list | `tcf:sync` stores the CMP list; the strings carry test ID 4095, which the list does not hold | Left to the operator | Fail: 4095 is not registered |
| CC tech 6 | GVL version above 0 and not above the latest | Every string read (before a choice, Reject all, Accept all, settings, group, GVL 174, GVL 175), and the republished configs of both projects on each list | Pass (10) | Pass |
| CC tech 7 | Current or penultimate GVL | Every string; GVL 173, 174 and 175 republish both projects at once; a returning visitor keeps their GVL 172 string while the CMP uses 173, and is asked again on 174 with no vendor deleted, the CMP serving a GVL 174 string without consents until the new choice | Pass (13) | Pass |
| CC tech 8 | Highest vendor ID with a signal not above the GVL's highest | Every string | Pass (6) | Pass |
| CC tech 9 | No legitimate interest for purposes 1, 3, 4, 5, 6 | Every string | Pass (6) | Pass |
| CC tech 10 | Created equals LastUpdated | Every string | Pass (6) | Pass |
| CC tech 11 | Created and LastUpdated without hours, minutes, seconds | Every string | Pass (6) | Pass |
| CC tech 12 | No signal for vendors the GVL marks deleted | Every string; GVL 175 deletes vendor 8, the returning visitor whose string has it is asked again, and the new string has no signal for it | Pass (9) | Pass |
| CC tech 13 | The disclosed vendors segment follows the core string | Every string: two segments, the second of type 3, Google disclosed | Pass (6) | Pass |

### Policy checks

| Check | What IAB audits | Harness | Result | Validator |
| --- | --- | --- | --- | --- |
| CC pol 1 | Prominent, covering most of the content | A modal dialog; the backdrop takes every click | Pass | Manual |
| CC pol 2 | Separate from terms and the privacy policy | A dialog of its own that only links the privacy policy | Pass, and a person's look | Manual |
| CC pol 3 | First layer: storage and access by third parties | The published intro, with the number of partners | Pass | Manual |
| CC pol 4 | First layer: processing of personal data | Intro | Pass | Manual |
| CC pol 5 | First layer: an example of personal data | "unique identifiers and browsing data" | Pass | Manual |
| CC pol 6 | Direct link to the third parties | "Partners (3)" opens the vendor list | Pass | Manual |
| CC pol 7 | Purposes and special features | Every purpose and special feature used, by IAB's names | Pass | Manual |
| CC pol 8 | Scope: service or group specific, a group link | "this website only"; with shared consent the group intro and its link | Pass (2) | Manual |
| CC pol 9 | Withdraw at any time, and how | The resurface label | Pass | Manual |
| CC pol 10 | Calls to consent and to customise | Reject all, Accept all, Settings | Pass | Manual |
| CC pol 11 | Matching text treatment, 5:1 each | Same font, size, style and weight; 17.9:1 light, 15.4:1 dark | Pass (2) | Manual |
| CC pol 12 | Number of third parties | "our 3 partners" | Pass | Manual |
| CC pol 13 | Modified stack texts flagged | No stacks; UseNonStandardTexts 0 in every string | Pass (7) | Manual |
| CC pol 14 | Standard names, feature explanation, features without controls | Purposes and features with the GVL's names and texts, IAB's standard feature text, no control on features or special purposes, the Appendix B(f) notice | Pass (3) | Manual |
| CC pol 15 | Standard texts and illustrations reviewable | Each purpose's text and illustrations equal the GVL's | Pass | Manual |
| CC pol 16 | Non-TCF vendors apart | Google's ad tech providers counted apart on the first layer and in a section of their own after the partners | Pass (2) | Manual |
| CC pol 17 | Legitimate interest information | First layer notice and link to the controls | Pass | Manual |
| CC pol 18 | Right to object | Same line | Pass | Manual |
| CC pol 19 | Vendors with purposes, special purposes, features, special features, legal bases, privacy link; granular choices | Each partner's facts and links; switches per purpose and per partner | Pass (2) | Manual |
| CC pol 20 | Opt-in per special feature | A switch for special feature 1 | Pass | Manual |
| CC pol 21 | Choices off by default | Every consent switch off, legitimate interests on until objected to | Pass | Manual |
| CC pol 22 | Legitimate interest: nature and scope of the data | Each such partner's purposes and data categories | Pass | Manual |
| CC pol 23 | Object per purpose and per vendor | Legitimate interest switches per purpose and per partner | Pass | Manual |
| CC pol 24 | Device storage duration, refresh, purpose-specific storage | Longest cookie lifetime, "renewed on each visit", the device storage disclosure link | Pass | Manual |
| CC pol 25 | Vendors per purpose by consent and by legitimate interest | Counts per purpose after the publisher restrictions | Pass | Manual |
| CC pol 26 | Vendors' legitimate interest at stake | Each claim linked | Pass | Manual |
| CC pol 27 | Retention periods | Days per purpose | Pass | Manual |
| CC pol 28 | Categories of data | Names and descriptions from the GVL | Pass | Manual |
| CC pol 29 | Modified illustrations flagged | The illustrations are the GVL's, unmodified | Pass | Manual |
| CC pol 30 | How and how long the CMP stores its signals | The storage label with the published 200 days | Pass | Manual |
| CC pol 31 | Resurface easily | The settings button on another page after a choice | Pass | Manual |
| CC pol 32 | Withdraw as easily as consent | Settings button and Reject all withdraw everything, the button at 5:1 | Pass | Manual |

### Enforcement procedures

| Procedure | What it covers | Harness | Result |
| --- | --- | --- | --- |
| CC proc 1 | Tampering with TC strings | The API answers, the stored strings and the consent records are the same strings, and nothing is written without a click | Pass (3) |
| CC proc 2 | Other breaches, 10 business days to fix | Operator: [audit finding runbook](../docs/google-certification.md#an-audit-finding) | Not testable |
| CC proc 3 | Vendors' GVL information | Vendors, not CMPs | Not applicable |

## Requirements of docs/tcf.md

Each requirement of the [traceability table](../docs/tcf.md#certification-readiness) with the harness lines that prove it end to end. Its unit and browser tests are named there.

| # | Harness | Result |
| --- | --- | --- |
| A1 | A1: `__tcfapi` pings before the first tag after the crumb tag, with the locator frame | Pass |
| A2 | CC tech 4 | Pass |
| A3 | A3, CC tech 4, "A3, A12" (a returning visitor gets `tcloaded` in the registration tick), "E1, E2, A3" (no region lookup) | Pass |
| A4 | A4: hidden before the layer, visible while it shows, hidden after the choice | Pass |
| A5 | A5: `getTCData` answers the same string | Pass |
| A6 | CC tech 13; "A6, B1": every published config and locale file validates against the schema | Pass |
| A7 | CC tech 10, 11 | Pass |
| A8 | "CC pol 13, A8, A19": service specific | Pass |
| A9 | CC tech 9 | Pass |
| A10 | CC tech 1, CC proc 1 | Pass |
| A11 | CC tech 2 | Pass |
| A12 | CC tech 3, 12 | Pass |
| A13 | CC tech 6, 7; "A13, A15": a new GVL is a system publication in the history | Pass |
| A14 | A14: a second `tcf:sync` within the max-age asks IAB for nothing | Pass |
| A15 | "A13, A15": a new GVL alone asks nobody again. A new policy version: `RepublishTcfProjectsTest` | Pass |
| A16 | CC tech 5 | Left to the operator |
| A17 | A17: restrictions of type 1 for purpose 2 on 8, 21, 755 and for 7 on 21, 755, before a choice and after Accept all; CC pol 25 | Pass |
| A19 | "CC pol 13, A8, A19": language EN, publisher country AT | Pass |
| A20 | Not in the harness: `test/unit/tcstring.test.ts` | Not run here |
| B1 | B1: `2~~dv.70.89.108` after Reject all, `2~70.89.108~dv.` after Accept all, `2~70~dv.89.108` after one provider | Pass |
| B2 | `tcf:sync` stores Google's providers (CC tech 5 line); filtering against the GVL: `AdditionalConsentTest` | Pass |
| B3 | "B1, B3": `TCData.addtlConsent` | Pass |
| B4, B5 | CC pol 16 | Pass |
| B6 | "D2, B6, CC proc 1": the records hold the AC string | Pass |
| C1 to C12 | CC pol 1 to 30, as in the table above | Pass |
| C13 | Not in the harness: custom CSS is a publish problem (`TcfPublishTest`), locales by `bun tests/e2e/locales.ts --tcf` | Not run here |
| C14 | CC pol 31 | Pass |
| C15 | CC pol 32 | Pass |
| C16 | C16: the Google sentence and its link to business.safety.google/privacy | Pass |
| D1 | D1: with the page's clock moved, an accept is asked again after 200 days and not after 199, a reject after 180 and not after 179 | Pass |
| D2 | "D2, B6, CC proc 1" | Pass |
| E1, E2 | "E1, E2, A3": `gdprApplies` true, no region lookup | Pass |
| E3 | CC pol 8 (E3); E3: the TC string in a `crumb-tcf` cookie for `shared.localhost` answers on `tv.shared.localhost` without asking | Pass |
| E4 | Not applicable | |
| F1 | "F1, F4": the denied default stands before a choice; "F1, F2": an update after each choice | Pass |
| F2 | "F1, F2": Accept all grants the ad signals for Google, Reject all denies them; "F2": with purpose 7's legitimate interest on and Google's objected to, `ad_user_data` is denied and the other two granted | Pass |
| F3 | Tag Manager gallery, Mike | Not testable |
| F4 | F4: the ads tag left to TCF loads after Reject all, GA4 only after Accept all, neither before a choice | Pass |
| F5 | Not in the harness: `test/browser/consent.test.ts` "F5" | Not run here |
| G1 to G7 | Operator steps in [Google certification](../docs/google-certification.md) | Not testable |

## IAB's CMP Validator

The Validator is a public Chrome extension (Chrome Web Store ID `ffhhjklgcfabkpholngojpkijlafjooc`, version 2.4.0, its own footer says "IAB Europe 2026"). It needs no account and no registered CMP ID to run.

What `--validator` does:

1. Downloads the CRX from the store's public endpoint `https://clients2.google.com/service/update2/crx?response=redirect&...&x=id%3Dffhhjklgcfabkpholngojpkijlafjooc%26uc` (HTTP 200, a CRX3 file of 470 KB) into a temp directory and unpacks it by skipping the CRX3 header.
2. Boots a second install with the default list URLs, so `tcf:sync` stores IAB's real GVL (version 187 on 2026-11-29), IAB's CMP list and Google's provider list, and publishes a TCF project with vendors 755, 21 and 52 and restrictions on purposes 2 and 7. The Validator compares with IAB's live lists: on the fixture GVL 172 it fails tech 7 and 12 because the list is from 2022, not because of crumb.
3. Loads the unpacked extension in a persistent Chromium context with `--load-extension`, headless. Playwright's own Chromium 1255 was not installed beyond its headless shell, which cannot load extensions, so the run used Chrome for Testing 1248 from Playwright's cache through `CRUMB_VALIDATOR_BROWSER`; `bunx playwright install chromium` makes the flag work without it.
4. Opens the staging page as a first-time visitor, clicks Accept all as the guide asks, and does what a click on the toolbar icon does (the extension's `background.js` injects its `index.html` as an iframe over the page), since a script cannot click the toolbar.
5. Reads each automatic check's icon, compared byte for byte with the extension's own `automated-check.png` and `automated-decline.png`, and writes [validator.json](tcf-certification/validator.json) and a [screenshot](tcf-certification/validator.png).

Result on `http://staging-tcf.localhost/` with GVL 187 and CMP ID 4095:

| Check | Validator |
| --- | --- |
| Summary | CMP ID 4095, CMP version 1, TCF API version 2.2, TCF policy version 5, GDPR applies true, CMP found: NOT FOUND |
| CC tech 1 to 3 | Manual |
| CC tech 4, 6 to 13 | Pass |
| CC tech 5 | Fail: 4095 is not on IAB's CMP list |
| CC pol 1 to 32 | Manual |

Tech 5 passes only with a CMP ID IAB issued, which IAB issues after a passed validation: the operator asks IAB which ID to validate with ([Google certification, step 2](../docs/google-certification.md#2-pass-the-cmp-validator-on-a-staging-site)). The download and the run reach Google's and IAB's servers, so the flag is not part of the default run.

## What stays manual

- **The Validator's manual checks**: tech 1 to 3 and pol 1 to 32 are marked Pass or Fail by a person in the Validator, who then saves and sends the CSV to IAB. The harness lines above answer each of them, but IAB accepts the Validator's CSV, not this file. The harness does not click the manual buttons or download the CSV: those are the applicant's statements.
- **CC tech 5**: registering with IAB and running the Validator with the ID IAB gives (G1).
- **Legal review of the texts**: the TCF labels in `locales/tcf/` are unreviewed drafts in every locale, including English and German. The harness checks that the published texts are shown where the catalogue asks, and quotes key phrases of the English intro, not that they are correct, complete or well translated. The purpose, feature and data category texts come from the GVL.
- **CC pol 2** is also a judgement of the page as a whole: the harness checks the dialog stands apart and only links the privacy policy, a person checks the publisher's page.
- **Real pages**: the fixture blog is a single static page. A publisher's site with its own CSS, frames and tags, a phone, and a Google ad product on a live site are for the staging and live runs of [Google certification](../docs/google-certification.md#apply).
- **The other operator requirements** G1 to G7, and F3 (Tag Manager gallery).

## Rerun

```sh
bun run build
bun tests/e2e/tcf-validate.ts
CRUMB_VALIDATOR_BROWSER="<path to a Chromium>" bun tests/e2e/tcf-validate.ts --validator
```

Ports are chosen free at start. `--validator` rewrites `evidence/tcf-certification/validator.json` and `validator.png`.
