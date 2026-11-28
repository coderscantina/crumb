# 0019: Managed scripts and the cookie information embed

Status: Proposed. Built on the branch `ux-scripts-embed` at Mike's request on 2026-11-28; the points under "Open for Mike" wait for him.

## Problem

A site has to mark every tag crumb controls with `type="text/plain" data-crumb`. Agencies want the client site to carry nothing but the crumb snippet, and they want the project's cookie information inside the client's privacy policy without copying tables by hand.

## Constraints

- The loader runs on every page view: under 4 KB gzipped ([0015](0015-performance-targets.md)), and every byte and request needs a reason.
- Nothing non-necessary may load before consent, in any form.
- The published config stays schema major 1 ([consent model](../contracts/consent-model.md#schema-versions)).
- Sites embed only the installation's script tag ([0017](0017-no-npm-runtime.md)).

## Choice

Managed scripts:

- Templates are data in the repo, one JSON file per template in `resources/catalog/scripts`, each taken from the vendor's own documentation with the source page recorded. A template belongs to a catalogue service, which gives it its category, hosts, cookies and Consent Mode signals.
- The control plane renders templates at publish time into an optional `scripts` list in the config: plain script elements with `src` or `inline`. Parameters are checked against the template's pattern when saved and again when compiled.
- The loader injects them, since a consenting visitor needs the tag on every page view without another request. The injection reuses the blocker's own bookkeeping.
- Google tags run in basic Consent Mode: the tag loads only after consent, after crumb's `update`.

Cookie information:

- `<div data-crumb-cookies></div>` in a page. The loader checks for it once after parsing and only then loads a third lazy chunk, `crumb-cookies.<hash>.js`, and the locale file.
- It renders the config and the locale file the banner already uses, in a shadow root with the banner's tokens. Its nine labels are new optional keys in `LocaleFile.banner`, shipped in all 24 locales.

## Rejected alternatives

- Inert `text/plain` script elements for managed scripts, reusing the markup path: fewer bytes, but the vendor URLs would sit in every page before consent.
- Managed scripts in their own lazy file: non-consenting visitors would download nothing, but every consenting page view would pay a request. Inline costs bytes once per config version, in a file the browser caches.
- Free-form custom scripts: any member could publish arbitrary code to a client's site. Templates with checked parameters cannot.
- The cookie information inside the UI chunk: one file less, but every first visit would download it, and the UI chunk has about 700 B left of its 5 KB.
- Rendering the cookie information on the server as an iframe or a second script tag: an extra tag for the site, and no access to the visitor's consent ID.

## Consequences

- Loader 3,287 B to 3,444 B gzipped: 92 B for managed scripts, 65 B for the cookie information hook. A project file grows by its managed scripts' own code.
- The UI chunk grows 16 B (4,404 B to 4,420 B) from sharing its token helpers with the new chunk.
- A third chunk is published with every project, and the web server patterns for immutable files name it.
- The service catalogue grows from 16 to 34 entries, with their descriptions in 24 locales.

## Open for Mike

- A 5 KB target for the cookie information chunk (now 2,395 B). The budget check enforces it; 0015 does not list it.
- The nine cookie information labels and 18 service descriptions in `de.json` and `en.json` are new source texts.
- Default categories of the new catalogue services, above all Google Tag Manager (analytics), reCAPTCHA and Turnstile (functional).
- Whether the embed should also list a TCF project's vendors, and whether `window.crumb` should get a call that renders it after a client-side route change.

## Affected contracts

[Consent model](../contracts/consent-model.md): `Config.scripts`, `$defs/ManagedScript`, nine optional keys in `LocaleFile.banner`. Schema major stays 1.
