# @crumb-consent/runtime

The banner runtime: a loader that runs on every page view of a client site, and a UI chunk it loads only when there is something to show. Vanilla TypeScript, no dependencies, MIT. Owned by the Runtime role; `src/contract.ts` is generated from [docs/contracts/schema.v1.json](../../docs/contracts/schema.v1.json) and `src/tcf/`, the TCF module, belongs to Compliance.

## Commands

Run from this directory after `bun install` here and in `../fixtures`. Chromium for Playwright 1.65.1 is needed once: `bunx playwright install chromium-headless-shell`.

| Command | Does |
| --- | --- |
| `bun run build` | Writes `dist/loader.js`, `dist/crumb-ui.<hash>.js`, `dist/crumb-tcf.<hash>.js`, `dist/crumb-cookies.<hash>.js`, `dist/tcf-stub.js` and `dist/manifest.json` |
| `bun run typecheck` | `tsc` over sources, scripts and tests |
| `bun run test` | Unit tests: modes and regions, the stored state, re-ask rules, TC strings against iabtcf-es |
| `bun run test:browser` | Chromium against the fixture sites: the fixture scans, modes and geo, GPC, beacons, the API, axe and keyboard walkthroughs, `__tcfapi` and the TCF layers, managed scripts, the cookie information |
| `bun run budget` | Sizes, request counts, CLS and the longest main-thread task. Fails on each target of decision 0015 it measures: loader under 4 KB gzipped, UI chunk and TCF module under 5 KB each, and in every measured first visit no task over 50 ms and CLS 0. The cookie information chunk is held to 5 KB too ([0020](../../docs/decisions/0020-managed-scripts-and-cookie-information.md)) |
| `bun run check` | All four above |
| `bun run screenshots` | Every layout in light and dark at 360 and 1280 px into `evidence/m03/`; `bun run screenshots --tcf` writes the TCF layers into `evidence/m07/`, `--presets` the three looks into `evidence/release/presets/`, `--embed` the cookie information in the three looks into `evidence/ux/embed/`, `--council` the settings layer's switches in the three looks, the settings button and the privacy policy page before and after a choice into `evidence/council/runtime/` |

## Publishing

The control plane publishes two kinds of file next to each other, for example in `public/crumb/` or an S3 prefix:

- `p_<project>.v<version>.js`: `self.crumbConfig=<config JSON>;` followed by `dist/loader.js`. On TCF projects `dist/tcf-stub.js` goes between the two. Cached forever.
- `crumb-ui.<hash>.js` from `dist/`, unchanged. The loader loads it from the directory its own script came from. Cached forever.
- `crumb-tcf.<hash>.js` from `dist/`, unchanged, loaded the same way on TCF projects only. Cached forever.
- `crumb-cookies.<hash>.js` from `dist/`, unchanged, loaded the same way on pages with a `data-crumb-cookies` element only. Cached forever.

