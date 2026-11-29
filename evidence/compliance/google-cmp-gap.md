# Gap analysis: IAB TCF validation and Google CMP certification

Research of 2026-11-29 for [decision 0022](../../docs/decisions/0022-google-cmp-certification.md), read-only, on `integration`. Sources were fetched that day; scratch copies were kept outside the repository.

## Verdict

The TC string encoder and the CMP API are in good shape. crumb would still fail IAB validation and Google certification today, for five reasons:

1. Three code paths can write positive consent signals without a click in the TCF UI. IAB treats this as its most serious breach (immediate suspension for at least 4 weeks).
2. The GVL version is fixed at publish time, so the "current or penultimate GVL" check fails about two weeks after a publish.
3. Several second-layer disclosures the controls catalogue audits are missing.
4. No Additional Consent and no publisher restrictions.
5. Google only accepts applicants that already hold an IAB CMP ID.

Three assumptions in the repository were wrong:

- `evidence/m07-tcf.md` says the CMP Validator is for registered CMPs. It has been public in the Chrome Web Store since May 2023, and new CMPs may run it on a staging site.
- Test CMP ID 2 (`docs/tcf.md`) is a real, active CMP: AppConsent by SFBX, which is also Google certified.
- The current TCF Policy is version 2026-05-29.5.0.b; it is not in the pinned checkout and adds a requirement crumb does not meet (Appendix B, B(f)).

## Sources

| Key | Source |
| --- | --- |
| CC | IAB controls catalogue for TCF Policies 5.0.b, November 2026: https://iabeurope.eu/wp-content/uploads/261104-Controls-Catalogue-TCF.pdf |
| POL | TCF Policies 2026-05-29.5.0.b: https://iabeurope.eu/iab-europe-transparency-consent-framework-policies/ |
| API, STR | `.sources/iab-tcf-spec/TCFv2/` at `703fc29`: CMP API v2, consent string and vendor list formats v2 |
| VAL | CMP Validator guide: https://iabeurope.eu/wp-content/uploads/TCF-v2.2-CMP-Validator-User-Guide_15052023.pdf, https://iabeurope.eu/tcf-compliance-programmes/ |
| JOIN, FAQ | https://iabeurope.eu/join-the-tcf/, https://iabeurope.eu/tcf-faqs/ |
| LISTS | https://cmp-list.consensu.org/v2/cmp-list.json, https://vendor-list.consensu.org/v3/vendor-list.json |
| G-PUB, G-CMP | https://support.google.com/admanager/answer/13554116, https://support.google.com/admanager/answer/13554020 |
| G-FORM, G-AGR | https://support.google.com/admanager/contact/cmp_certification_interest, https://business.safety.google/consentmanagementrequirements/ |
| G-AC | https://support.google.com/admanager/answer/9681920, https://storage.googleapis.com/tcfac/additional-consent-providers.csv |
| G-TCF, G-ERR, G-LTD | https://support.google.com/admanager/answer/9805023, https://support.google.com/admanager/answer/9999955, https://support.google.com/admanager/answer/9882911 |
| G-CM | https://developers.google.com/tag-platform/security/guides/implement-TCF-strings, https://developers.google.com/tag-platform/security/concepts/cmp |
| G-UCP | https://www.google.com/about/company/user-consent-policy/, https://www.google.com/about/company/user-consent-policy-help/, https://support.google.com/adsense/answer/16758589 |
| G-PART | https://cmppartnerprogram.withgoogle.com/ |

Not reached or not confirmed: Google's detailed certification criteria (sent after the intake form; G-CMP names CC policy check 30), the CMP Partner Program criteria, `register.consensu.org/cmp` (403), a "13 months" error code attributed to Google (not on the pages fetched; the IAB spec says "at least every 13 months"), and whether the validator tests the disclosed vendors segment.

## Requirements

Status: met, partial, missing, n/a.

### Technical API and TC string

