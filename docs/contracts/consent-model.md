# Consent model

Owns the consent semantics and the wire formats the runtime depends on: the published config, the locale files and the consent beacon. The control plane writes them, the runtime reads and sends them.

The formats are defined in [schema.v1.json](schema.v1.json) as `$defs/Config`, `$defs/LocaleFile` and `$defs/Beacon`. The TypeScript types in `packages/runtime/src/contract.ts` are generated from it, and [packages/fixtures](../../packages/fixtures/README.md) holds fixtures that validate against it. Where this page and the schema disagree, the schema wins and this page gets fixed.

## Schema versions

`schema` in the config and the locale file is the major version, now 1. A runtime reads every config of its own major. Adding an optional field keeps the major. Removing, renaming or narrowing a field, or adding a required one, raises it. Either kind of change needs a schema version decision by Compliance before it lands.

## Terms

- **Category**: a purpose group a visitor accepts or rejects. Fixed keys: `necessary` (always on, no toggle), `functional`, `analytics`, `marketing`. Projects can add custom categories with their own key and texts.
- **Service**: one vendor integration on a site, such as Google Analytics or YouTube. It belongs to exactly one category, lists its cookies and storage keys, its vendor, purposes, retention and privacy policy URL, and optionally its Consent Mode v2 signals and TCF vendor ID.
- **Policy**: the project's consent mode per region. A default mode plus region overrides.
- **Config version**: a monotonically increasing integer per project, raised on every publish.
- **Consent scope**: the set of categories and services a visitor was asked about. A publish that adds a service, adds a category, or moves a service to another category changes the scope. A text or theme change does not.
- **Consent state**: what the visitor chose, stored by the runtime in a first-party cookie `crumb` (and mirrored to localStorage) after the choice.
- **Banner experiment**: variant b of the banner (layout, position, theme tokens, first-layer texts) shown to a share of new visitors, against the main banner as variant a ([0017](../decisions/0017-banner-experiments.md)). Starting, stopping or changing one is not a scope change.

## Modes

| Mode | Before choice | Banner | GPC |
| --- | --- | --- | --- |
| `opt-in` | Only `necessary` runs | Accept all, reject all and settings on the first layer, equal weight | Ignored, nothing runs anyway |
| `opt-out` | Categories the policy preselects run | Notice with settings and reject | A GPC signal rejects all non-necessary categories |

`notice-only` is out of scope. A region without an override uses the default mode. When the runtime has no region signal, it uses `opt-in`.

## Regions and geo

Region keys are ISO 3166-1 alpha-2 country codes plus groups `EEA`, `UK`, `CH` and `US-<state>`. Geo comes from, in this order:

1. A country the CDN injected into the config request (`CloudFront-Viewer-Country`, Bunny's or Cloudflare's header). An edge function answers the pointer `p_<projectKey>.js` with `self.crumbRegion="<region>";` followed by the project file, instead of redirecting; US states as `US-<state>`. The runtime reads `self.crumbRegion` when it starts, so a site whose server knows the country can also set it in an inline script before the crumb tag.
2. The lookup endpoint in the control plane, using DB-IP Lite: `GET <endpoint>/region`, answering `{"region": "<region>"}` or `{"region": null}` with `Access-Control-Allow-Origin: *`. A US address the database names no state for answers `US`. Only called when the project has region overrides and the banner must ask; the runtime waits 1.5 s at most.
3. No signal: `opt-in`.

A region's mode is its own override, then its country's, then its group's (`EEA`, `UK` for `GB`), then the default.

## Asking again

The runtime asks again when:

- the stored state's config version has a different consent scope from the current config (the published config lists the scope version separately from the config version), or
- the visitor rejected and the policy's re-ask wait has passed. Default 6 months, set per project, so a change in law is a config change, or
- the policy's consent lifetime (`consentLifetimeDays`) has passed since any choice, accept or reject. Default 365 days, at most 395, since Chromium caps cookies at 400 days. The consent cookie lives as long.

