# 0023: TCF choices for certification readiness

Status: Adopted by Mike on 2026-11-29

## Problem

The gap analysis for [0022](0022-google-cmp-certification.md) ([evidence](../../evidence/compliance/google-cmp-gap.md)) left fifteen choices to Mike.

## Choice

- No certification application for now. crumb is fully ready, so that any operator of an install can register with IAB and apply to Google with ease. Nothing is tied to Coder's Cantina's entity; the docs describe the path for any operator.
- TCF projects are opt-in in every region; they never use opt-out behaviour.
- On TCF projects the public API cannot grant consent: `acceptAll()` and `accept()` open the banner, `rejectAll()` still works. The scanner clicks the real button.
- A new Global Vendor List republishes TCF projects automatically as a system publication without client approval; visitors are asked again only when the policy version changes. Catalogue patches publish the same way since [0027](0027-catalogue-patches-publish-themselves.md).
- Reject all stays on the first layer at equal weight, and still objects to every legitimate interest.
- An accepted choice is asked again after 12 months by default, settable from 6 to 13 months; TCF projects are capped at 13 months. Rejects stay at 6 months.
- No vendors are preselected. The editor offers Google (755) and the vendors linked to the project's services, warns on large lists and never offers "all vendors". No Google ad tech providers (ATPs) by default.
- The TCF module splits into a core for every page view (API, string, Consent Mode) under 4 KB gzipped and a UI part that loads with the banner under 6 KB.
- Publisher restrictions in the simple form: per purpose 2, 7, 9 and 10, "require consent instead of legitimate interest" for all flexible vendors.
- Google's Additional Consent (ACv2) is built before anyone applies to Google.
- Limited ads: an ad service can opt into "load after any choice, governed by TCF", so Google can serve limited ads after a reject. The default stays category gating. This reverses part of the 0007 amendment of 2026-11-28 for services that opt in.
- Advanced Consent Mode is offered per project, off by default, with a plain explanation of what Google tags send before consent; `ads_data_redaction` is on whenever it is used.
- TCF projects may offer all 27 locales with their labels marked unreviewed. Mike accepts the audit risk on translations (0009 stands).
- TCF projects may use shared subdomain consent ([0021](0021-subdomain-consent.md)): the TC string moves into the shared cookie, with the group-scope notice and per-property control the TCF Policy asks for.

## Rejected alternatives

Recorded per item in the gap analysis.

## Consequences

- Schema additions, all optional (major stays 1).
- The TCF budget of 0015 becomes two targets: core under 4 KB, UI under 6 KB.
- The 2026-11-29 note of 0007 (crumb is not certified) stays true.

## Affected contracts

[Consent model](../contracts/consent-model.md)
