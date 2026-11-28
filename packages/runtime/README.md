# @crumb-consent/runtime

The banner runtime: a loader that runs on every page view of a client site, and a UI chunk it loads only when there is something to show. Vanilla TypeScript, no dependencies, MIT. Owned by the Runtime role; `src/contract.ts` is generated from [docs/contracts/schema.v1.json](../../docs/contracts/schema.v1.json) and `src/tcf/` belongs to milestone 07.

## Commands

Run from this directory after `bun install` here and in `../fixtures`. Chromium for Playwright 1.65.1 is needed once: `bunx playwright install chromium-headless-shell`.

| Command | Does |
| --- | --- |
| `bun run build` | Writes `dist/loader.js`, `dist/crumb-ui.<hash>.js` and `dist/manifest.json` |
| `bun run typecheck` | `tsc` over sources, scripts and tests |
| `bun run test` | Unit tests: modes and regions, the stored state, re-ask rules |
| `bun run test:browser` | Chromium against the fixture sites: the fixture scans, modes and geo, GPC, beacons, the API, axe and keyboard walkthroughs |
| `bun run budget` | Sizes, request counts, CLS and the longest main-thread task. Fails only when the loader is over 6 KB gzipped |
| `bun run check` | All four above |
| `bun run screenshots` | Every layout in light and dark at 360 and 1280 px into `evidence/m03/` |

## Publishing

The control plane publishes two kinds of file next to each other, for example in `public/crumb/` or an S3 prefix:

- `p_<project>.v<version>.js`: `self.crumbConfig=<config JSON>;` followed by `dist/loader.js`. Cached forever.
- `crumb-ui.<hash>.js` from `dist/`, unchanged. The loader loads it from the directory its own script came from. Cached forever.

`manifest.json` names both. Locale files at `<locales.base><locale>.json` and the region lookup must send `Access-Control-Allow-Origin: *`, since the runtime fetches them from the client site's origin.

## Geo

The mode comes from the first region signal found:

1. `self.crumbRegion`, set before the loader runs. An edge function that reads the CDN's country header answers the pointer `p_<project>.js` with `self.crumbRegion="AT";` followed by the project file, instead of redirecting. US states are `US-<state>`, so `US-CA`. A site whose server knows the country can set it in an inline script before the crumb tag.
2. `GET <endpoint>/region`, answering `{"region": "AT"}` or `{"region": null}`. Called only for projects with region overrides and only when the banner must ask. Times out after 1.5 s.
3. No signal: opt-in.

## Public API

```ts
window.crumb.acceptAll();
window.crumb.rejectAll();
window.crumb.accept(["analytics"]); // exactly these categories, the rest rejected
window.crumb.open(); // the settings layer
window.crumb.state(); // { consentId, choices, mode, region, gpc }
addEventListener("crumb:change", (event) => event.detail); // the same state after every change
```

The types are `CrumbApi` and `ConsentState` in `src/types.ts`.

## Behaviour

- Before a choice nothing non-necessary runs in opt-in. In opt-out, preselected categories run; a GPC signal there counts as Reject all: stored, sent as a beacon, no banner.
- Consent Mode v2 `default` is pushed to `dataLayer` before anything else, `update` after each change. A signal is granted when an allowed service lists it.
- Blocked: `<script type="text/plain" data-crumb="<service>">` and `<iframe data-crumb="<service>" data-src="...">`, plus scripts and iframes added later whose URL matches a service's `hosts`. Insertions through `appendChild`, `insertBefore`, `replaceChild`, `append`, `prepend`, `before`, `after`, `replaceWith` and `insertAdjacentElement` are checked before the browser fetches; a MutationObserver catches what the parser adds. Markup scripts run at DOMContentLoaded, in document order.
- A blocked iframe shows a click-to-load placeholder in its own `srcdoc`, so the page layout does not move. A click loads that service's iframes for this page view, without storing a choice.
- The choice is stored in the cookie `crumb` and mirrored to localStorage: `<consentId>.<scopeVersion>.<version>.<unix seconds>.<accepted categories joined by +>`, one year, `SameSite=Lax`, `Secure` on https.
- The banner asks again after a scope change, or after a reject (any category declined) once `reaskAfterRejectDays` have passed.
- Revoking a category deletes the first-party cookies and storage keys its services list and, if one of their scripts already ran, reloads the page.
- The beacon goes to `endpoint` with `navigator.sendBeacon` as a JSON string, so the request is `text/plain` and needs no CORS preflight.

## Theming

Tokens become custom properties on the banner root (`--crumb-background`, `--crumb-text`, `--crumb-primary`, `--crumb-secondary`, `--crumb-border`, `--crumb-font`, `--crumb-radius`, `--crumb-spacing`, `--crumb-shadow`). Without colour tokens the banner follows the visitor's colour scheme; a project that sets any colour gets exactly its palette. Unset colours derive from background and text.

The banner renders in an open shadow root, so site CSS does not reach it and `theme.css` applies only inside it. Classes for custom CSS: `.layer` with `data-layout` and `data-position`, `.settings`, `.title`, `.text`, `.actions`, `.button` (Reject all, Accept all, Close), `.quiet` (Save choices), `.link` (Settings), `.close`, `.categories`, `.category`, `.services`, `[role=switch]`.