`manifest.json` names them: `loader`, `ui`, `tcf`, `cookies` and `tcfStub`. Locale files at `<locales.base><locale>.json` and the region lookup must send `Access-Control-Allow-Origin: *`, since the runtime fetches them from the client site's origin.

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
window.crumb.onChange((state) => state); // the same, for callers without window events (the Tag Manager template)
```

The types are `CrumbApi` and `ConsentState` in `src/types.ts`.

## Behaviour

- Before a choice nothing non-necessary runs in opt-in. In opt-out, preselected categories run; a GPC signal there counts as Reject all: stored, sent as a beacon, no banner.
- Consent Mode v2 `default` is pushed to `dataLayer` before anything else, `update` after each change. A signal is granted when an allowed service lists it.
- Blocked: `<script type="text/plain" data-crumb="<service>">` and `<iframe data-crumb="<service>" data-src="...">`, plus scripts and iframes added later whose URL matches a service's `hosts`. Insertions through `appendChild`, `insertBefore`, `replaceChild`, `append`, `prepend`, `before`, `after`, `replaceWith` and `insertAdjacentElement` are checked before the browser fetches; a MutationObserver catches what the parser adds. Markup scripts run at DOMContentLoaded, in document order.
- Managed scripts (`scripts` in the config) are not in the page until their service is allowed. Then the loader adds each to `<head>` once, in config order, with `data-crumb` naming its service: when it starts for a returning visitor, after the Consent Mode update for a new choice. They count as scripts that ran, so revoking their service reloads the page.
- A blocked iframe shows a click-to-load placeholder in its own `srcdoc`, so the page layout does not move. A click loads that service's iframes for this page view, without storing a choice.
- The choice is stored in the cookie `crumb` and mirrored to localStorage: `<consentId>.<scopeVersion>.<version>.<unix seconds>.<accepted categories joined by +>`, one year, `SameSite=Lax`, `Secure` on https.
- With `cookieDomain` in the config ([0021](../../docs/decisions/0021-subdomain-consent.md)) the cookie is written with `Domain=<cookieDomain>`, so every subdomain reads the same choice, and the localStorage mirror is neither written nor read, since it belongs to one origin. Where the browser refuses that cookie, on a page outside the domain or for a public suffix, the page's host keeps a cookie of its own and the mirror, as without the field. Where a host's own `crumb` cookie sits beside the shared one, from before sharing was turned on or after it was turned off, the newest choice wins.
- While the settings layer is open, the first layer under it is hidden, so one layer shows at a time; closing the settings brings it back.
- With `theme.settingsButton` (`bottom-left` or `bottom-right`), a visitor who chose gets a 44 px button with a cookie icon in that corner, named "Change cookie choices" in the visitor's language, that opens the settings layer. It is drawn by the UI chunk in a root of its own, `[data-crumb-button]`, with the banner's tokens, so a project with the button loads the UI chunk and the locale file on every page view, both cached forever after the first. Pages with the cookie information do not show it.
- The banner asks again after a scope change, or after a reject (any category declined) once `reaskAfterRejectDays` have passed.
- Revoking a category deletes the first-party cookies and storage keys its services list and, if one of their scripts already ran, reloads the page.
- The beacon goes to `endpoint` with `navigator.sendBeacon` as a JSON string, so the request is `text/plain` and needs no CORS preflight.

## Cookie information

`<div data-crumb-cookies></div>` in a page, usually the privacy policy ([consent model](../../docs/contracts/consent-model.md#site-markup)):

- When the page has been parsed the loader looks for the element once. Only if it is there, it fetches the locale file and `crumb-cookies.<hash>.js`; every other page pays for one `querySelector`.
- On such a page the banner's first layer does not show, so it does not cover the declaration. The chunk asks instead, above the declaration: "You have not made a choice yet.", the banner text, then the first layer's choices in its order (Reject all, then Accept all or in opt-out Close, then Settings), the pair the same size. TCF projects keep the first layer, since the embed does not carry the TCF disclosure.
- The chunk renders into an open shadow root on the element: the ask or, once the visitor chose, the consent ID, the date of the choice and the allowed categories by name with a "Change cookie choices" button that calls `crumb.open()` (redrawn on `crumb:change`), then per category its name and description and per service its name, description, vendor and privacy policy link and a table of cookies and storage keys. Retention is formatted by `Intl.NumberFormat` in the page's locale: whole years as years, anything else as days.
- It uses the banner's tokens (`src/ui/tokens.css`, the project's light and dark colours, `buttons`) but not the project's custom CSS, which is written for the banner.
- The page's language decides the locale, as for the banner. A client-side route change that adds the element later is not noticed.

## TCF

On projects whose config has `tcf` ([consent model](../../docs/contracts/consent-model.md#tcf)):

- The stub answers `__tcfapi("ping")` with `cmpLoaded: false` before anything else runs, queues other calls, proxies `postMessage` calls from frames, and adds the hidden `__tcfapiLocator` frame.
- The loader loads `crumb-tcf.<hash>.js` at once. It answers `ping`, `addEventListener` and `removeEventListener`, and refuses other commands and version 1. Listeners added before the first TC string wait for it: `tcloaded` for a visitor who chose before, `cmpuishown` when the banner shows, `useractioncomplete` after each choice.
- The first layer adds the TCF notice: the number of vendors, the purposes, special purposes, features and special features by name, and a link to the vendor list. The settings layer adds consent and legitimate interest switches per purpose, special feature and vendor, with each vendor's declarations. The layers' buttons stay in view while the TCF text scrolls.
- The TC string is kept in localStorage under `crumb-tcf` and sent as the beacon's `tcString`. The encoder and decoder are in `src/tcf/tcstring.ts`; the unit tests check them against iabtcf-es 1.5.22 (a dev dependency, not shipped).
- The ad signals of Consent Mode stay denied in the loader and are granted by the TCF module from the TCF choices for Google.

## Theming

Tokens become custom properties on the banner root (`--crumb-background`, `--crumb-text`, `--crumb-primary`, `--crumb-secondary`, `--crumb-border`, `--crumb-font`, `--crumb-radius`, `--crumb-spacing`, `--crumb-shadow`). Without colour tokens the banner follows the visitor's colour scheme; a project that sets any colour gets exactly its palette, unless it also sets `dark` colours, which apply over the light ones in dark mode (a media query in the same first layer). Unset colours derive from background and text. `buttons: "outline"` puts `data-buttons="outline"` on the root; guard.css then draws both main buttons with the primary colour as label and border on the background, and click-to-load placeholders follow.

The banner renders in an open shadow root, so site CSS does not reach it and `theme.css` applies only inside it.

Custom CSS cannot change the tokens, nor the two first-layer buttons and their row, nor hide, fade, clip or scale the banner: `src/ui/guard.css` and the tokens sit in the shadow root's first, anonymous cascade layer, every declaration `!important`, which wins over any later CSS. The row stays above everything else in the banner. Custom CSS can still move or size the banner as a whole. Classes for custom CSS: `.layer` with `data-layout` and `data-position`, `.settings`, `.title`, `.text`, `.actions`, `.button` (Reject all, Accept all, Close; guarded), `.quiet` (Save choices), `.link` (Settings), `.close`, `.categories`, `.category`, `.services`, `[role=switch]`, `.reopen` (the settings button).

Switches are drawn as an outlined track with a small thumb when off and a filled track with a large thumb when on, so the states differ in shape as well as colour. The always-on Necessary switch is drawn on at full strength. The off track is `--crumb-track`, 70% text on the background, which keeps 3:1 against the background wherever the editor's 4.5:1 for body text holds (WCAG 1.4.11).
