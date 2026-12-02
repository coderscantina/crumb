# @crumb-consent/runtime

The banner runtime: a loader that runs on every page view of a client site, and a UI chunk it loads only when there is something to show. Vanilla TypeScript, no dependencies, MIT. Owned by the Runtime role; `src/contract.ts` is generated from [docs/contracts/schema.v1.json](../../docs/contracts/schema.v1.json) and `src/tcf/`, the TCF core and layers, belongs to Compliance.

## Commands

Run from this directory after `bun install` here and in `../fixtures`. Chromium for Playwright 1.65.1 is needed once: `bunx playwright install chromium-headless-shell`.

| Command | Does |
| --- | --- |
| `bun run build` | Writes `dist/loader.js`, `dist/crumb-ui.<hash>.js`, `dist/crumb-tcf.<hash>.js`, `dist/crumb-cookies.<hash>.js`, `dist/tcf-core.js` and `dist/manifest.json` |
| `bun run typecheck` | `tsc` over sources, scripts and tests |
| `bun run test` | Unit tests: modes and regions, the stored state, re-ask rules, TC strings and their publisher restrictions against iabtcf-es, Additional Consent strings against the examples of Google's specification |
| `bun run test:browser` | Chromium against the fixture sites: the fixture scans, the known limitation for tags without markup, modes and geo, GPC, beacons, the API, axe and keyboard walkthroughs, managed scripts, the cookie information, advanced Consent Mode, and for TCF `__tcfapi`, the strings of every choice and the layers, with one test per requirement of [docs/tcf.md](../../docs/tcf.md) and per check of IAB's controls catalogue (`test/browser/tcf.test.ts`, `tcf-layers.test.ts`) |
| `bun run budget` | Sizes, request counts, CLS and the longest main-thread task. Fails on each target of decisions 0015 and 0023 it measures: loader under 5 KB (5,120 B), UI chunk under 8 KB (8,192 B), TCF core under 4 KB (4,096 B), TCF layers under 6 KB (6,144 B), and in every measured first visit no task over 50 ms and CLS 0. The cookie information chunk is held to 5 KB too ([0020](../../docs/decisions/0020-managed-scripts-and-cookie-information.md)). The experiment code is held to 1 KB and the UET code to 512 B, proposed with them. On 2026-11-30: loader 3,856 B, UI chunk 4,890 B, TCF core 3,589 B, TCF layers 4,104 B, experiment code 708 B, UET code 261 B. On 2026-12-01, with the banner design of that day: UI chunk 5,359 B, TCF layers 4,085 B, cookie information 3,151 B. On 2026-12-02, with choices per service and the adversarial review fixes: loader 4,437 B, UI chunk 6,408 B |
| `bun run check` | All four above |
| `bun run screenshots` | Every layout in light and dark at 360 and 1280 px into `evidence/m03/`; `bun run screenshots --tcf` writes every TCF layer of the certification fixtures into `evidence/compliance/runtime/`, `--presets` the three looks into `evidence/release/presets/`, `--embed` the cookie information in the three looks into `evidence/ux/embed/`, `--council` the settings layer's switches in the three looks, the settings button and the privacy policy page before and after a choice into `evidence/council/runtime/` |

## Publishing

The control plane publishes two kinds of file next to each other, for example in `public/crumb/` or an S3 prefix:

- `p_<project>.v<version>.js`: `self.crumbConfig=<config JSON>;` followed by `dist/loader.js`. On TCF projects `dist/tcf-core.js`, the TCF core, goes between the two, and so does `dist/experiment.js` while a banner experiment runs, after the core; with UET services `dist/uet.js` follows the loader. Cached forever.
- `crumb-ui.<hash>.js` from `dist/`, unchanged. The loader loads it from the directory its own script came from. Cached forever.
- `crumb-tcf.<hash>.js` from `dist/`, unchanged: the TCF layers, loaded the same way on TCF projects only, with the first layer that shows. Cached forever.
- `crumb-cookies.<hash>.js` from `dist/`, unchanged, loaded the same way on pages with a `data-crumb-cookies` element only. Cached forever.

