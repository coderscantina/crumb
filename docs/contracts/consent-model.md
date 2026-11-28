# Consent model

Owns the consent semantics and the two wire formats the runtime depends on: the published config and the consent beacon. The control plane writes them, the runtime reads and sends them. Milestone 01 turns this into a JSON Schema and TypeScript types in `packages/runtime/src/contract.ts` and fixtures in `packages/fixtures/`. Where this page and the schema disagree after milestone 01, the schema wins and this page gets fixed.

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

1. A country the CDN injected into the config request (`CloudFront-Viewer-Country`, Bunny's or Cloudflare's header), passed to the runtime by the edge function or loader variant milestone 03 defines.
2. The lookup endpoint in the control plane, using DB-IP Lite. Only called when the project has region overrides.
3. No signal: `opt-in`.

## Asking again

The runtime asks again when:

- the stored state's config version has a different consent scope from the current config (the published config lists the scope version separately from the config version), or
- the visitor rejected and the policy's re-ask wait has passed. Default 6 months, set per project, so a change in law is a config change.

## Published config

One file per project and version, `p_<projectKey>.v<version>.js`, which is the runtime loader with this config inlined, plus a pointer `p_<projectKey>.js` with a short cache time that loads the current version. Shape (schema in milestone 01):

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

Texts are not inlined. Each locale is its own static file, loaded with the banner UI only when there is no stored consent.

## Consent beacon

Sent with `navigator.sendBeacon` after each choice. No cookies, no auth.

```json
{ "project": "abc123", "version": 42, "consentId": "<random v4 uuid>", "choices": { "analytics": true, "marketing": false }, "mode": "opt-in", "region": "AT", "gpc": false, "tcString": null }
```

The server adds the timestamp, the truncated IP and the browser family. The consent ID is generated in the browser and stored in the consent state, so a visitor can quote it in a data request.

## Consent records

Append-only rows: consent ID, project, config version, choices, mode, region, GPC flag, TC string when present, timestamp, IP truncated to /24 or /48, browser family. Retention defaults to 3 years after the record, set per team. Exports per client as CSV and PDF.