| # | Requirement | Source | Status | Change |
| --- | --- | --- | --- | --- |
| A1 | `__tcfapi` always a function, stub before any tag, postMessage proxy, locator frame | API | Met (`tcf/stub.ts`) | None |
| A2 | `ping`, `addEventListener`, `removeEventListener` | CC tech 4 | Met | None |
| A3 | `addEventListener` calls back on registration; Google falls back after 500 ms of `stub` or silence | API; G-ERR 2.1a; G-CM | Partial: callbacks wait for the first TC string, up to 1.5 s on a first visit | Call back at once; build the pre-choice model from the config; skip the region wait on TCF projects |
| A4 | `displayStatus` correct | API | Partial: stays `visible` after closing settings without a choice | Tell the TCF module when a layer closes |
| A5 | `getTCData` | API, deprecated | Refused | Answer it for older vendor tags |
| A6 | Core plus disclosed vendors segment, Google (755) disclosed | CC tech 13; G-ERR 1.4 | Met | None |
| A7 | Created equals LastUpdated at day precision | CC tech 10, 11 | Met | None |
| A8 | Service-specific scope | STR; G-ERR 5.1, 5.2 | Met | None |
| A9 | No legitimate interest for purposes 1, 3 to 6 | CC tech 9 | Met | None |
| A10 | Consent only after a clear affirmative action in the UI | CC tech 1, 3; POL 5(3) | Partial, highest risk: `crumb.acceptAll()` writes full consent without the UI; a lost TC string is rebuilt from categories; opt-out regions (E2) | Public API can only reject or open the banner on TCF projects; a lost string asks again |
| A11 | Reject all sets every consent signal off | CC tech 2 | Met | None |
| A12 | Signals match the disclosures, deleted vendors 0 | CC tech 3, 12; POL 5(8) | Partial: a restored string keeps bits for vendors removed since | Validate on restore (policy version, CMP ID, vendors in config), else ask again |
| A13 | GVL in use is current or penultimate | CC tech 6, 7 | Partial, fails in practice: fixed at publish | Republish TCF projects when `tcf:sync` stores a new list |
| A14 | GVL fetched server side, cached | STR | Met | None |
| A15 | Policy version change asks again | STR; POL 5(7) | Met once a publish happens | Covered by A13 |
| A16 | Registered CMP ID, not deleted | CC tech 5; G-ERR 3.1 | Missing; test ID 2 is real | Registration (Mike); change the fixture ID; sync the CMP list and refuse unlisted IDs |
| A17 | Publisher restrictions | POL 5(9); G-TCF | Missing | Encode restrictions, reflect them in UI and `TCData` |
| A19 | Valid language code, publisher country | G-ERR 7.7 | Met | None |
| A20 | Special-purpose-only vendors without a legitimate interest bit | STR | Met | None |

### Additional Consent

All missing. Optional for Google's certification (audited only if claimed), required for publishers whose mediation partners are not in the GVL.

| # | Requirement | Change |
| --- | --- | --- |
| B1 | ACv2 string `2~<consented>~dv.<disclosed>`, no repeats | Encoder, tested against Google's four examples |
| B2 | Only IDs from Google's ATP file, none the GVL lists | Server-side sync of the CSV, filtered against the GVL |
| B3 | `addtlConsent` in `TCData` | Add to `tcData()` |
| B4 | Only beside a TC string; each ATP named with its privacy link | UI list from the ATP file |
| B5 | Non-TCF vendors visibly separate | Own section, counted on the first layer |
| B6 | Records | `acString` in the beacon and records |

### UI and disclosures

| # | Requirement | Source | Status | Change |
| --- | --- | --- | --- | --- |
| C1 | Modal or banner covering substantially all content | CC pol 1 | Partial: box and bar allowed on TCF projects | Force the modal layout |
| C2 | First layer: storage, personal data with example, vendor count, vendor list link, purposes, special features, scope | CC pol 3-8, 12 | Met in English | Locales: C13 |
| C3 | First layer says how to resurface the UI | CC pol 9 | Partial | Name the settings button |
| C4 | Calls to action to consent and to customise | CC pol 10 | Met | None |
| C5 | Primary buttons share treatment, 5:1 contrast | CC pol 11 | Partial: theme check requires 4.5:1 | 5:1 on TCF projects |
| C6 | Legitimate interest notice, right to object, link from the first layer | CC pol 17, 18 | Partial | Second link to the legitimate interest controls |
| C7 | Standard names and texts; features without controls; special purposes notice | CC pol 14, 15; POL B(f) | Partial | Sync feature texts, add the B(f) label |
| C8 | Vendors per purpose by consent and legitimate interest | CC pol 25 | Missing | Counts per purpose, each opening the vendors |
| C9 | Vendor list details and switches, defaults off | CC pol 19-27 | Met | None |
| C10 | Data categories with standard text | CC pol 28 | Partial: names only | Show descriptions |
| C11 | Device storage: duration, refresh, details | CC pol 24 | Partial | Show refresh, link the disclosure |
| C12 | How and how long the CMP stores the TC string | CC pol 30; G-CMP | Missing | New label |
| C13 | Every translation and customisation meets the criteria | G-AGR 3(a) | Partial: 27 unreviewed TCF locales; custom CSS can hide TCF content | Only checked locales on TCF projects; no custom CSS on TCF projects |
| C14 | Resurface from every page | CC pol 31 | Partial: settings button optional | Required on TCF projects, or a confirmed footer link |
| C15 | Withdraw as easily as accept | CC pol 32 | Met | None |
| C16 | Google: ads personalisation named, data sharing disclosed, business.safety.google/privacy link | G-UCP | Partial: catalogue links policies.google.com/privacy | Fix links; Google sentence when vendor 755 is selected |

### Storage and re-consent

| # | Requirement | Status | Change |
| --- | --- | --- | --- |
| D1 | Remind users, at least every 13 months (spec); regulators 6 to 24 months | Missing: accepted choices never expire | Re-ask after accepted choices, capped on TCF projects |
| D2 | Records of consent | Met for the TC string | Add the AC string |

### Scope and regions