## Published config

One file per project and version, `p_<projectKey>.v<version>.js`, which is the runtime loader with this config inlined, plus a pointer `p_<projectKey>.js` with a short cache time that loads the current version. An abridged example; `$defs/Config` has every field:

```json
{
  "schema": 1,
  "project": "abc123",
  "version": 42,
  "scopeVersion": 7,
  "endpoint": "https://crumb.example/api/consent",
  "policy": { "default": "opt-in", "regions": { "US-CA": "opt-out" }, "reaskAfterRejectDays": 182, "consentLifetimeDays": 365 },
  "categories": [{ "key": "analytics", "preselected": false }],
  "services": [{ "key": "ga4", "category": "analytics", "consentMode": ["analytics_storage"], "tcfVendor": null }],
  "locales": { "default": "de", "available": ["de", "en", "fr"], "base": "https://cdn.example/l/abc123.v42/" },
  "theme": { "layout": "box", "position": "bottom-right", "tokens": {}, "css": "" },
  "tcf": null
}
```

Texts are not inlined. Each locale is its own static file at `<locales.base><locale>.json` (`$defs/LocaleFile`), served with `Access-Control-Allow-Origin: *` and loaded with the banner UI only when there is no stored consent or a blocked iframe needs a placeholder. It holds the banner texts, a name and description per category, and name, vendor, description and privacy policy URL per service. The config keeps only what the loader needs to act: each service's category, hosts, cookie and storage names, Consent Mode signals and TCF vendor.

While a project runs a banner experiment, the config carries `experiment` (`$defs/Experiment`): its `id`, `split` (percent of visitors on variant b, 10 to 90), `since` (the first config version that ran it) and variant b's `theme`, whose custom CSS is the main banner's. Variant b's texts are full locale files at `<locales.base><locale>.b.json`. The runtime picks the variant from FNV-1a over the experiment id and the consent ID, which it creates when it starts and stores only with the choice, so a variant needs no storage. A visitor whose stored choice is older than `since` keeps the main banner.

Every service lists the `hosts` its scripts and iframes come from, so the runtime can block tags injected after load without markup. `necessary` is always among the categories. `preselected` only has an effect in opt-out regions.

## Shared consent

A project can share one choice across its domains ([0016](../decisions/0016-shared-consent-across-domains.md), proposed). `sharing` (`$defs/Sharing`) is absent unless the project turns something on.

- `cookieDomain`: the consent cookie is stored on this parent domain on every host under it, so subdomains share one choice. The control plane accepts only a parent of one of the project's domains, never a public suffix.
- `handoff`: the project's domains. Links to another of them carry the stored choice in a `crumb` query parameter. The target adopts it when it is newer and the referrer is another listed domain, then removes the parameter from the address. This puts the consent ID in the URL, so it is off by default.

## Site markup

How a site marks what crumb controls. The runtime owns the behaviour, this page owns the attributes.

```html
<!-- first in <head>, synchronous, so it runs before any tag it controls -->
<script src="https://cdn.example/p_abc123.js"></script>

<!-- a script that waits for consent to the service ga4 -->
<script type="text/plain" data-crumb="ga4" src="https://www.googletagmanager.com/gtag/js?id=G-XXXX"></script>

<!-- an iframe that waits for consent, with a click-to-load placeholder meanwhile -->
<iframe data-crumb="youtube" data-src="https://www.youtube.com/embed/xyz"></iframe>
```

`data-crumb` names a service key. A service key the config doesn't list never runs. Scripts and iframes added later without markup are matched against the services' `hosts`.

The runtime exposes `window.crumb`: `acceptAll()`, `rejectAll()`, `accept(categories)`, `open()` for the settings layer, and `state()`. It fires `crumb:change` on `window` after every change. The scanner's accept-all pass calls `acceptAll()`. [packages/runtime](../../packages/runtime/README.md) documents the API, the published files and the stored state.