`manifest.json` names them: `loader`, `ui`, `tcf`, `cookies`, `tcfStub`, `experiment` and `uet`. The keys are the ones the publisher reads, so `tcfStub` names the file that goes into a TCF project's file before the loader, which since the split of [0023](../../docs/decisions/0023-tcf-certification-choices.md) is the whole TCF core, and `tcf` the TCF layers. Locale files at `<locales.base><locale>.json` and the region lookup must send `Access-Control-Allow-Origin: *`, since the runtime fetches them from the client site's origin.

## Geo

The mode comes from the first region signal found:

1. `self.crumbRegion`, set before the loader runs. An edge function that reads the CDN's country header answers the pointer `p_<project>.js` with `self.crumbRegion="AT";` followed by the project file, instead of redirecting. US states are `US-<state>`, so `US-CA`. A site whose server knows the country can set it in an inline script before the crumb tag.
2. `GET <endpoint>/region`, answering `{"region": "AT"}` or `{"region": null}`. Called only for projects with region overrides and only when the banner must ask. Times out after 1.5 s. Never called on a TCF project, which is opt-in in every region.
3. No signal: opt-in.

## Public API

```ts
window.crumb.acceptAll();
window.crumb.rejectAll();
window.crumb.accept(["analytics"]); // exactly these categories, the rest rejected
window.crumb.accept(["analytics"], ["youtube"]); // and this service on its own
window.crumb.open(); // the settings layer
window.crumb.state(); // { consentId, choices, services, mode, region, gpc, consentMode }
addEventListener("crumb:change", (event) => event.detail); // the same state after every change
window.crumb.onChange((state) => state); // the same, for callers without window events (the Tag Manager template)
```

The types are `CrumbApi` and `ConsentState` in `src/types.ts`.

