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
- **Consent scope**: the set of categories and services a visitor was asked about. A publish that adds a service, adds a category, or moves a service to another category changes the scope. So does moving a service to `load: "tcf"`, which runs it after a reject too, and adding TCF vendors or ad tech providers or changing the TCF policy version or the publisher restrictions. Moving a service back to category gating runs it less, so it does not change the scope, also when the operator suspends TCF on a project with such a service. A text or theme change does not, and neither does `consentMode` or a re-ask wait. The person who publishes can also ask every visitor again by hand, with a reason ([0028](../decisions/0028-choices-per-service.md)); the scope version rises and the scope stays.
- **Consent state**: what the visitor chose, stored by the runtime in a first-party cookie `crumb` (and mirrored to localStorage) after the choice, with the project key, so another project on the same origin or cookie domain never reads it as its own. A test environment stores it under its own name, see [test environments](#test-environments).

## Choices per service

A visitor can accept single services of a category ([0028](../decisions/0028-choices-per-service.md)). A category's choice is true only when all of it was accepted. Services accepted on their own are kept beside it: in the consent state as `@<service key>` entries in the accepted list (`functional+@youtube`), in the beacon as `services`. A service is allowed when its category or its own entry is. Accepting every service of a category one by one is accepting the category, and its services are not listed. TCF projects have no switch per service.

## Modes

| Mode | Before choice | Banner | GPC |
| --- | --- | --- | --- |
| `opt-in` | Only `necessary` runs | Accept all, reject all and settings on the first layer, equal weight | Ignored, nothing runs anyway |
| `opt-out` | Categories the policy preselects run | Notice with settings and reject | A GPC signal rejects all non-necessary categories, and a notice says so once (banner text `gpc`; no text, no notice) |

`notice-only` is out of scope. A region without an override uses the default mode. When the runtime has no region signal, it uses `opt-in`.

## Regions and geo

Region keys are ISO 3166-1 alpha-2 country codes plus groups `EEA`, `UK`, `CH` and `US-<state>`. Geo comes from, in this order:

1. A country the CDN injected into the config request (`CloudFront-Viewer-Country`, Bunny's or Cloudflare's header). An edge function answers the pointer `p_<projectKey>.js` with `self.crumbRegion="<region>";` followed by the project file, instead of redirecting; US states as `US-<state>`. The runtime reads `self.crumbRegion` when it starts, so a site whose server knows the country can also set it in an inline script before the crumb tag.
2. The lookup endpoint in the control plane, using DB-IP Lite: `GET <endpoint>/region`, answering `{"region": "<region>"}` or `{"region": null}` with `Access-Control-Allow-Origin: *`. A US address the database names no state for answers `US`. Only called when the project has region overrides and the banner must ask; the runtime waits 1.5 s at most.
3. No signal: `opt-in`.

A region's mode is its own override, then its country's, then its group's (`EEA`, `UK` for `GB`), then the default.

## Asking again

The runtime asks again when:

- the stored state's config version has a different scope version from the current config (the published config lists the scope version separately from the config version), or
- the visitor rejected and the policy's re-ask wait has passed. Default 6 months, set per project, so a change in law is a config change, or
- the visitor accepted every category and `policy.reaskAfterAcceptDays` have passed since the choice: 183 to 396 days (6 to 13 months), 365 when absent ([0023](../decisions/0023-tcf-certification-choices.md)). The 396 days are also the TCF cap: the TCF spec asks CMPs to remind visitors of their choices at least every 13 months. Added in schema 1 as an optional field. The runtime (W1) implements it; the project editor (W5) sets it and the control plane (W2) publishes it.

A choice that declined any category counts as a reject, every other choice as an accept, so every stored choice has exactly one wait.

## Published config

One file per project and version, `p_<projectKey>.v<version>.js`, which is the runtime loader with this config inlined (and the TCF core, the experiment code or the UET code where the config needs them), plus a pointer `p_<projectKey>.js` with a short cache time that loads the current version. An abridged example; `$defs/Config` has every field:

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

`theme.tokens` overrides the default look; every token is optional. `buttons` draws Reject all and Accept all `filled` in the primary colour (the default) or as an `outline` in it on the background, always both alike. `dark` holds colours for visitors in dark mode, applied over the light ones and the dark defaults. Without `dark`, a project that sets any colour gets exactly that palette in light and dark mode; with it, the banner follows the visitor's scheme. Both fields were added in schema 1 as optional fields, so the major stays 1. The theme editor's presets are token values and set every token but `spacing`: Ink sets nothing, Outline `{"buttons": "outline"}`, Accent `{"primary": "#0f6b5c", "dark": {"primary": "#63c7b2"}}`; Editorial, Cloud, Plum, Forest, Harbor, Clay, Midnight, Terminal and High contrast set a fixed palette with their own font, radius and shadow (`resources/js/components/projects/ThemeEditor.vue`).

`theme.settingsButton` puts a small button that reopens the settings layer on every page once the visitor chose, except on pages with the [cookie information](#site-markup). `bottom-left` and `bottom-right` float near that corner; `edge-left` and `edge-right` sit flush against that edge of the window like a tab, with only the outer corners rounded. `theme.settingsButtonMargin` is `[side, bottom]` in px (0 to 600; the admin allows 200 from the side), which an edge button reads only for the bottom. Without margins both are three quarters of the `spacing` token, 12 px by default. `theme.settingsButtonIcon` is `crumb` (the crumb mark, the default) or `cookie`. The admin publishes `cookie` on a TCF project unless the project picked the crumb mark. These fields are optional in schema 1, and the edge values came later in schema 1, so an older config renders as it did; without `settingsButton` there is no button. A site without the button links to the settings itself ([site markup](#site-markup)). The admin stores `link` in the project's theme for that choice and publishes nothing for it.

`theme.languageSwitcher: true` puts a globe beside the title of the first and the settings layer when `locales.available` holds more than one language. It opens the system's list of the languages, each in its own name (`Intl.DisplayNames`); picking one fetches `<locales.base><locale>.json` and draws the open layers again in it, for this page view only: nothing stores the pick, and the beacon carries no language. `banner.language` names it for assistive technology. Both added in schema 1 as optional fields; without the flag there is no switcher. A banner experiment's variant b keeps the main banner's switcher.

`theme.serviceSwitches: false` leaves visitors the choice by category only ([0028](../decisions/0028-choices-per-service.md)): the settings layer lists each category's services without a switch, and a click-to-load placeholder offers "Load content" without "Always allow". A service a visitor allowed on its own before stays allowed: its category's switch stands in the middle, and saving without touching that switch keeps it. `crumb.accept(categories, services)` still takes services, for a site's own buttons. Added in schema 1 as an optional field; without it visitors choose per service. TCF projects have no choices per service either way. A banner experiment's variant b follows the main banner.

### Shared consent

`cookieDomain` names the registrable domain whose subdomains share one consent ([0021](../decisions/0021-subdomain-consent.md)), for example `example.com` for `www.`, `shop.` and `blog.example.com`. The runtime writes its `crumb` cookie with `Domain=<cookieDomain>` and does not use its localStorage mirror, which belongs to one origin. Where a browser refuses that cookie, on a page outside that domain or for a public suffix, it keeps a cookie for the page's host, as without the field. The control plane only publishes a domain every project domain is under. Added in schema 1 as an optional field; without it consent belongs to each host.

On a TCF project `cookieDomain` makes the TC string group-specific ([0023](../decisions/0023-tcf-certification-choices.md)): the runtime (W1) keeps it in a cookie with `Domain=<cookieDomain>` instead of localStorage, so no subdomain holds an older TCF choice than the shared cookie, and every subdomain can open the settings and change the choice for the whole group. The first layer shows the TCF label `groupIntro` in place of `intro`: the same text with a scope sentence that names `cookieDomain` and its subdomains instead of this website only, followed by a link to the locale file's `links.group`, a page about the group of sites (TCF Policy Appendix B, C(b)(VII) and D(c)(II)). The legitimate interest controls show `groupScope` (with `{domain}` replaced by `cookieDomain`) with the same link. A locale file without `groupIntro` gets `intro` and `groupScope` on the first layer. There is no separate flag: `tcf` and `cookieDomain` together are the group scope. The control plane publishes `cookieDomain` on TCF projects and requires `links.group` there.

Every service lists the `hosts` its scripts and iframes come from, so the runtime can match tags added without markup, as a [safety net](#site-markup). `necessary` is always among the categories. `preselected` only has an effect in opt-out regions.

### Test environments

A test environment ([0026](../decisions/0026-environments.md)) publishes `state`, `crumb-<project key>`, and no `cookieDomain`. The runtime reads and writes its cookie and localStorage mirror under `state` instead of `crumb`, so a choice on the test environment's host never changes production's, and production's choice never answers the test environment, also where production shares its cookie across subdomains. The TC and AC strings take the name `<state>-tcf` instead of `crumb-tcf`, so a test environment on production's origin keeps its own. Added in schema 1 as an optional field; without it the name is `crumb`.

### Load modes

`load` on a service says when it runs. `category`, the default when absent, runs it once its category is accepted. `tcf` runs it after any choice, accept or reject, and leaves the rest to TCF: the vendor reads its signals from `__tcfapi`, so Google can serve limited ads after a reject ([0023](../decisions/0023-tcf-certification-choices.md), which reverses this part of the 0007 amendment for services that opt in). Before a choice a `tcf` service does not run. The schema allows `tcf` only on a service with a `tcfVendor` in a config with `tcf`. Its category still groups it in the banner and the cookie information; its TCF signals, not the category, decide what it does. Moving a service to `tcf` asks visitors again, moving it back does not ([terms](#terms)). Added in schema 1 as an optional field. The runtime (W1) implements it, the catalogue and Google tag templates (W6) set it for ad tags, the editor (W5) offers it.

### Consent Mode

`consentMode` is `basic` (the default when absent) or `advanced` ([0023](../decisions/0023-tcf-certification-choices.md)). Basic is how every service runs: not before it is allowed. Advanced changes what a service's `consentMode` signals mean: every service that lists any signal runs from the start of the page view, whatever its category and `load`, with the signals denied until the service is allowed, so Google tags send cookieless pings before a choice and after a reject. With advanced the runtime pushes `ads_data_redaction: true` with the Consent Mode default; there is no field for it. `url_passthrough` is not part of the contract. Off by default; added in schema 1 as an optional field. The runtime (W1) implements it, the project editor (W5) offers it with the plain explanation 0023 asks for, the control plane (W2) refuses it while a service that is not a Google tag lists Consent Mode signals. A Google tag is a service added from a catalogue entry marked `google: true` (`resources/catalog/services.json`: Google Analytics 4, Google Ads, Google Tag Manager, AdSense and Ad Manager); Google's other services, such as YouTube or Maps, are not.

### Microsoft UET

`uet` lists the keys of the services that run Microsoft UET: one with a `bat.bing.com` host, one added from the catalogue's `microsoft-ads` entry, or the service of a `microsoft-ads` managed script. The control plane (W2) sets it from those; a project without such a service has no `uet`. With it the project file carries the UET code after the loader, which pushes `window.uetq.push('consent', 'default', {ad_storage: 'denied'})` before any UET tag reads its queue, then `update` with `ad_storage` `granted` while the visitor's categories allow one of the listed services and `denied` otherwise: right away when a stored choice grants it, and after every change. UET reads no other signal. It is the same rule Google Consent Mode follows, kept apart because UET services list no Google signals. The `microsoft-ads` script template pushes no consent of its own. Added in schema 1 as an optional field; without it a project file has no UET code. It does not change the consent scope.

### Banner experiments

`experiment` is present while the project runs a banner experiment ([0024](../decisions/0024-banner-experiments.md), `$defs/Experiment`):

```json
"experiment": { "id": "01jdx7q3m4n5p6r7s8t9v0w1x2", "since": 43, "split": 30, "theme": { "layout": "bar", "position": "bottom", "tokens": {}, "css": "", "settingsButton": "bottom-left" } }
```

`id` is the experiment's ULID, `split` the percent of visitors on variant b (10 to 90), `since` the first config version that ran it, and `theme` variant b's theme with the main banner's custom CSS and settings button. Variant b's texts are full locale files at `<locales.base>b/<locale>.json`. With it the project file carries the experiment code between the config and the loader (after the TCF core on TCF projects). It gives a visitor without a stored choice their consent ID before the banner shows, stored only with the choice, and picks the variant from FNV-1a over the experiment id and the consent ID: no cookie, storage or request of its own. Variant b replaces `theme` and points `locales.base` at its files before the loader reads the config. A visitor whose stored choice is older than `since` keeps the main banner. Added in schema 1 as an optional field; without it a project file has no experiment code. Starting, stopping or changing an experiment never changes the consent scope.

### Managed scripts

`scripts` lists the tags crumb hosts for the project (`$defs/ManagedScript`), so a site needs nothing but the crumb snippet:

```json
"scripts": [
  { "service": "ga4", "src": "https://www.googletagmanager.com/gtag/js?id=G-XXXX" },
  { "service": "ga4", "inline": "window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','G-XXXX');" }
]
```

Each entry is one script element with either `src` or `inline`, plus optional `attributes` a vendor's script reads from its own element (`id`, `crossorigin`, `data-*`). `service` names a service of the config. The runtime adds an entry to `<head>` once that service is allowed and never before: for a returning visitor when the loader starts, otherwise right after the choice, in config order and after the Consent Mode update. Before that the tag is not in the page in any form. Revoking the service reloads the page, as for any script that ran.

The control plane renders the entries from script templates (`resources/catalog/scripts`, [managed scripts](../managed-scripts.md)) and the project's parameters, which it checks against each template's pattern. `scripts` was added in schema 1 as an optional field, so the major stays 1; a config without it injects nothing. A managed script does not change the consent scope by itself. Adding its service does.

### Cookie information labels

`banner` in a locale file also carries the labels of the cookie information ([site markup](#site-markup)): `cookieName`, `cookieType`, `cookieRetention`, `cookieSession`, `cookiePersistent`, `cookieProvider`, `consentId`, `consentDate`, `consentNone`, `consentAllowed` (the categories the current choice allows) `consentChange` (the button that opens the settings layer, also the name of the settings button), and `cookieChoices` and `cookieChoicesDescription` (the heading and text of crumb's own cookies, listed first under the necessary category). They were added in schema 1 as optional fields. The runtime falls back to English where a locale file lacks one.

## Site markup

How a site marks what crumb controls. The runtime owns the behaviour, this page owns the attributes.

```html
<!-- first in <head>, synchronous, so it runs before any tag it controls -->
<script src="https://cdn.example/p_abc123.js"></script>

<!-- a script that waits for consent to the service ga4 -->
<script type="text/plain" data-crumb="ga4" src="https://www.googletagmanager.com/gtag/js?id=G-XXXX"></script>

<!-- an iframe that waits for consent, with a click-to-load placeholder meanwhile -->
<iframe data-crumb="youtube" data-src="https://www.youtube.com/embed/xyz" style="width:100%;aspect-ratio:16/9;border:0"></iframe>

<!-- in the privacy policy: the project's cookie information -->
<div data-crumb-cookies></div>

<!-- a page the banner should not open on by itself, for example the imprint -->
<body data-crumb-quiet>

<!-- anywhere, for example in the footer: a link that opens the settings layer -->
<a href="#" onclick="crumb.open();return false">Cookie settings</a>
```

`data-crumb` names a service key. For a key the config doesn't list, the runtime warns in the console and takes the service whose `hosts` match the `src` or `data-src`, which then waits for that service's consent; without a match, or where the match is a necessary service, it never runs. A script or iframe in the page's HTML must use this markup to be blocked reliably: without it, the browser can contact the host before consent. Matching tags without markup against the services' `hosts` is a safety net for things added later, and it does not catch every way of adding them ([what it misses](../../packages/runtime/README.md#what-host-matching-misses)). A tag the project has as a [managed script](#managed-scripts) needs no markup at all: crumb adds it itself.

`data-crumb-cookies` marks an empty element, usually in the privacy policy page. The runtime fills it with the project's categories and their descriptions, every service with its vendor, description and privacy policy link, and a table of the service's cookies and storage keys with their type and retention, in the visitor's language. Above them it shows the visitor's consent ID, the date of the current choice and the categories it allows, with a button that opens the settings layer. Before a choice it asks there instead, with the banner text and the first layer's choices in the same order, and the first layer stays hidden on that page so it does not cover the declaration (on TCF projects the first layer shows as on any page). It renders in a shadow root with the project's theme tokens and button style, its headings are levels 3 and 4, so it belongs under a level 2 heading, and it takes its place in the page's flow once it has loaded: give the element a `min-height` where content follows it. The element is looked for when the page has been parsed and after the page changes, so one a client-side route adds later is filled too; its code and the texts load only on pages that have it.

`data-crumb-quiet` on any element of the page, `<body>` and the crumb tag included, keeps the banner's first layer from opening there. Nothing else changes: what needs consent stays blocked, placeholders work, and `crumb.open()` opens the settings layer. When a client-side route leaves the page, the first layer opens if a choice is still owed. In an opt-out region preselected categories run on such a page without the notice, so it belongs on single pages such as the imprint.

On a site with a nonce-based Content Security Policy, the crumb tag carries the site's nonce like any script. The runtime puts it on the scripts and styles it adds: its own chunks, managed scripts and the styles in its shadow roots. A blocked script (`type="text/plain"`) needs its own `nonce` in the markup and never gets crumb's. The policy must still allow the hosts the runtime fetches from: the publish URL and the beacon endpoint in `connect-src`.

The runtime exposes `window.crumb`: `acceptAll()`, `rejectAll()`, `accept(categories, services)`, `open()` for the settings layer, `state()`, and `onChange(listener)`, which calls the listener with the new state after every change (for callers that cannot listen to window events, such as the Tag Manager template). It fires `crumb:change` on `window` after every change. The scanner's accept-all pass calls `acceptAll()`; on TCF projects, where the API cannot grant, it clicks the first layer's real Accept all. [packages/runtime](../../packages/runtime/README.md) documents the API, the published files and the stored state.

## TCF

Projects that sell programmatic ads can enable IAB TCF 2.3 ([0007](../decisions/0007-tcf-in-v1.md)); the installation must have a CMP ID. A TCF project's config carries `tcf` (`$defs/TcfConfig`): the CMP ID and version, the GVL version and its `policyVersion`, the selected vendor IDs and the publisher's country, and optionally the publisher restrictions and Google's ad tech providers. Every locale file of the project carries `tcf` (`$defs/TcfTexts`): the GVL's purposes, special purposes, features, special features and data categories in that language, crumb's labels around them, the declarations of the selected vendors (purposes by legal basis, retention, data categories, device storage, privacy and legitimate interest URLs) and the names of the ad tech providers. The config stays small because it runs on every page view; the texts load with the banner.

The `description` of every purpose, special purpose, feature, special feature and data category is IAB's standard text for it, which the UI shows as it is (TCF Policy Appendix B); features have no switches. `standardTexts.features` is the GVL's standard text about features (they serve only purposes the visitor has a choice about), IAB's translation where its file has one, the GVL's English otherwise; the settings layer shows it under the features heading. Added in schema 1 as an optional field: absent when the GVL has none. Each vendor's `deviceStorageDisclosureUrl` is the GVL's link to its device storage disclosure, trimmed of white space, which the GVL sometimes has around it.

- The project file of a TCF project inlines the TCF core: `__tcfapi` with `ping`, `addEventListener`, `removeEventListener` and `getTCData` (CMP API v2.2), the TC string and the Consent Mode mapping, in place before the loader acts, so there is no stub phase. The TCF layers, `crumb-tcf.<hash>.js`, load with the banner and add purposes, features and vendors with their switches to both layers. A project without `tcf` loads neither.
- GDPR applies to all traffic of a TCF project (`gdprApplies` is always true).
- The TC string has the core segment and the disclosed vendors segment, which TCF 2.3 makes mandatory: every selected vendor counts as disclosed. No publisher TC segment.
- Publisher restrictions take the simple form of [0023](../decisions/0023-tcf-certification-choices.md): `tcf.requireConsentPurposes` lists some of purposes 2, 7, 9 and 10, and for each, every selected vendor that declares the purpose flexible must use consent instead of legitimate interest. The TC string encodes one restriction of type 1 (require consent) per listed purpose, with those vendors; `TCData.publisher.restrictions` reports them; the settings layer shows those vendors under consent for that purpose. Without the field there are no restrictions.
- Additional Consent: `tcf.atps` lists Google's ad tech providers (ATPs) the project works with, IDs from Google's provider list that the GVL does not list, and the locale file's `tcf.atps` their names and privacy URLs. With them the runtime writes an Additional Consent v2 string beside the TC string: `2~<consented IDs>~dv.<disclosed IDs not consented>`, IDs joined by dots, each ID once, for example `2~~dv.70.89.108` before a choice or after Reject all and `2~70.89.108~dv.` after Accept all. `TCData.addtlConsent` carries it and the beacon sends it as `acString`. The banner lists the providers in their own section, apart from the TCF vendors, and counts them on the first layer. Without `atps` there is no Additional Consent string.
- Before a choice the banner announces `cmpuishown` with legitimate interests established and no consent. Accept all consents to every purpose, special feature and vendor the selected vendors declare for consent and keeps their legitimate interests. Reject all withholds every consent and objects to every legitimate interest. The settings layer sets each one; switching a legitimate interest off objects to it. TCF choices are never derived from categories: consent comes only from a click in a TCF layer on screen, and every other choice (the `crumb` API, a GPC reject) withholds every consent and objects to every legitimate interest.
- Categories still decide what crumb unblocks: a service with a `tcfVendor` runs when its category is accepted, unless it has `load: "tcf"` ([load modes](#load-modes)), and the vendor reads its TCF signals through `__tcfapi`.
- The TC string is stored in localStorage under `crumb-tcf` (in a shared cookie with `cookieDomain`, see [shared consent](#shared-consent)) and sent as the beacon's `tcString`. Changing the vendor selection, the policy version, the restrictions or the ad tech providers changes the consent scope, so visitors are asked again.
- Consent Mode v2 alongside TCF: on TCF projects the loader keeps `ad_storage`, `ad_user_data` and `ad_personalization` denied; the TCF module grants each from Google's mapping (purpose 1; purposes 1 and 7; purposes 3 and 4, by consent or a legitimate interest not objected to), only with consent for Google (vendor 755) and only when an accepted service lists the signal.

### TCF labels

`tcf.labels` in a locale file holds crumb's texts around the GVL's. The thirteen required ones date from milestone 07. The ones below were added in schema 1 as optional fields for certification readiness; the UI workstream (W3) writes them into the locale sources (`locales/tcf/<locale>.json`) and shows them. The control plane (W2) fills a label a locale lacks from English, as it does for a locale without a TCF file, so the runtime carries no fallback texts:

| Key | Where | Placeholders |
| --- | --- | --- |
| `storage` | How and how long crumb stores the TC string and the choices on the device (Appendix B D(c)(VII), controls catalogue 30) | `{days}`: the longest storage duration |
| `resurface` | First layer: how to open the settings again (C(b)(VIII)) | |
| `specialPurposesNotice` | The notice of Appendix B(f): vendor choices cover purposes and special features only, special purposes cannot be objected to, special features may serve special purpose 1 regardless | |
| `legitimateInterestLink` | First layer: the link to the legitimate interest controls | |
| `groupScope`, `groupInfo` | Projects with `cookieDomain`: the group-scope notice with the legitimate interest controls and the text of its link to `links.group` | `{domain}` in `groupScope` |
| `groupIntro` | Projects with `cookieDomain`: the first layer's text in place of `intro`, its scope sentence naming the group of sites | `{vendors}`, `{domain}` |
| `consentVendors`, `legitimateInterestVendors` | Per purpose: how many vendors ask for consent and how many rely on legitimate interest, each opening those vendors | `{count}` |
| `cookieRefresh` | After a vendor's cookie lifetime when its `cookieRefresh` is true | |
| `storageDisclosure` | The link to a vendor's `deviceStorageDisclosureUrl` | |
| `additionalConsent`, `additionalConsentIntro` | Heading and intro of the ad tech providers' section | `{providers}` in the intro: their number |
| `google` | When Google (vendor 755) is selected: how Google uses the data, ads personalisation named, with a link to Google's privacy page (the vendor's `privacyUrl`) | |

## Consent beacon

Sent with `fetch` and `keepalive` after each choice to the config's `endpoint`, as a JSON string, so the request is `text/plain` and needs no CORS preflight. No cookies, no auth. `choices` has one entry per non-necessary category of the config version, no more and no fewer, true when all of it was accepted. `region` is null without a region signal.

```json
{ "project": "abc123", "version": 42, "consentId": "<random v4 uuid>", "choices": { "analytics": true, "marketing": false }, "mode": "opt-in", "region": "AT", "gpc": false, "tcString": null }
```

On TCF projects with ad tech providers the beacon also carries `acString`, the Additional Consent v2 string. The schema only accepts one beside a TC string, in the form `2~<IDs>~dv.<IDs>`. Added in schema 1 as an optional field: absent or null without ad tech providers. The runtime (W4) sends it, the endpoint (W4) records it.

`services` lists the services accepted on their own (`["youtube"]`), each in a category whose choice is false. The endpoint refuses any other. Added in schema 1 as an optional field: absent when there are none.

During a banner experiment the beacon carries `variant`, `a` or `b`, on the first choice of a visitor who had no stored choice: the variant whose banner they answered. Later changes, returning visitors and the GPC reject in an opt-out region, which shows no banner, carry none. The endpoint refuses a `variant` for a config version that ran no experiment. Added in schema 1 as an optional field.

The server records a beacon only for a published config version of the project, with a choice for each of that version's non-necessary categories, and answers `204` with `Access-Control-Allow-Origin: *`, `404` for an unknown project or version, `422` for an invalid body and `429` over a limit. The runtime sends a beacon without a 2xx answer twice more in the same page view, after 2 and 4 seconds, as long as the visitor has not made another choice, and logs one that was never recorded to the console. A beacon equal to the latest record of the same consent ID and config version, made within the last 24 hours (same choices, services, mode, GPC flag, TC and AC string) is answered `204` and not stored again, so a repeat after a lost answer leaves one record and going back to an earlier choice leaves another. It adds the timestamp, the truncated IP and the browser family. The consent ID is generated in the browser and stored in the consent state, so a visitor can quote it in a data request.

## Consent records

Append-only rows: consent ID, project, config version, choices, the services accepted on their own, mode, region, GPC flag, TC string and AC string when present, timestamp, IP truncated to /24 or /48, browser family, and the experiment variant on a first answer during a banner experiment. The variant is exported and purged with the record. Retention defaults to 3 years after the record, set per team from 1 to 120 months. Records outlive their project and team and are deleted only when the team's retention runs out ([0016](../decisions/0016-consent-record-lifecycle.md)). Exports per client as CSV and PDF; records of a deleted team are exported by the operator only, as CSV. The endpoint accepts 60 beacons a minute per visitor network (/24 or /48) and project, and 1,200 per project; both are configurable.
