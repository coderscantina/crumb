# Milestone 10 evidence: release gate, local part, before release

Run on 2026-11-28 on branch `m10-local`, from `c9f14d9` (`integration` with milestones 01 to 08). The numbers below were taken at `d1c6767`; the commit that holds this report differs from it only by this report. This is the part of milestone 10 that runs on one machine. Milestone 09 (hosted on AWS) is not deployed, and nothing was released: no tag, no npm publish, no GitHub release, no image push.

Machine: Apple M1 Pro (arm64), macOS 27.2.1. Versions: PHP 8.5.13 (CLI and FPM, OPcache on), Laravel 13.44.1 (after the update below), Composer 2.11.3, bun 1.4.5, Playwright 1.65.1 with Chromium headless shell, MySQL 26.10.0 and Redis 8.12.0 (private instances on free ports with their data in the session's scratch directory, stopped afterwards), Apache 2.4.67 (the system `httpd` with its own config file, `mod_proxy_fcgi`, `mod_rewrite`, `mod_headers`, `mod_deflate`, stopped afterwards). Docker was not used.

## End to end

`tests/e2e/release.ts` (new) runs the whole product on one fresh install with no dev seed: `kit:setup` and `optimize`, then in Chromium the first account signs up and confirms its address from the mailed link, owns a new team, adds a client that approves before publish, invites the client's person, who accepts from the mailed invite; the owner creates a project with GA4 and asks to publish; the client's person approves. The scanner worker CLI, with a token from `scanner:install`, scans the shop and flags the late Meta pixel; the alert is mailed. The owner adds the pixel, the client approves version 2, two visitors accept and reject, the second scan is clean, and the owner exports the client's records as CSV and PDF.

```
$ bun run build && bun tests/e2e/release.ts
✓ CRUMB_MODE=shared picks cache, queue, sessions, registry and broadcaster (database,database,database,database,null)
✓ the first account signs up as owner of its own team (Agency Owner's team)
✓ the SPA shell has realtime off, so the admin polls
✓ the client's person joins the team through the mailed invite
✓ nothing is published before the client approves
✓ the client's approval publishes version 1 of …, a valid config
✓ the worker CLI ran the scan (exit 0)
✓ the first scan flags the late Meta pixel and its cookie before consent
✓ the violation alert waits in the database queue
✓ one schedule:run drained the queue and mailed the alert
✓ version 2 with the pixel is published and valid
✓ before a choice neither GA4 nor the late pixel loads
✓ Accept all runs both tags, Reject all neither
✓ the consent route answers 204 and sets no cookie (204, 204)
✓ the worker CLI ran the scan (exit 0)
✓ the second scan is clean: every finding is covered by the two services
✓ the CSV holds the two choices and nothing from the scan, with the /24 network and the browser family (2 rows)
✓ the PDF lists both consent IDs
✓ the log holds no error
✓ nothing tried to reach Redis

✓ release end to end green in shared mode
```

| Run | Database | Result |
| --- | --- | --- |
| `bun tests/e2e/release.ts` | SQLite | green |
| same, `E2E_DB_CONNECTION=mysql …` | MySQL 26.10 | green |
| `bun tests/e2e/release.ts --mode full` | SQLite | green, 19 checks |
| same on MySQL | MySQL 26.10 | green |
| `bun tests/e2e/release.ts --app <clean clone>` (`composer install --no-dev`) | MySQL 26.10 | green |

Shared mode runs APP_ENV=production on PHP's built-in server with Redis pointed at port 1, and cron is `schedule:run` called by the script. Full mode starts a private `redis-server` on a free port, `php artisan horizon` and `php artisan reverb:start`; Horizon sends the alert mail without cron, and a second admin window shows the new client within 10 s, which only a Reverb push can do (polling is 30 s).

What did not run in full mode: **Octane.** It needs FrankenPHP, Swoole or RoadRunner, and none runs with the installed PHP (no `swoole` extension, no `frankenphp` or `rr` binary; FrankenPHP brings its own PHP). PHP's built-in server served the app instead. The Docker image and the compose stacks did not run (no daemon).

## Targets

Runtime numbers from `bun run budget` in `packages/runtime` (gzip level 9, Chromium, 360 px for main thread and CLS). The budget now applies the fast 4G profile the briefing names for the reference machine, besides 4x CPU throttling (Chrome DevTools' preset: 9 Mbit/s down, 1.5 up, 165 ms latency). Returning visitor numbers also from the real published files on Apache, below.

| Target | Agreed or proposed | Measured | Status |
| --- | --- | --- | --- |
| Runtime loader under 6 KB gzipped, config excluded | Agreed | 3,288 B | Met |
| Banner UI chunk under 10 KB gzipped, only without stored consent | Proposed | 3,872 B; not requested on a return visit | Met |
| Returning visitor: one request, about 2 KB | Proposed | Apache install: within the pointer's 5 minutes 0 requests; after them 1 request, a 304 of 256 B. Before this branch's `.htaccess` fix: 1 request of 3,587 B gzipped body every time | Met, with the fix |
| CLS 0 from the banner | Proposed | 0.0000 for box, bar, modal, inline and the bar with a click-to-load placeholder, with and without fast 4G; also 0 on the TCF blog | Met |
| No runtime task over 50 ms, 4x CPU, fast 4G | Proposed | 0 tasks over 50 ms. Longest page task with fast 4G: box 22, bar 21, modal 21, inline 29, placeholder 19 ms; TCF blog 23 to 30 ms over three runs. CPU throttling alone: 28, 28, 34, 43, 25 ms | Met |
| TCF module only on TCF projects | Agreed | No `crumb-tcf` or stub request on the shop or the blog (`tcf.test.ts`, budget request log, the Apache run); the TCF blog loads it | Met |
| WCAG 2.2 AA, axe plus keyboard | Agreed | axe with `wcag2a`, `wcag2aa`, `wcag21a`, `wcag21aa`, `wcag22aa`: no violation in the 4 layouts, light and dark, first and settings layer, TCF layers. Keyboard by script: first Tab stop, settings, Space on a switch, Save, Escape back with focus on Settings, focus kept in the modal, placeholder by Enter. 62 browser tests green | Met for the banner. No screen reader, no person did the walkthrough |
| Consent endpoint p95 under 100 ms on the shared-host reference | Proposed | 6.8 ms at 50 beacons/s on the Apache stand-in below | Met on the stand-in; not measurable on the reference (no all-inkl account), fair-use volume still open |

Requests on a first visit to the shop on the Apache install: 3 (pointer 3,933 B, locale file 1,230 B, UI chunk 4,219 B on the wire with headers, 9,382 B in all), then the beacon on the choice. The budget's fixture server answers the pointer with a 105 B redirect instead; the real publisher writes a copy (decision in milestone 04), which is why the Apache numbers are the ones that count.

### Load test

Stand-in for the shared-host reference: the clean clone of the install check below, served by Apache 2.4.67 with `mod_proxy_fcgi` to PHP-FPM 8.5.13 (`pm = static`, 8 children, OPcache with `validate_timestamps = 0`), MySQL 26.10, `CRUMB_MODE=shared`, APP_ENV=production, `optimize` (config and route caches). 20 published projects. `tests/load/consent.ts` on the same machine.

| Workload | Requests | Statuses | p50 | p95 | p99 | max |
| --- | --- | --- | --- | --- | --- | --- |
| Beacons, 50/s for 60 s over 20 projects | 3,000 | 204: 3,000 | 5.8 ms | 6.8 ms | 7.6 ms | 13.7 ms |
| Beacons, 16 in flight (1,785/s) | 5,000 | 204: 5,000 | 8.5 ms | 11.5 ms | 14.9 ms | 19.8 ms |
| Region lookup, 50/s for 30 s, no geo file | 1,500 | 200: 1,500 | 3.5 ms | 5.9 ms | 9.4 ms | 32.8 ms |

All 8,001 stored records hold `127.0.0.0`, not an address. The region lookup ran without the DB-IP file, so it answered `null` without reading a database; milestone 05 has the numbers with the file.

## Security pass

Two read-only audits (tenant isolation; the public and machine endpoints and custom CSS), then the fixes below. Each fix comes with a test that fails without it.

### Fixed

| Severity | Finding | Fix |
| --- | --- | --- |
| Medium | Custom CSS could load remote resources: the check refused `url(`, `@import` and `@font-face` but passed `image-set()`, `-webkit-image-set()`, `image()`, `cross-fade()` and `src()`; `image-set("https://…" 1x)` fetched the image in Chromium from inside the banner's shadow root, before consent | `0959fad`: custom CSS may call only functions from a fixed list (colour, maths, gradients, transforms, filters, timing, grid, selector functions). Test: `ProjectEditingTest::custom_css_may_call_no_function_that_loads_a_resource` |
| Medium | An admin could remove an owner: `UserPolicy::delete` needed only `users.manage`. With the open invite issue below, that is a team takeover | `f910656`: removing an owner needs an owner or root, as a role change does. Test: `UserManagementTest::only_an_owner_removes_an_owner` (kit-level) |
| Low | 6to4 addresses (`2002::/16`) kept the visitor's whole IPv4 address in the /48 | `1ccf9e8`: cut to /40, the prefix plus the IPv4 /24. Test: `BeaconTest` data set `6to4 to its IPv4 /24` |
| Low | A client's person could read the full audit trail of another client's deleted project by its id: a missing record fell back to the list gate | `3f893e0`: the fallback refuses people narrowed to a client. Test: `ClientRightsTest::a_client_person_reads_no_history_of_another_clients_deleted_project` |
| Low | Vendor list links went into the TCF banner's `href` unchecked, so a `javascript:` URL in a tampered list would reach every TCF banner | `5669dba`: a vendor whose privacy link is not http(s) is left out, a bad claim link becomes null. Test: `TcfPublishTest::a_vendor_link_that_is_not_http_never_reaches_the_banner` |

### Open

| Severity | Finding | Where, and the fix I suggest |
| --- | --- | --- |
| Medium | An admin can invite someone as `owner` (`POST /api/invites {"role":"owner"}` answers 201, checked), accept with a second address and own the team. Not fixed: invites belong to milestone 09 | `app/Http/Requests/Invites/StoreInviteRequest.php`: refuse a role whose level is above the inviter's own, with a test |
| Medium | Anyone can use up a project's 1,200 beacons a minute with forged beacons (every field is in the public project file); real choices in that minute get 429 and no record. The count-then-insert can also overshoot under concurrency | Already an [open decision](../docs/milestones/README.md#open-decisions): a per-network limit (project plus /24 or /48) in front of the project cap |
| Low | The Reject/Accept guardrail is enforced only in the editor's preview. Through the mutation, custom CSS can hide Reject (`.actions .button:first-child{display:none}`) or lay an invisible Accept over the page (`position:fixed;inset:0;opacity:0`) | The runtime puts the button rules in a first cascade layer with `!important`, which later layers and unlayered custom CSS cannot override; or the server refuses those properties on `.button` and `:host`. Runtime's call |
| Low | The scanner worker's browser loads whatever a project's domain resolves to, internal addresses included (known from milestone 06) | Network policy on the hosted worker (09); for self-hosters, the Docker guide says so. A worker-side block would break the `*.localhost` fixtures without an option |
| Info | Two concurrent posts of the same signed result both pass the running check and ingest twice (only the worker holding the secret can) | Compare-and-set the scan's status before ingesting |
| Info | `tcf:sync` reads the vendor list without a size limit | A response size cap |
| Info | A read-only client's person can run the install check (outbound fetches of their own domains, throttled) | `CheckInstallProjectController` could authorize `update` |
| Info | Pending invites outlive a deleted client; a role change keeps a person's `client_id` | Delete them in `DeleteClient`; clear `client_id` on a role change |
| Info | `bootstrap/app.php` reads `TRUSTED_PROXIES` with `env()`, lost after `config:cache` (known, 09 fixes it) | The shared-host guide says so under its limits |

Checked and sound: the consent route runs outside `web` with no session, cookie, CSRF or auth middleware; its body is capped at 16 KB and depth 8 and checked field by field; choices for unknown categories are refused; CORS `*` without credentials; scanner tokens stored as SHA-256, secrets encrypted, HMAC with `hash_equals` over the raw body before parsing, results only for the installation's own running claim, payloads validated tightly; the translations API is root-only with a two-letter locale that must exist; published configs escape U+2028 and U+2029 and are only loaded by `src`; the runtime renders texts with `append` and `setAttribute`, never `innerHTML`; project and service links validated as http(s); every query, mutation, endpoint and MCP tool keeps team A out of team B (`CreateProject` looks the client up scoped, `UpdateProject` cannot move a project, category and service ids are checked against the project, scan and TCF ids against their project, exports authorize before streaming, reactive computations are keyed by team and re-authorize before pushing). The existing cross-team and client-rights suites (32 tests) pass.

## Audits

| Audit | Before | After | How |
| --- | --- | --- | --- |
| `composer audit` | 17 advisories in 7 packages (laravel/framework, league/commonmark, symfony/http-foundation, http-kernel, mailer, mime, routing) | none | `71f8b13`: `composer update` of the 7 with their dependencies (Laravel 13.30.1 to 13.44.1, Symfony 8.1 to 8.2, commonmark 2.10.10, brick/math 1.0). Kit-level commit |
| `bun audit` | 48 (2 critical, 14 high, 24 moderate, 8 low) | 15 (2 critical, 1 high, 11 moderate, 1 low) | `fca570f`: `bun audit fix` within the declared ranges, among them vue-i18n 11.4.14 (an XSS that ships to browsers) and undici. Kit-level commit |

The 15 left are dev tooling that never reaches a server or browser: tinypool under oxfmt (its fix needs oxfmt 0.80, a major formatter jump), vitest's mocker (4.1.12 is held back by the minimum package age setting), esbuild and vite 5 under vitepress (the kit docs site), glob and minimatch under workbox-build and js-beautify. After both updates `bin/gate` is green, PHPUnit passes on MySQL (499 tests), and the reactive suite passes on MySQL and Redis (11 tests).

## Install guides

- [docs/install-shared-host.md](../docs/install-shared-host.md), checked by following it on a clean copy: `git clone` of this branch into a temp directory, `composer install --no-dev --optimize-autoloader`, `bun install --frozen-lockfile`, `bun run build`, `.env` from `.env.example` with the guide's values against a fresh MySQL database and user, `key:generate`, `kit:setup`, `optimize`, `kit:doctor`, and `schedule:run` by hand for cron. Served by Apache 2.4.67 with PHP-FPM, document root `public/`, `AllowOverride All`, so the shipped `public/.htaccess` and `public/crumb/.htaccess` did the routing and the headers. The first account signed up in Chromium, confirmed its address from the mailed link and owned the team; 20 projects were published into `public/crumb/`; a visitor on the fixture shop loaded the banner from Apache and chose; the load test and the returning-visitor numbers above ran against this install; `bun tests/e2e/release.ts --app <clone>` ran the whole flow on the same `--no-dev` code. Following it found two things, both handled: `kit:doctor` fails in production with `.env.example`'s `SMS_DRIVER=log` (the guide sets `SMS_DRIVER=null`), and Apache's `-gzip` ETags never revalidated (fixed in `.htaccess`, `ddd6458`).
- [docs/install-docker.md](../docs/install-docker.md) was **not checked**: the Docker daemon was not available, so the images were not built and the compose files, the Caddyfile and the scanner container never ran. Reading the Dockerfile found two problems that block the guide; both are in milestone 09's files, so I left them:
  1. The image copies `app`, `bootstrap`, `config`, `database`, `packages`, `public`, `resources`, `routes`, `storage` and `vendor`, but not `lang/` or `locales/`. Without them the admin shows translation keys and publishing has no banner texts. Fix: `COPY lang /app/lang/` and `COPY locales /app/locales/`.
  2. `/app` is read-only for the runtime user, so the default publish root `public/crumb` cannot be written. The guide sets `CRUMB_PUBLISH_ROOT` to the storage volume and has Caddy serve it, which avoids this; a self-hoster who skips that step cannot publish.
- `docs/shared-host.md` now points to the guide instead of repeating the install steps.

## Other checks

| Check | Result |
| --- | --- |
| `bin/gate` | green: oxlint, oxfmt, pint, phpstan, locales, vue-tsc, vitest, phpunit (499 tests on SQLite), types, generators. `tests/Reactive` not run by the gate (no `REACTIVE_TEST_DB`), run separately below |
| `DB_CONNECTION=mysql … php artisan test --exclude-testsuite=Reactive` | 499 passed on MySQL 26.10 |
| `REACTIVE_TEST_DB=… vendor/bin/phpunit --testsuite=reactive --fail-on-skipped` | OK, 11 tests, on MySQL 26.10 and Redis 8.12 |
| `bun run build && bin/smoke-shared-host` | green |
| `bun run check` in `packages/runtime` | green: typecheck, 16 unit, 62 browser tests, budget |
| `bun run check` in `packages/fixtures`, `packages/scanner` | green (actionlint not installed, so the Action template was not linted) |
| `bun tests/e2e/{publish,consent,locales,scan}.ts` | green. `consent.ts` and `scan.ts` failed once when another worktree ran the same scripts on the same fixed ports at the same time; alone they pass |
| Demo recipe in AGENTS.md | followed once: `/up` 200, `/dev/login/owner` signs in as the seeded owner; stopped afterwards |

## Release steps waiting for Mike

1. Fix or accept the open items before tagging: the owner invite (09's file), the Dockerfile's missing `lang/` and `locales/` (09's file), and the per-network rate limit decision.
2. Decide the proposed targets (0015), the shared-host package (0014) and the fair-use volume.
3. Merge `integration` into `main`; create `coderscantina/crumb` on GitHub and push; gate or remove kit's `staging.yml` GHCR push first.
4. Milestone 09 on AWS, then rerun this report's end to end against hosted crumb and the Docker image.
5. `bin/release` for the first CalVer tag, `npm publish` of `@crumb-consent/runtime` at the same version, the GitHub release notes, and the Docker image build and push.
6. Legal review of the DE and EN texts and the DPA; the person check of the 22 translations.

## Not verified

- No all-inkl or other real shared host, no MariaDB, no nginx in this run: Apache, PHP-FPM and MySQL 26.10 on the laptop stood in, with the load generator on the same machine.
- No Docker, no Octane, no Horizon or Reverb inside the image: full mode ran from artisan on the host.
- Chromium only. No screen reader. The admin pages had no axe pass; the accessibility target covers the banner.
- The returning-visitor revalidation was measured on Apache with `mod_deflate`; nginx and CDNs were not tried.
- The Cloudflare driver and the GitHub Action did not run for real; OpenRouter was never called.
- The admin's people page may still offer an admin the remove button on an owner, which now answers 403; not looked at.

## Gaps and follow-ups

- `spatie/laravel-typescript-transformer` is a runtime dependency only for `types:generate`, and it pulls `jetbrains/phpstorm-stubs` (111 MB) into a `--no-dev` vendor, half of a shared-host upload. Moving it to `require-dev` is a kit-level change worth trying.
- `.env.example` sets `SMS_DRIVER=log`, which fails `kit:doctor` in production; `null` would be the safer default for self-hosters.
- The e2e scripts use fixed ports (8791 to 8798), so two worktrees running them at once collide. `tests/e2e/release.ts` picks free ports.
- The fixture server sends no cache headers for locale files, so the budget shows the TCF blog's 28 KB locale file fetched again on a return visit with an embed. The real `.htaccess` makes it immutable; not measured on a TCF project on Apache.
