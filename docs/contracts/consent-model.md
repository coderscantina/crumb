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
- the visitor rejected and the policy's re-ask wait has passed. Default 6 months, set per project, so a change in law is a config change.

## Published config

One file per project and version, `p_<projectKey>.v<version>.js`, which is the runtime loader with this config inlined, plus a pointer `p_<projectKey>.js` with a short cache time that loads the current version. An abridged example; `$defs/Config` has every field:

```json
{
  "schema": 1,
  "project": "abc123",
  "version": 42,
  "scopeVersion": 7,
  "endpoint": "https://crumb.example/api/consent",
  "policy": { "default": "opt-in", "regions": { "US-CA": "opt-out" }, "reaskAfterRejectDays": 182 },
  "categories": [{ "key": "analytics", "preselected": false }],
  "services": [{ "key": "ga4", "category": "analytics", "consentMode": ["analytics_storage"], "tcfVendor": null }],
  "locales": { "default": "de", "available": ["de", "en", "fr"], "base": "https://cdn.example/l/abc123.v42/" },
  "theme": { "layout": "box", "position": "bottom-right", "tokens": {}, "css": "" },
  "tcf": null
}
```

Texts are not inlined. Each locale is its own static file at `<locales.base><locale>.json` (`$defs/LocaleFile`), served with `Access-Control-Allow-Origin: *` and loaded with the banner UI only when there is no stored consent or a blocked iframe needs a placeholder. It holds the banner texts, a name and description per category, and name, vendor, description and privacy policy URL per service. The config keeps only what the loader needs to act: each service's category, hosts, cookie and storage names, Consent Mode signals and TCF vendor.

Every service lists the `hosts` its scripts and iframes come from, so the runtime can block tags injected after load without markup. `necessary` is always among the categories. `preselected` only has an effect in opt-out regions.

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

## Consent beacon

Sent with `navigator.sendBeacon` after each choice to the config's `endpoint`, as a JSON string, so the request is `text/plain` and needs no CORS preflight. No cookies, no auth. `choices` has one entry per non-necessary category. `region` is null without a region signal.

```json
{ "project": "abc123", "version": 42, "consentId": "<random v4 uuid>", "choices": { "analytics": true, "marketing": false }, "mode": "opt-in", "region": "AT", "gpc": false, "tcString": null }
```

The server records a beacon only for a published config version of the project, with choices for that version's categories, and answers `204`; the runtime ignores the answer. It adds the timestamp, the truncated IP and the browser family. The consent ID is generated in the browser and stored in the consent state, so a visitor can quote it in a data request.

## Consent records

Append-only rows: consent ID, project, config version, choices, mode, region, GPC flag, TC string when present, timestamp, IP truncated to /24 or /48, browser family. Retention defaults to 3 years after the record, set per team. Exports per client as CSV and PDF.