| # | Requirement | Status | Change |
| --- | --- | --- | --- |
| E1 | Banner for EEA, UK, Swiss users | Met | None |
| E2 | TCF traffic never uses opt-out behaviour | Partial: opt-out regions can write full TCF consent through "Close" with preselected categories | Force opt-in in every region for TCF projects |
| E3 | Service-specific scope; group scope needs notice and control | Met: shared subdomain consent refused on TCF projects | Decision |
| E4 | Swiss PurposeOneTreatment | n/a | None |

### Consent Mode

| # | Requirement | Status | Change |
| --- | --- | --- | --- |
| F1 | Default before any tag, update after each choice | Met | None |
| F2 | TCF mapping to Consent Mode signals | Met, stricter (requires vendor 755) | Keep; do not also set `enableAdvertiserConsentMode` |
| F3 | Tag Manager template | Partial: not in the gallery | Submission (Mike) |
| F4 | Limited ads after a reject | Partial: ad tags are category gated, so none load | Decision |
| F5 | Advanced mode, `ads_data_redaction`, `url_passthrough` | Missing | Decision |

### Operations and process

| # | Requirement | Status |
| --- | --- | --- |
| G1 | IAB CMP membership (EUR 1,575 a year); ID issued after a passed validator CSV; staging site allowed | Missing, Mike |
| G2 | Public attestation naming the CMP ID | Missing, Mike |
| G3 | Suspend publishers who misuse the CMP, notify IAB | Missing: no operator switch or runbook |
| G4 | Fix breaches within 10 business days | Missing: no runbook |
| G5 | Google application: CMP ID, documentation, test login, live sites | Missing, Mike |
| G6 | Recertify every 12 months, notify Google before material changes | Missing: no process |
| G7 | Certification is per entity | Affects self-hosters |

## Klaro

Klaro (https://github.com/kiprotect/klaro, BSD-3-Clause) is on neither Google's certified list nor IAB's CMP list; KIProtect wrote on 2023-12-07 that it does not plan to implement the TCF (https://klaro.org/blog/klaro-and-the-new-google-requirements-for-cmps-tcf-). No code was copied.

| Topic | Klaro | crumb |
| --- | --- | --- |
| TCF | None | Built, tested against iabtcf-es |
| Additional Consent | None | None |
| Google certified | No | No |
| Consent Mode v2 | Site owner writes `gtag('consent', …)` per service | Built in per service, TCF mapping, Tag Manager template |
| Tag control | `type="text/plain"` with `data-name`, per-service hooks | `data-crumb`, host matching for injected tags, managed scripts |
| Consent lifetime | Expiry on every choice | Only rejects are re-asked (D1) |
| Config change | Manual version | Scope version computed at publish |
| Proof of consent, geo, GPC, scanner, tenancy | Not in the open source part | Built |

Worth taking: one expiry for accepted choices too, per-service hooks for agencies with their own code, an `ads_data_redaction` option.

## Plan

| # | Workstream | Delivers |
| --- | --- | --- |
| W0 | Contract and decisions | Optional schema fields (restrictions, ATP IDs, re-ask and maximum age, standard texts, labels, storage disclosure URL, `acString`); a fixture CMP ID that is no real CMP |
| W1 | Signal integrity (runtime TCF core) | A3, A4, A5, A10, A12, A17 encoding, D1, E2 |
| W2 | Control plane | Automatic republish on a new GVL, CMP list guard, forced opt-in, standard texts, publish problems for layout, settings button, custom CSS and 5:1 contrast |
| W3 | TCF UI and texts | C1, C3, C6, C7, C8, C10, C11, C12, C16 |
| W4 | Additional Consent | B1 to B6 |
| W5 | Admin | Restrictions, ATP picker, vendor presets, status panel, operator suspension switch |
| W6 | Consent Mode and Google tags | Catalogue links, AdSense and Google Publisher Tag templates, decisions on limited ads and advanced mode |
| W7 | Validation harness | `tests/e2e/tcf-validate.ts` asserting every controls catalogue check, the IAB validator extension in Chromium, `evidence/tcf-certification.md` |
| W8 | Docs and operations | Publisher documentation for Google, runbook for suspension, breaches and recertification |

Order: W0, then W1 and W2, then W3 and W6, then W4, W5, W7; W8 alongside. The TCF module (4,121 of 5,120 B) will exceed its budget with W3 and W4.

## Mike's steps, in order

1. Settle the decisions below.
2. Legal review of the DE and EN TCF labels and the new texts, after W3's draft.
3. A public staging site and one live site with a Google ad product.
4. Register as a CMP with IAB Europe (EUR 1,575 a year), after W1 to W3 pass W7 on staging.
5. Run the validator's manual checks, send the CSV to IAB.
6. Set the CMP ID on hosted crumb, publish the attestation in the privacy policy.
7. Update the hosted terms and DPA (publishers' TCF duties, right to suspend).
8. Submit Google's intake form, after step 6 and W4.
9. Optional: Tag Manager gallery, CMP Partner Program.
10. Recurring: IAB fee, Google recertification every 12 months, audit findings within 10 business days.

## Decisions

The fifteen recommendations of the analysis, with Mike's answers, are recorded in [decision 0023](../../docs/decisions/0023-tcf-certification-choices.md).