On a TCF project `acceptAll()` and `accept()` grant nothing: they open the banner, the first layer while a choice is owed and the settings layer afterwards, because there only a click in the banner counts as consent ([TCF](#tcf)). `rejectAll()` works everywhere.

## Behaviour

- Before a choice nothing non-necessary runs in opt-in. In opt-out, preselected categories run; a GPC signal there counts as Reject all: stored, sent as a beacon, no banner. With the banner text `gpc` the UI chunk shows it once as a notice (`role="status"`, a close button, no focus taken).
- A returning visitor whose browser sends GPC and whose stored choice accepted something without GPC gets nothing granted until the mode is known, from `self.crumbRegion` or the region lookup, which is then also called for them. In an opt-out region the choice becomes Reject all, stored and sent as a beacon like a new GPC visitor's; otherwise it holds. A choice made with GPC on, such as one saved in the settings layer after the GPC reject, holds everywhere.
- Consent Mode v2 `default` is pushed to `dataLayer` before anything else, `update` after each change. A signal is granted when a service the visitor's categories allow lists it.
- With `consentMode: "advanced"` in the config, every service that lists a Consent Mode signal runs from the start of the page view, whatever its category, with its signals denied until the category is accepted, and the default is followed by `gtag("set", "ads_data_redaction", true)`. Revoking such a service's category deletes its cookies but does not reload the page, since the tag goes on with its signals denied. crumb never sets `url_passthrough`.
- Choices per service ([0028](../../docs/decisions/0028-choices-per-service.md)): the settings layer has a switch per service, the category's switch is `indeterminate` while only some are on. Without TCF only. `state().services` says per service whether it may run; `state().choices` is true for a category only when all of it may.
- `data-crumb-quiet` on any element of the page keeps the first layer closed there; blocking does not change. The loader looks for it, and for `data-crumb-cookies`, when the page is parsed, after a choice, and after DOM changes, at most once per animation frame.
- CSP: the loader takes the nonce of its own tag (`document.currentScript`) and puts it on its chunks, managed scripts and styles. A blocked script keeps the `nonce` in its own markup.
- Blocked: `<script type="text/plain" data-crumb="<service>">` and `<iframe data-crumb="<service>" data-src="...">`. A script or iframe in the page's HTML must use this markup to be blocked reliably. Markup scripts run at DOMContentLoaded, in document order. An allowed iframe gets its `src` in a timer task: in Chromium, a `src` set from the observer's microtask on a frame the parser just added sends no request.
- A `data-crumb` key the config doesn't list logs `crumb: no service "<key>"` once. The element then belongs to the service whose `hosts` match its address, and waits for that service's consent. Without a match it stays blocked, and an iframe's placeholder has no buttons. A match with a necessary service doesn't count: someone marked the element to be blocked.
- Matching a URL against the services' `hosts` is a safety net for tags without markup ([what it misses](#what-host-matching-misses)). Only an element that already has its `src` when it is inserted through `appendChild`, `insertBefore`, `replaceChild`, `append`, `prepend`, `before`, `after`, `replaceWith` or `insertAdjacentElement` is checked before the browser fetches. A MutationObserver sees every other insertion after the fact.
- Managed scripts (`scripts` in the config) are not in the page until their service is allowed. Then the loader adds each to `<head>` once, in config order, with `data-crumb` naming its service: when it starts for a returning visitor, after the Consent Mode update for a new choice. They count as scripts that ran, so revoking their service reloads the page.
- A blocked iframe shows a click-to-load placeholder in its own `srcdoc`, so the page layout does not move. It names the service with its initial on a tile as its mark, says in one sentence what loading does, and offers two buttons at the bottom, so a thumbnail could fill the space above. `placeholderLoad` loads that service's iframes for this page view, without storing a choice. `placeholderAllow` ("Always allow YouTube") accepts that service on top of the visitor's current choice, exactly as saving its switch on in the settings layer does: the cookie, the beacon and the Consent Mode update. The rest of its category stays as it was. TCF projects leave it out, since there only a click in a TCF layer may change the TC string, and so does a locale file without the text.
- The choice is stored in the cookie `crumb` and mirrored to localStorage: `<consentId>.<scopeVersion>.<version>.<unix seconds>.<accepted joined by +>.<project key>.<1 when the browser sent GPC, else 0>`, where accepted are category keys and `@<service key>` for services accepted on their own, for `policy.reaskAfterAcceptDays` days (365 when absent), `SameSite=Lax`, `Secure` on https. A value with another project key is no choice for this project, since scope versions count one project's publishes: two projects on one origin or under one `cookieDomain`, or a project that replaced another on a site, ask again. So does a value written before the project key was stored, since nothing tells whose it was.
- Another open tab of the site takes over a new choice: on the `storage` event when the localStorage mirror changes, and when it gets the focus back, for a tab of another subdomain under `cookieDomain`. It applies it as its own (a revoke deletes cookies, stops iframes, or reloads where a script already ran); a TCF project reloads.
- A test environment's config carries `state`, `crumb-<project key>` ([0026](../../docs/decisions/0026-environments.md)), and the cookie and its mirror take that name instead of `crumb`, and on TCF projects the strings `<state>-tcf` instead of `crumb-tcf`. Its choice and production's never meet, also where production shares its cookie across subdomains with `cookieDomain`.
- With `cookieDomain` in the config ([0021](../../docs/decisions/0021-subdomain-consent.md)) the cookie is written with `Domain=<cookieDomain>`, so every subdomain reads the same choice, and the localStorage mirror is neither written nor read, since it belongs to one origin. Where the browser refuses that cookie, on a page outside the domain or for a public suffix, the page's host keeps a cookie of its own and the mirror, as without the field. Where a host's own `crumb` cookie sits beside the shared one, from before sharing was turned on or after it was turned off, the newest choice wins.
- While the settings layer is open, the first layer under it is hidden, so one layer shows at a time; closing the settings brings it back.
- With `theme.settingsButton` (`bottom-left` or `bottom-right`), a visitor who chose gets a 44 px button with a cookie icon in that corner, named "Change cookie choices" in the visitor's language, that opens the settings layer. It is drawn by the UI chunk in a root of its own, `[data-crumb-button]`, with the banner's tokens, so a project with the button loads the UI chunk and the locale file on every page view, both cached forever after the first. Pages with the cookie information do not show it.
- The banner asks again after a scope change, after a reject (any category declined) once `reaskAfterRejectDays` have passed, and after a choice that accepted every category once `reaskAfterAcceptDays` have passed, 365 when absent.
- Revoking a category deletes the first-party cookies and storage keys its services list and, if one of their scripts already ran and may no longer run, reloads the page. A loaded iframe of such a service is replaced by a blocked copy with its placeholder, since removing `src` leaves the frame's page running.
- The beacon goes to `endpoint` with `fetch` and `keepalive` as a JSON string, so the request is `text/plain`, needs no CORS preflight and finishes after the page goes away. Without a 2xx answer it is sent again after 2 and 4 seconds, in this page view only and only while it is still the visitor's choice, since a late repeat would look like the newest one; nothing is kept for later page views. A beacon still not recorded after that logs `crumb: choice not recorded` to the console. The endpoint answers a repeat of the visitor's latest recorded beacon with 204 without storing it again.
- Banner experiments: with `experiment` in the config the project file runs `dist/experiment.js` (`src/experiment.ts`) before the loader. For a visitor without a stored choice it creates the consent ID (stored only with the choice), and FNV-1a over the experiment id and the consent ID picks variant a or b by `split` (`src/variant.ts`). Variant b replaces the theme with `experiment.theme` and points `locales.base` at `b/`, so it loads `<locales.base>b/<locale>.json`. A stored choice older than `experiment.since` keeps the main banner. The first choice of a visitor who had none sends `variant` in the beacon, except the GPC reject in an opt-out region. The loader reads the ID and the variant from `__crumbExperiment`.
- Microsoft UET Consent Mode: with `uet` in the config the project file runs `dist/uet.js` (`src/uet.ts`) after the loader. It pushes `window.uetq.push("consent", "default", {ad_storage: "denied"})`, then `update` with `granted` while the visitor's categories allow one of the listed services: right away for a stored choice that does, and after every change.

## What host matching misses

Measured on 2026-11-30 with the loader first in `<head>` and a tag whose host belongs to a service that was not allowed: Playwright 1.65.1 with Chromium 159, both the full browser and the headless shell, and for the first two rows also an older WebKit build (webkit-2370).

| Tag without markup | What still happens |
| --- | --- |
| `<script src>` in the HTML | The browser requests it on every load, in Chromium and WebKit, because its preload scanner fetches the script while the loader above it still loads. It does not run |
| `<iframe src>` in the HTML | It does not load, but the request can reach its host: on every load measured in full Chromium (30 of 30), in the headless shell on 3 of 30 first loads and 29 of 30 reloads, and on none of 20 in WebKit. Chromium starts the navigation as the parser inserts the frame, and removing `src` cancels it too late |
| An iframe added through `innerHTML`, or given its `src` right after insertion, in the same task | In full Chromium the request reaches the host (20 of 20), and the frame does not load. The headless shell sent none |
| A script given its `src` after it was inserted | Not blocked: it loads and runs |
| An iframe given its `src` in a later task than its insertion | Not blocked: it loads. The observer watches new elements, not attributes |

The first two rows are a known limitation, pinned in `test/browser/blocking.test.ts`. A site avoids all five with the markup above or a managed script.

## Cookie information

`<div data-crumb-cookies></div>` in a page, usually the privacy policy ([consent model](../../docs/contracts/consent-model.md#site-markup)):

- The loader looks for the element when the page has been parsed and after DOM changes. Only once it is there, it fetches the locale file and `crumb-cookies.<hash>.js`; every other page pays for a `querySelector` per animation frame in which its DOM changed.
- On such a page the banner's first layer does not show, so it does not cover the declaration. The chunk asks instead, above the declaration: "You have not made a choice yet.", the banner text, then the first layer's choices (Reject all, then Accept all or in opt-out Close, then the `settings` text, "Choose what to allow"), the pair the same size. TCF projects keep the first layer, since the embed does not carry the TCF disclosure.
- The chunk renders into an open shadow root on the element: the ask or, once the visitor chose, the consent ID, the date of the choice and the allowed categories by name, a partly allowed one with its services ("Analytics (Google Analytics 4)"), with a "Change cookie choices" button that calls `crumb.open()` (redrawn on `crumb:change`), then per category its name and description, under the necessary category crumb's own storage (the cookie `crumb`, or the config's `state`, for as long as a choice is kept, its localStorage mirror unless consent is shared, and on TCF projects `crumb-tcf` (`<state>-tcf` on a test environment), a cookie when shared and localStorage otherwise), and per service its name, description, vendor and privacy policy link and a table of cookies and storage keys. Retention is formatted by `Intl.NumberFormat` in the page's locale: whole years as years, anything else as days.
- It uses the banner's tokens (`src/ui/tokens.css`, the project's light and dark colours, `buttons`) but not the project's custom CSS, which is written for the banner.
- The page's language decides the locale, as for the banner. An element a client-side route adds later is filled too, each one once.

## TCF

On projects whose config has `tcf` ([consent model](../../docs/contracts/consent-model.md#tcf)). [docs/tcf.md](../../docs/tcf.md#certification-readiness) traces every requirement of IAB's CMP validation and Google's CMP certification to the code and the test here.

Two parts ([0023](../../docs/decisions/0023-tcf-certification-choices.md)):

- The core, `src/tcf/index.ts`, is in the project file, between the config and the loader, so it costs TCF page views no request and `__tcfapi` is the CMP API itself before any tag runs: `ping` answers `cmpLoaded: true` from the first call, with no stub to wait behind. It answers `ping`, `addEventListener`, `removeEventListener` and the deprecated `getTCData`, refuses other commands and version 1, proxies `postMessage` calls from frames, adds the hidden `__tcfapiLocator` frame, and answers the calls IAB's stub queued where a site carries it above the crumb tag.
- The layers, `src/tcf/ui.ts` and `tcf.css`, are `crumb-tcf.<hash>.js`. The loader fetches it beside the UI chunk when the first layer or the settings layer shows, and for nothing else: a returning visitor never loads it unless they open the settings.

Signals:

- No consent signal exists without a click in a TCF layer that is on screen: Accept all there, or the settings layer's switches. The crumb API cannot grant on a TCF project, the opt-out mode never applies there, and no region is looked up. `rejectAll()` withholds every consent and objects to every legitimate interest.
- A stored TC string counts only if this CMP ID wrote it under the config's policy version, for vendors the config still has, within `reaskAfterAcceptDays` (at most 396 days, the TCF's 13 months). Without one the banner asks again, whatever the `crumb` cookie says: the categories stored with a lost string do not run anything.
- `addEventListener` calls back in the registration tick with the listener's ID. For a visitor who chose before the status is `tcloaded` with their string. For anyone else it is `cmpuishown` with an empty `tcString` and no signals, built from the config, until the first layer is on screen; then it is called again with a TC string that establishes the legitimate interests the layer discloses and no consent. Showing the banner stores nothing. `useractioncomplete` follows each choice. A layer the visitor opens and closes without a choice announces `cmpuishown` and then the standing status again, and `ping`'s `displayStatus` follows the layers.
- Publisher restrictions: for each purpose in `tcf.requireConsentPurposes` the TC string carries a restriction of type 1 with the vendors that declare the purpose flexible, `TCData.publisher.restrictions` reports them, and the layers show those vendors under consent for that purpose. Google's ad signals need consent for a purpose restricted for Google.
- Additional Consent: with `tcf.atps` the core writes Google's AC string (`src/tcf/ac.ts`) beside every TC string, `TCData.addtlConsent` carries it and the beacon sends it as `acString`.
- The strings are kept in localStorage under `crumb-tcf` (`<state>-tcf` on a test environment), as `<TC string>` or `<TC string>~<AC string>`. With `cookieDomain` they are in a cookie `crumb-tcf` for that domain instead, for as long as the choice, so every subdomain reads and changes the same ones; where the browser refuses that cookie, localStorage is used. An AC string with hundreds of providers can pass a cookie's 4,096 bytes, and then the visitor is asked on every page: shared consent suits short provider lists.
- A service with `load: "tcf"` runs after any choice, reject included, and reads its signals from `__tcfapi`, so Google can serve limited ads. Its ad signals in Consent Mode follow the TCF choices alone.
- The ad signals of Consent Mode stay denied in the loader. The core grants each from Google's mapping, with consent for Google (vendor 755), at the start of a returning visitor's page view and after each choice.

Layers and theme:

- The layout is always modal, and the settings button always shows after a choice, in the theme's corner or bottom left when the theme names none (TCF Policy, Appendix B C(a) and C(f)). The core sets both on the config before the banner reads it. The button needs the UI chunk and the locale file on every page view of a returning visitor, both from the browser's cache; a TCF locale file carries the vendors' declarations, so it is the larger of the two.
- The first layer puts the TCF notice in place of the banner text, which follows the TCF lines. It adds: the notice with the number of vendors (with `cookieDomain`, the label `groupIntro`, whose scope sentence names the group of sites instead of this website only, followed by the link to the page about the group; without that label, `intro` and the group-scope notice), the purposes, special purposes, features and special features by name, the Google sentence with its link when vendor 755 is selected, the number of ad tech providers, how to open the settings again, and, in one row under the notice, links to the vendor list, the legitimate interest controls and the ad tech providers. Purposes and features are listed one per line.
- The settings layer adds: the special purposes notice, each purpose with IAB's text and illustrations, how many vendors ask for consent and how many rely on legitimate interest (each opening their names) and its switches, special features with switches, special purposes, features (under IAB's standard text for them, `tcf.standardTexts.features`) and data categories without, a search that filters the vendors by name (label `vendorSearch`; hidden rows keep their switches), each vendor with its declarations, retention, cookie lifetime and whether it is renewed, links to its privacy policy, legitimate interest claim and storage disclosure, and its switches, then Google's ad tech providers in a section of their own, and how long crumb stores the choices.
- A label the locale file lacks leaves its line out; the runtime has no fallback texts.
- `tcf.css` goes into a cascade layer before the banner's own first layer, every declaration `!important`, and resets every element of a TCF section with `all`. Custom CSS can therefore not hide, shrink, move, cover or recolour a TCF disclosure or switch; it still styles the rest of the banner.
- The two main choices of both layers need a contrast of 5:1 (Appendix B C(g)). Where the theme's pair has less, the layers draw them in black and white, whichever stands out from the banner's background.
- The encoder and decoder are in `src/tcf/tcstring.ts`; the unit tests check them against iabtcf-es 1.5.22 (a dev dependency, not shipped).

## Theming

Tokens become custom properties on the banner root (`--crumb-background`, `--crumb-text`, `--crumb-primary`, `--crumb-secondary`, `--crumb-border`, `--crumb-font`, `--crumb-radius`, `--crumb-spacing`, `--crumb-shadow`). Without colour tokens the banner follows the visitor's colour scheme; a project that sets any colour gets exactly its palette, unless it also sets `dark` colours, which apply over the light ones in dark mode (a media query in the same first layer). Unset colours derive from background and text. `buttons: "outline"` puts `data-buttons="outline"` on the root; guard.css then draws both main buttons with the primary colour as label and border on the background, and click-to-load placeholders follow.

The banner renders in an open shadow root, so site CSS does not reach it and `theme.css` applies only inside it.

Custom CSS cannot change the tokens, nor the two first-layer buttons and their row, nor hide, fade, clip or scale the banner: `src/ui/guard.css` and the tokens sit in the shadow root's first, anonymous cascade layer, every declaration `!important`, which wins over any later CSS. The row stays above everything else in the banner. Custom CSS can still move or size the banner as a whole. On TCF projects it cannot reach the TCF content either ([TCF](#tcf)). Classes for custom CSS: `.layer` with `data-layout` and `data-position`, `.settings`, `.title`, `.text`, `.actions`, `.button` (Reject all, Accept all, Close; guarded), `.quiet` (Save choices), `.choose` (the third choice), `.close`, `.categories`, `.category`, `.always` (Necessary's "Always on"), `.services`, `[role=switch]`, `.reopen` (the settings button).

The first layer's third choice, the `settings` text ("Choose what to allow"), is a full-width row with a chevron between the text and the Reject all and Accept all pair, with a hairline above and below, so it does not read as a third button beside them; the settings layer it opens takes the same text as its title. Hairlines are 10% text on the background, body text 66%, with `text-wrap: pretty`; the title is 16 px and the body 14 px. The layer's corners are `--crumb-radius` × 7/3 (14 px with the default 6 px), and buttons, rows and the opened services inside take `--crumb-radius` itself, so a project's radius scales them together.

Both dialogs scroll their content above the choices, which stay in view as the footer. Switches are round, drawn as an outlined track with a small hollow thumb when off and a filled track with a large thumb when on, so the states differ in shape as well as colour. Necessary has no switch: it says "Always on" (`alwaysOn`) in words. A category with services lists them as one row, "2 services · Name, Name" (`serviceCount` in the locale's plural form) with a chevron, and an opened service sits on a 4% tint. The off track is `--crumb-track`, 70% text on the background, which keeps 3:1 against the background wherever the editor's 4.5:1 for body text holds (WCAG 1.4.11). In forced colours the switches keep that drawing in system colours: CanvasText for the off track, Highlight for the on track.
