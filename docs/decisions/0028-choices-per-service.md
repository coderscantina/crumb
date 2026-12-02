# 0028: Choices per service and asking again by hand

Status: Adopted by Mike on 2026-12-02

## Problem

A visitor who wants one embedded video had to accept the whole category it belongs to. Usercentrics lets visitors choose per service. [0025](0025-internal-beta.md) had put per-service choices after the beta; Mike moved them forward. Four smaller gaps came with them: no way to ask every visitor again, no way to keep the banner off a page, no word to visitors whose Global Privacy Control signal was honoured, and no support for a nonce-based Content Security Policy.

## Choice

Choices per service:

- The settings layer has a switch per service inside each optional category. A category's own switch turns all of them on or off and shows a third state while only some are on.
- A category's choice stays a boolean and is true only when all of it was accepted. Services accepted on their own are listed beside it: in the cookie as `@<service key>` in the accepted list, in the beacon and the record as `services`. Accepting every service of a category one by one is accepting the category.
- "Always allow YouTube" on a placeholder accepts that service, no longer its category.
- A choice with a category partly on counts as a reject for the re-ask wait, as any declined category does.
- The consent scope does not change: adding or moving a service asks again, as before.
- Not on TCF projects, which choose per vendor and purpose.
- In statistics and experiments a category counts as accepted when all of it was. A record with services of its own is neither "accepted all" nor "rejected all".

Asking again by hand:

- The publish review offers "Ask every visitor again" where the publish would not do it by itself. It takes a reason, which stays on the publication, in the project's history and in front of the client who approves. It raises the scope version and never skips the client's approval.

Pages without the banner:

- `data-crumb-quiet` on any element of a page, the crumb tag included, keeps the first layer from opening there. Blocking does not change.

The GPC notice:

- Where a Global Privacy Control signal is turned into a reject, a small notice says so once, with a close button. It asks nothing and takes no focus.

Content Security Policy:

- The loader reads the nonce of its own tag and puts it on the scripts and styles it adds. A blocked script of the site keeps its own nonce and never gets crumb's.

Amended at Mike's request on 2026-12-03: choices per service are a project setting, "Choices per service" in the theme editor, on by default (`theme.serviceSwitches`, published only when off). When off, visitors choose by category only: no switch per service, and no "Always allow" on placeholders, since accepting a whole category from a button that names one service would take more than it says. Services allowed on their own before stay allowed, and the consent scope does not change.

## Rejected alternatives

- Choices keyed by service only, with categories worked out from them: every stored cookie, record, statistic and Tag Manager setup reads categories today, and a new schema major would republish every project.
- A third value for a category ("partial") in `choices`: the schema, the statistics and every reader of the record treat it as a boolean.
- Asking again without a reason: asking costs every visitor a click and a site part of its consent rate, and a regulator can ask why it happened.
- A list of quiet paths in the admin: it costs config bytes on every page view, and the site knows its own pages.

## Consequences

- The banner UI chunk is 6,386 B gzipped, 242 B over the 6 KB budget of [0015](0015-performance-targets.md). Mike raised the budget to 8 KB for now. The loader grew from 3,874 to 4,089 B, and to 4,344 B with the adversarial review fixes merged the same day, and Mike raised its budget to 5 KB for now ([0015](0015-performance-targets.md)).
- A site's imprint and privacy policy can be read without the banner over them. In an opt-out region the notice is missing there too while preselected categories run, so the attribute belongs on single pages, not on a whole site.
- The Tag Manager template maps signals to categories, so a service accepted on its own stays denied there.
- The new banner text `gpc` is approved by Mike in DE and EN; 25 translations are AI drafts. Without the text there is no notice.
- A config published before this version keeps its runtime and reads cookies with `@` entries as before, ignoring them.

## Affected contracts

`$defs/Beacon.services` and `LocaleFile.banner.gpc`, both optional in schema 1. `$defs/Theme.serviceSwitches`, optional in schema 1 (2026-12-03). `crumb.accept(categories, services)` and `crumb.state().services`.