## TCF

Projects that sell programmatic ads can enable IAB TCF 2.3 ([0007](../decisions/0007-tcf-in-v1.md)); the installation must have a CMP ID. A TCF project's config carries `tcf` (`$defs/TcfConfig`): the CMP ID and version, the GVL version and its `policyVersion`, the selected vendor IDs and the publisher's country. Every locale file of the project carries `tcf` (`$defs/TcfTexts`): the GVL's purposes, special purposes, features, special features and data categories in that language, crumb's labels around them, and the declarations of the selected vendors (purposes by legal basis, retention, data categories, device storage, privacy and legitimate interest URLs). The config stays small because it runs on every page view; the texts load with the banner.

- The project file of a TCF project runs the `__tcfapi` stub before the loader. The loader then loads the TCF module, which answers `ping`, `addEventListener` and `removeEventListener` (CMP API v2.2) and adds purposes, features and vendors with their switches to both layers of the banner. A project without `tcf` loads none of it.
- GDPR applies to all traffic of a TCF project (`gdprApplies` is always true).
- The TC string has the core segment and the disclosed vendors segment, which TCF 2.3 makes mandatory: every selected vendor counts as disclosed. No publisher restrictions, no publisher TC segment.
- Before a choice the banner announces `cmpuishown` with legitimate interests established and no consent. Accept all consents to every purpose, special feature and vendor the selected vendors declare for consent and keeps their legitimate interests. Reject all withholds every consent and objects to every legitimate interest. The settings layer sets each one; switching a legitimate interest off objects to it. Without the visitor's own TCF switches (the `crumb` API, a GPC reject), the TCF choices are all when every category was accepted and none otherwise.
- Categories still decide what crumb unblocks: a service with a `tcfVendor` runs when its category is accepted, and the vendor reads its TCF signals through `__tcfapi`.
- The TC string is stored in localStorage under `crumb-tcf` and sent as the beacon's `tcString`. Changing the vendor selection or the policy version changes the consent scope, so visitors are asked again.
- Microsoft UET consent mode: on projects with a service that lists `ad_storage` or loads from `bat.bing.com`, the loader also pushes `uetq.push("consent", "default" | "update", { ad_storage })`, granted when such a service is allowed. It follows the categories, also on TCF projects.
- Consent Mode v2 alongside TCF: on TCF projects the loader keeps `ad_storage`, `ad_user_data` and `ad_personalization` denied; the TCF module grants each from Google's mapping (purpose 1; purposes 1 and 7; purposes 3 and 4, by consent or a legitimate interest not objected to), only with consent for Google (vendor 755) and only when an accepted service lists the signal.

## Consent beacon

Sent with `navigator.sendBeacon` after each choice to the config's `endpoint`, as a JSON string, so the request is `text/plain` and needs no CORS preflight. No cookies, no auth. `choices` has one entry per non-necessary category. `region` is null without a region signal.

```json
{ "project": "abc123", "version": 42, "consentId": "<random v4 uuid>", "choices": { "analytics": true, "marketing": false }, "mode": "opt-in", "region": "AT", "gpc": false, "tcString": null }
```

During an experiment the beacon of a visitor's first choice after the banner was shown carries `variant` (`a` or `b`); later choices, returning visitors and a GPC reject without a banner carry none. A `variant` for a version without an experiment is refused.

The server records a beacon only for a published config version of the project, with choices for that version's categories, and answers `204`; the runtime ignores the answer. It adds the timestamp, the truncated IP and the browser family. The consent ID is generated in the browser and stored in the consent state, so a visitor can quote it in a data request.

## Consent records

Append-only rows: consent ID, project, config version, choices, mode, region, GPC flag, TC string when present, experiment variant when present, timestamp, IP truncated to /24 or /48, browser family. Retention defaults to 3 years after the record, set per team. Exports per client as CSV and PDF.
