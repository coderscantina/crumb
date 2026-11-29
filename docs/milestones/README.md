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

- Shared-host distribution: ship a pre-built archive with a web installer. Recommended. [0014](../decisions/0014-shared-host-package.md)
- Performance targets beyond the 6 KB loader. Recommended as listed. [0015](../decisions/0015-performance-targets.md)
- Hosted fair-use limits. Recommended: 25 projects per team, 1 million retained records per team. [0013](../decisions/0013-hosted-signup-and-dpa.md)
- Legal review of the DE and EN texts and the DPA: who reviews and the budget. Recommended: one Austrian or German data protection lawyer for all three, before milestone 08 closes. [0009](../decisions/0009-locales-and-review.md)
- GPC in an opt-out region counts as reject all: stored, sent as a beacon, no banner shown, so every GPC visitor creates a consent record. Recommended: keep it, the record proves the signal was honoured. Milestone 03 built it this way.
- The default banner look. Milestone 03 built "Ink"; "Outline" and "Accent" wait for a rating on the [variants page](https://claude.ai/artifact/8NfLASyBFniH5M5vdHZfAd). Recommended: Ink. Nothing goes into the design doc until rated.
- Who creates further teams on the hosted instance. Milestone 02 lets only the first account create a team; everyone else joins by invite. Recommended: an accepted invite or waitlist approval creates a team, per [0013](../decisions/0013-hosted-signup-and-dpa.md).
- Consent records when a project or team is deleted. Milestone 05 deletes them with it, so the proof is gone before retention ends. Recommended: keep them until their retention runs out.
- A per-network rate limit on the consent endpoint. The project key is public, so fake beacons can use up a project's 1,200 per minute and real choices in that minute are lost. A limit per /24 or /48 means holding that network in the cache for a minute. Recommended: add it.
- The retention range. Milestone 05 allows 1 to 120 months, default 36. Recommended: keep it.
- Who sees consent records. Every role can, including client people for their own client's projects; records hold the visitor's truncated network. Recommended: keep it, clients need the proof.
- TCF consent semantics, built by milestone 07 as recommended: reject all also objects to every legitimate interest; GDPR applies to all traffic of a TCF project, opt-out regions included; choices without the TCF switches (the API, a GPC reject) give every TCF choice only when every category was accepted; categories still decide what runs, so no limited ads before a choice. Recommended: keep all four.
- Brand logos in the admin. Service logos (`resources/js/assets/services/`, from the CC0 svg-logos and Simple Icons sets, credited in NOTICE) are trademarks of their owners, shown to name the service. Recommended: keep them, as hosted CMPs do, and ask the lawyer from 0009 to confirm in the same review.
- Captcha services (reCAPTCHA, hCaptcha, Turnstile) are catalogued as `functional`, so forms using them stay blocked until consent. Recommended: keep `functional` as the default and let a project move them to `necessary`, which the category select already allows.
- Shared consent across a project's domains: a parent cookie domain for subdomains, and an opt-in link handoff for separate domains that puts the consent ID in the URL. Recommended: cookie domain as built, link handoff off by default and opt-in per project. [0016](../decisions/0016-shared-consent-across-domains.md)
- The floating button that reopens the settings layer is on for new projects (bottom left) and off for themes saved before it. It loads the UI chunk and the locale file on every page view of a returning visitor, after the page's load event. Recommended: keep it on for new projects, since visitors must be able to withdraw as easily as they consented.
- Banner experiments store the variant a visitor answered (`a` or `b`) on their first consent record during an experiment, derived from the random consent ID, kept and exported with the record. Recommended: adopt, with no shown count. [0017](../decisions/0017-banner-experiments.md)
- Domain for crumb. `crumb.dev` is parked for sale; `crumbconsent.eu` and `getcrumb.eu` need a proper availability check. Recommended: check and buy a `.eu` before milestone 09. No record.

## Known gaps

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
- 05: exports stop at 25,000 records for CSV and 1,000 for PDF; bigger ones need a queued job. 365-day stats take 2.2 s on a million records. The PDF test needs `pdftotext` (poppler) in CI.
- 06: the Cloudflare driver never ran against Cloudflare (no keys); whether its `/script` runner allows `newContext()`, `route()` and CDP is unknown, and it cannot reach `*.localhost`. The AI suggestion and explanation ran only against fakes. The worker's Docker image was not built and the GitHub Action template never ran. Sitemaps were tested with faked responses.
- 06: milestone 09 must restrict the hosted worker's network: a team's domain could resolve to an internal address the worker's browser would load. Done on the repo side (security group plus `--public-only` in the worker), not verified on AWS.
- 09: none of the acceptance criteria can pass before the AWS deploy. The templates pass cfn-lint, the deploy workflow passes actionlint, the edge code has unit tests, S3 publishing runs against an in-process S3 stand-in; no Docker image was built. The apply checklist is in the evidence report.
- 09: the hosted scanner reaches only port 443 (security group rule limit), so `http://`-only sites can't be scanned on hosted. Hosted has no Reverb; the admin polls. A team at its record limit gets no warning before beacons stop being recorded. The DPA is a placeholder.
- 09/10: the e2e scripts use fixed ports, so two worktrees running them at once collide. One failed publish run on `integration` came from the milestone 10 agent stopping `php -S` processes on port 8793 that it took for its own.
- 10: Docker (no daemon) and Octane (no FrankenPHP, Swoole or RoadRunner for the installed PHP) did not run, so the Docker guide is unchecked. MariaDB, nginx, a real all-inkl host, Firefox, Safari and a screen reader were not tried.
- 10: the equal Reject and Accept guardrail is enforced in the theme editor only; custom CSS sent straight to the server can still hide Reject. Five info-level security items are in the evidence report. `bun audit` leaves 15 advisories in dev tooling only.
- 10: `spatie/laravel-typescript-transformer` puts 111 MB of stubs into the `--no-dev` vendor folder, about half a shared-host upload. `.env.example`'s `SMS_DRIVER=log` fails `kit:doctor` in production. The people page may still show an admin the remove button on an owner, which now answers 403.
- 06: no UI for scanner tokens, so a shared host without a shell cannot run `scanner:install`. `scans.suggest` calls the model inside the mutation's transaction. The inbox notification links to the project list, not the project.
- 07: IAB's CMP Validator was not run (a Chrome extension against a live, registered CMP). CMP ID 2 is a test ID and must not reach production. The Consent Mode v2 mapping from TCF purposes is from memory, not from a pinned source: check it against Google's documentation before a client uses TCF. No real ad tag read the TC string; the live GVL was never fetched.
- 07: the TCF banner texts in `locales/tcf/` exist in DE and EN only and `locales:check` does not cover them; the other 22 locales fall back. The fixture's German purpose texts are the TCF 2.0 translation and lack purpose 11. The loader carries about 140 B of TCF hook code on non-TCF projects.
- 04/08: the admin pages were screenshotted with 2 locales; with 24 the project texts tabs overflowed (fixed at integration). Other pages listing locales were not re-checked at 24.
- Runtime consent features: the link handoff costs about 300 B of loader on every project (see [0016](../decisions/0016-shared-consent-across-domains.md)). Microsoft UET consent mode follows the categories also on TCF projects, where UET may read the TC string as well. The theme preview does not show the floating button. The UET snippet was checked against CMP vendor guides, not Microsoft's own help page, which needs a browser to render.
- Experiments (0017): no e2e run publishes one through the admin and lets the real runtime send variant beacons (the parent runs `tests/e2e` after merging; no experiment case exists there yet). The admin shows only the latest experiment's results, the experiment has no audit trail, and the publish panel does not say a publish starts or stops an experiment. Tested in Chromium only.
- 04: Google Tag Manager is in the service catalogue without hosts, because `www.googletagmanager.com` also serves GA4's gtag.js and the runtime matches hosts, not paths. A GTM container is blocked only when its script carries `data-crumb`; a scan attributes its requests to GA4 when the project has GA4.
