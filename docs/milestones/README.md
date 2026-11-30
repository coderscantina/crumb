# Implementation milestones

Mark a milestone complete only after its acceptance criteria pass and an evidence report is linked here.

## Sequence and gates

| ID | Milestone | Dependencies | Owner | Status |
| --- | --- | --- | --- | --- |
| 01 | [Contracts, fixtures and pinned sources](01-contracts-and-fixtures.md) | None | Compliance | Complete on branch, [evidence](../../evidence/m01-contracts-and-fixtures.md) |
| 02 | [Kit foundation, shared-host mode and team tenancy](02-kit-foundation.md) | 01 | Platform | Complete on branch, [evidence](../../evidence/m02-kit-foundation.md) |
| 03 | [Banner runtime](03-runtime.md) | 01 | Runtime | Complete on branch, [evidence](../../evidence/m03-runtime.md) |
| 04 | [Control plane and publishing](04-control-plane.md) | 02, 03 | Control plane | Complete on branch, [evidence](../../evidence/m04-control-plane.md) |
| 05 | [Consent endpoint, records and exports](05-consent-records.md) | 04 | Control plane | Complete on branch, [evidence](../../evidence/m05-consent-records.md) |
| 06 | [Cookie scanner with two drivers](06-scanner.md) | 01, 03, 04 | Scanner | Complete on branch, [evidence](../../evidence/m06-scanner.md) |
| 07 | [IAB TCF 2.3 module](07-tcf.md) | 01, 03, 04 | Compliance | Complete on branch, [evidence](../../evidence/m07-tcf.md) |
| 08 | [24 locales and the translation pipeline](08-locales-and-ai.md) | 04 | Compliance | Complete on branch, [evidence](../../evidence/m08-locales-and-ai.md) |
| 09 | [Hosted crumb on AWS](09-hosted-deploy.md) | 04, 05, 06 | Platform | Repo side done, not deployed: waits for Mike's yes on AWS, IAM and GitHub, [evidence](../../evidence/m09-hosted-deploy.md) |
| 10 | [Integrated release gate](10-release-gate.md) | 02 to 09 | Platform | Local part done, release steps wait for Mike and for 09 on AWS, [evidence](../../evidence/m10-release-gate.md) |
| 11 | [Environments](11-environments.md) | 04, 05, 06 | Control plane | Complete on branch except the runtime's consent state name, which waits for Mike's pick ([proposal](../../evidence/m11-environments.md#item-4-proposal-for-the-consent-state-name)), [evidence](../../evidence/m11-environments.md); needed before the internal beta ([0025](../decisions/0025-internal-beta.md)) |

## Waves

Work runs in waves. A wave starts once every milestone of the previous wave is merged into `main`. Each milestone in a wave gets its own thread, worktree and integration branch `mNN-<slug>`.

| Wave | Milestones | Starts when |
| --- | --- | --- |
| 1 | 01 | Now |
| 2 | 02, 03 | 01 is merged |
| 3 | 04 | 02 and 03 are merged |
| 4 | 05, 06, 07, 08 | 04 is merged |
| 5 | 09 | 05 and 06 are merged |
| 6 | 10 | 02 to 09 are merged |

## Open decisions

Waiting for Mike.

- A setup code for the web installer. Whoever opens a fresh shared-host upload first can install it until the owner does. A code the owner reads over FTP from a file in the upload would close that. Recommended: add it before the first release.
- The installer makes the first account root as well as owner, so a host without a shell has someone who can open the Scanners and Translations pages. Recommended: keep it.
- A tombstone for deleted projects and teams. Their consent records survive ([0016](../decisions/0016-consent-record-lifecycle.md)), but the project's name, key and publications are gone, so a record no longer shows what the visitor saw. Recommended: keep name, key and publications of deleted projects until their last record is purged.
- Two DPA promises without a tool: closing a team, and deleting single consent records on a controller's instruction. Recommended: build both before the first hosted invite, as owner-only actions with a confirmation.
- Agency users' account data in the DPA. The draft treats it as processed for the agency; many SaaS DPAs treat it as the provider's own controller data. Recommended: the provider's own, with a short privacy notice for hosted users.
- How a test environment's runtime gets its own consent state name ([0026](../decisions/0026-environments.md)): an optional schema 1 field or a rule derived from the key. Milestone 11 recommends the optional field, +19 B in the loader against +53 B ([proposal](../../evidence/m11-environments.md#item-4-proposal-for-the-consent-state-name)).
- Deferred past the internal beta ([0025](../decisions/0025-internal-beta.md)): the setup code, the tombstone, the two DPA tools and the agency users' data above, and TCF's `enableAdvertiserConsentMode` below.
- Google's TCF integration flag `enableAdvertiserConsentMode`. crumb pushes its own Consent Mode updates on TCF projects and doesn't set the flag; Google doesn't document how the two interact. Recommended: leave it unset until a client's ad setup needs it.

Settled on 2026-11-28: shared-host zip with web installer ([0014](../decisions/0014-shared-host-package.md)); tightened targets ([0015](../decisions/0015-performance-targets.md)); texts ship labelled unreviewed ([0009](../decisions/0009-locales-and-review.md) amendment); no fair-use limits, invites create teams, Mike's own DPA ([0013](../decisions/0013-hosted-signup-and-dpa.md) amendment); GPC as reject all ([0006](../decisions/0006-consent-modes-and-geo.md) amendment); strict TCF semantics ([0007](../decisions/0007-tcf-in-v1.md) amendment); records outlive deletion, per-network rate limit, retention and visibility as built ([0016](../decisions/0016-consent-record-lifecycle.md)); no npm ([0017](../decisions/0017-no-npm-runtime.md)); hosted at `consent.coderscantina.com` ([0018](../decisions/0018-hosted-domain.md)); banner look: Mike rated Ink, Outline and Accent 9 of 10 each, so Ink stays the default and all three ship as theme editor presets ([design](../design.md)).

Settled on 2026-11-29: banner experiments ([0024](../decisions/0024-banner-experiments.md)), adopted by Mike: one variant b against the main banner inside the same guardrails, the variant on a visitor's first answer in the consent record, results read from the records with a z-test at 95 %, and the experiment code only in the files of projects that run one.

Settled on 2026-11-30: the internal beta ([0025](../decisions/0025-internal-beta.md)): own and 3 to 5 client sites on hosted AWS, TCF off, all 24 locales, records [0019](../decisions/0019-consent-statistics-rollup.md) and [0020](../decisions/0020-managed-scripts-and-cookie-information.md), the design rules, the agency wave assumptions and the new EN and DE texts adopted as built; environments ([0026](../decisions/0026-environments.md)) before the beta.

## Known gaps

- Council round 1: `bun tests/e2e/scan.ts` fails about one run in four when the machine is busy: the worker misses the YouTube iframe's cookies on the blog's accept-all pass. The scanner protocol settles 2 s after load, and under load the unblocked iframe finishes later. Waiting for network idle (with the 2 s as a floor) would fix it; that is a scanner protocol change.
- Council round 1: a scan report link cannot be revoked before its 30 days run out, short of rotating `APP_KEY`, which kills every link.
- Council round 1: TCF and shared subdomain consent are refused together, because the TC string is stored per subdomain.
- 01: the fixture scan runs in Chromium only, and the Cloudflare driver cannot reach `*.localhost`. Milestone 06 needs a tunnel or a public fixture host for that driver.
- 01: `beacons/tcf-accept.json` carries a TC string with the right shape only. Milestone 07 replaces it with an encoded one.
- 01: the fixture server sends no region signal, so fixture scans exercise opt-in only. Milestone 03 tests opt-out and GPC directly; an expected opt-out scan result is not a fixture yet.
- 02: GitHub Actions never ran (no remote). MySQL 8.4, MariaDB, PHP-FPM, a real shared host, the Docker image and the full-mode stack were not tried; MySQL 26.10 and PHP's built-in server stood in.
- 02: `composer audit` reports 17 advisories in 7 packages of kit's pinned lockfile. Updating them is a separate kit-level change.
- 02: kit's `staging.yml` pushes an image to GHCR on every push to `main`. Remove or gate it before the repo goes public.
- 02: CI does not run the fixtures and runtime checks yet.
- 03: Chromium only. No real Google tag read the Consent Mode signals, no screen reader walkthrough. The fixture server plays the edge function and the region lookup.
- 03: the scanner's accept-all pass sends real beacons. Milestone 06 must keep scanner visits out of consent records.
- 04: no real S3, CloudFront or Apache was used; the S3 driver package is left for 09 and the CORS setup is documented only. The install check ran against faked responses.
- 04: the pointer is a full copy of the project file, so a returning visitor downloads about 3.5 KB after the 5-minute cache, above the proposed "about 2 KB" in [0015](../decisions/0015-performance-targets.md).
- 08: the DE and EN texts in `locales/` are unreviewed drafts, and no person has checked the 22 AI-drafted translations (Maltese and Irish are the weakest). The lawyer should also decide whether the banner mentions transfers outside the EU and the imprint. The AI translation action never ran against OpenRouter.
- 08: `locales:check` runs in `bin/gate` and PHPUnit; adding it as its own CI step is for Platform.
- 05: `bootstrap/app.php` reads `TRUSTED_PROXIES` with `env()`, which stops working after `config:cache`. Behind a proxy or CDN, records then store the proxy's network and the region lookup answers for the proxy. Platform fixes this before 09.
- 05: the load test ran on a laptop (nginx, PHP-FPM, MySQL): p95 6.7 ms at 50 beacons/s, 13.8 ms with a million records. Not on all-inkl, not on MariaDB or Apache. The region lookup has no rate limit.
- 0016: records of a deleted project lose their publications (the config the visitor was shown) and the project's name and key; the operator's CSV shows the project id. Mapping a request to a deleted team's id needs knowledge from outside crumb, since the team's name is gone too. The admin lookup and exports leave out deleted projects. On hosted, `consent:export` without `--output` writes to the task log. No app path deletes a team yet, and on MySQL `projects.client_id` restricts deleting a client or team that still has projects. [Evidence](../../evidence/0016-consent-lifecycle.md).
- 05: exports stop at 25,000 records for CSV and 1,000 for PDF; bigger ones need a queued job. 365-day stats take 2.2 s on a million records. The PDF test needs `pdftotext` (poppler) in CI.
- 06: the Cloudflare driver never ran against Cloudflare (no keys); whether its `/script` runner allows `newContext()`, `route()` and CDP is unknown, and it cannot reach `*.localhost`. The AI suggestion and explanation ran only against fakes. The worker's Docker image was not built and the GitHub Action template never ran. Sitemaps were tested with faked responses.
- 06: milestone 09 must restrict the hosted worker's network: a team's domain could resolve to an internal address the worker's browser would load. Done on the repo side (security group plus `--public-only` in the worker), not verified on AWS.
- 09: none of the acceptance criteria can pass before the AWS deploy. The templates pass cfn-lint, the deploy workflow passes actionlint, the edge code has unit tests, S3 publishing runs against an in-process S3 stand-in; no Docker image was built. The apply checklist is in the evidence report.
- 09: the hosted scanner reaches only port 443 (security group rule limit), so `http://`-only sites can't be scanned on hosted. Hosted has no Reverb; the admin polls. The DPA is a placeholder.
- 09/10: the e2e scripts use fixed ports, so two worktrees running them at once collide. One failed publish run on `integration` came from the milestone 10 agent stopping `php -S` processes on port 8793 that it took for its own.
- 10: Docker (no daemon) and Octane (no FrankenPHP, Swoole or RoadRunner for the installed PHP) did not run, so the Docker guide is unchecked. MariaDB, nginx, a real all-inkl host, Firefox, Safari and a screen reader were not tried.
- 10: the equal Reject and Accept guardrail is enforced in the theme editor only; custom CSS sent straight to the server can still hide Reject. Five info-level security items are in the evidence report. `bun audit` leaves 15 advisories in dev tooling only.
- 10: `.env.example`'s `SMS_DRIVER=log` fails `kit:doctor` in production (the web installer writes `SMS_DRIVER=null`). The people page may still show an admin the remove button on an owner, which now answers 403.
- 06: `scans.suggest` calls the model inside the mutation's transaction. The inbox notification links to the project list, not the project.
- 07: IAB's CMP Validator was not run (a Chrome extension against a live, registered CMP). CMP ID 4095 is the fixture ID (no real CMP holds it); a real install needs its own IAB CMP ID. The Consent Mode v2 mapping from TCF purposes is from memory, not from a pinned source: check it against Google's documentation before a client uses TCF. No real ad tag read the TC string; the live GVL was never fetched.
- 07: the TCF banner texts in `locales/tcf/` exist in DE and EN only and `locales:check` does not cover them; the other 22 locales fall back. The fixture's German purpose texts are the TCF 2.0 translation and lack purpose 11. The loader carries about 140 B of TCF hook code on non-TCF projects.
- 04/08: the admin pages were screenshotted with 2 locales; with 24 the project texts tabs overflowed (fixed at integration). Other pages listing locales were not re-checked at 24.
- 04: Google Tag Manager is in the service catalogue without a host, and reCAPTCHA too, because `www.googletagmanager.com` would shadow GA4's in the runtime's first-match host lookup and `www.google.com` every other Google embed. Their managed scripts are marked with their own service; a copy the site adds itself without markup is not matched to them.
- 0014: the release workflow's zip steps never ran (no remote); in CI the zip's end to end runs on PHP's built-in server, Apache with PHP-FPM only on a laptop. No real shared host, MariaDB, nginx or FTP upload. The installer is English only.
- 0014: whoever opens a fresh upload first installs it; the window lasts until the owner runs the installer. A setup code read over FTP would close it.
- 0014: hosts whose cron can only call a URL (all-inkl's cron fetches URLs) cannot run `schedule:run`; an HTTP trigger with a secret would cover them. `geo:download` still needs a shell or a cron command.
- 0014: an upgrade whose migrations change `users`, `teams`, `memberships` or `roles` could fail `/auth/me` before the update step shows. The first account `/register` creates on a git install is not root, so such an install has no one who can open Scanners or Translations.
- 0014: `aws/aws-sdk-php` is 72 MB and 5,500 files of the zip's vendor folder. Its `removeUnusedServices` script with S3 kept would shrink the zip and the image; it changes `composer.json` for every install.
- Scripts and embed: no real vendor tag ran. The end-to-end test answers Google's host with the fixture's fake gtag.js, and the other 32 templates are only checked for their patterns and their rendered shape.
- Scripts and embed: host matching takes the first service that lists a host. Managed scripts are marked with their own service, but a script a Google tag adds later from `www.googletagmanager.com` is attributed to Google Analytics, the one catalogue service that lists that host: with Google Ads or Tag Manager accepted and analytics rejected, such a follow-up script stays blocked.
- Scripts and embed: injected scripts carry no CSP nonce, so a site with a nonce-based policy blocks managed inline scripts, as it blocks scripts the runtime unblocks.
- Scripts and embed: on a TCF project a managed Google Ads tag can load before the TCF module has granted the ad signals, as a marked tag can.
- Scripts and embed: the cookie information does not list a TCF project's vendors, is found only when the page is parsed (not after a client-side route change), and moves content below it when it renders unless the element has a `min-height`.
- Scripts and embed: template labels and notes are English only in the admin. Mouseflow, Criteo and Calendly have no cookies in the catalogue, since the Open Cookie Database lists none.
- Project workspace: nobody is told when a publish waits for the client or when the client decided. The client's person finds the request on the overview and the dashboard; a notification of both would close the loop ([evidence](../../evidence/ux/project.md)).
- Project workspace: the change list counts texts per language and does not show the old and new wording; a TCF project's vendor texts are not compared. "Save mine" after a conflict keeps the whole field, for texts every text of the languages that were edited.
- Project workspace: the install steps per platform were not followed on live WordPress, Shopify, Webflow or Tag Manager sites. US state names in the region picker are English in both admin languages. Adding a service from a scan finding does not offer to let crumb load its tag in the same step.
- Project workspace: `components/ui/form/ComboboxField.vue` prints "undefined" for an empty value and reads `placeholder` and `emptyText` as translation keys; `SelectField` and `ComboboxField` put an `aria-label` on their wrapper, not on the control. The workspace works around both with an empty string and its own `<label>`.
- App polish: the projects and clients lists are filtered, sorted and paged in the browser from one answer per query. That fits a team's hundreds of projects; a team with tens of thousands would need the server-side list contract (`docs/kit/lists.md`). The scope selector and the palette were measured at 1,200 projects, the list page was not.
- App polish: putting the guided start or the client welcome away is remembered per browser, not per account. A client's person in a team without choices still gets statistics that read zero under the welcome.
- App polish: bulk actions on projects are "Scan now" only. The clients list has none. Toasts of the project workspace's mutations ("Settings saved", "Published") still lack the period the others end with.
- App polish: the service worker fails to register when the app is served by PHP's built-in server (`sw.js` is under `/build/` and asks for scope `/` without a `Service-Worker-Allowed` header). Seen as a console error on every page during this run; not looked into.
- App polish: `bin/gate --changed` fails on `public/index.php` on any branch that differs from `main` there, because it hands pint the file by name and pint's own exclude no longer applies. `GATE_BASE=integration bin/gate --changed` avoids it.
- Agency wave follow-ups: 16 catalogue services have no logo (google-ad-manager, mouseflow, crisp, tawk, criteo, taboola, outbrain, amazon-ads, adform, awin, piwik-pro, crazy-egg, lucky-orange, fullstory, tidio, klaviyo), because neither pinned CC0 set has them; they show their initial.
- Agency wave follow-ups: an experiment's trail dates are when the step was recorded. In the Experiment section the results repeat the running experiment's trail just below the editor's. The people filter `two_factor` (API only) still ignores passkeys, while the badge counts them.
