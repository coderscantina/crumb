# Milestone 04 evidence: control plane and publishing

Run on 2026-11-28 on branch `m04-control-plane`, based on `cba3363` (`integration` with milestones 01 to 03). The numbers below were taken at `37b6c9d`; the commit that holds this report differs from it only by this report.

Machine: Apple M1 Pro (arm64), macOS 27.2.1. Versions: PHP 8.5.13 (CLI), Composer 2.11.3, bun 1.4.5, MySQL 26.10.0 (Homebrew `mysqld`, a private instance on 127.0.0.1:33071 with its data in a temp directory, stopped afterwards), Playwright 1.65.1 with Chromium, opis/json-schema 2.6 for schema validation in PHPUnit, ajv 8.20.0 (the fixtures package's validator) in the end-to-end check.

## What exists

- Clients with rights `read-only`, `approve` or `edit` ([0003](../docs/decisions/0003-tenancy.md)). A client's person is a team membership with the new `client` role and the client's id (`memberships.client_id`, `invites.client_id`); they are invited from the clients page, never from the people page. `ProjectPolicy` narrows them to their own client's projects and to what the rights allow. `MeData` carries their client and its rights.
- Projects with a public key (12 lowercase letters and digits, unique across teams), domains, locales, privacy policy and imprint links, the four fixed categories created with every project, custom categories, services, text overrides, theme and policy. Tables in `create_app_tables`: `clients`, `projects`, `categories`, `services`, `publications`, `install_checks`.
- A catalogue of 16 common services (`resources/catalog/services.json`), names, first-party cookies and retention checked against the pinned Open Cookie Database. Their descriptions live in the locale sources.
- Locale sources `locales/de.json` and `locales/en.json`: unreviewed drafts, marked `"reviewed": false` with a status note, not legal copy. Milestone 08 replaces them ([locales/README.md](../locales/README.md)).
- Publishing (`app/Actions/Publishing`): compile, approval, and writing `l/<key>.v<N>/<locale>.json`, `crumb-ui.<hash>.js`, `p_<key>.v<N>.js` and the pointer `p_<key>.js` to the `crumb` disk (`public/crumb` or any Laravel disk), with `public/crumb/.htaccess` for the headers. [docs/publishing.md](../docs/publishing.md) has the layout and the Apache, nginx, S3 and CloudFront setup.
- The admin: clients, projects, and a project page with overview (publish, approve, history, embed snippet, install check), services, texts, theme with a live preview running the real runtime build, policy and settings.
- `tests/e2e/publish.ts`: the end-to-end check below.

## Acceptance criteria

### A project published in the admin works on a fixture site, and the file validates against the schema

```
$ bun run build && bun tests/e2e/publish.ts --screenshots
✓ the project has a public key (iwjk7hf5q9c9)
✓ the runtime's UI chunk is published beside the project files
✓ 2 published configs and 2 locale files validate against the schema
✓ before a choice neither GA4 nor the late-injected pixel loads or sets a cookie
✓ after Accept all GA4 and the pixel run and set _ga and _fbp
✓ the beacon names the project and version 1 and is a valid Beacon
✓ a text-only publish is version 2 with scope version 1 (got 2/1)
✓ after the text-only publish the visitor is not asked again
✓ adding a service publishes version 3 with scope version 2 (got 3/2)
✓ after adding a service the visitor is asked again
✓ the banner shows the overridden English title
✓ the runtime's UI chunk is published beside the project files
✓ 4 published configs and 6 locale files validate against the schema
✓ screenshots in …/evidence/m04
✓ published project works on the fixture shop
```

The script boots the app as a shared host would run it (`CRUMB_MODE=shared`, SQLite, PHP's built-in server, the dev seed), then in Chromium: the owner creates a project for the seeded "Demo client" (rights `approve`), adds GA4 and the Meta pixel from the catalogue with their hosts pointed at the fixture vendors (`tags.localhost`, `pixel.localhost`) and key `ga4` as the shop's markup names it, sets the privacy policy link and asks to publish. `client@crumb.test` approves on the same project page. A small Bun server then plays the static host: the published directory on `crumb.localhost` with the headers of `.htaccess`, and the fixture shop with its vendors from `packages/fixtures`. Every published config and locale file is checked with the fixtures package's `schemaErrors` (ajv against `docs/contracts/schema.v1.json`). Passed three times in a row.

In the gate, `tests/Feature/Publishing/PublishTest.php` validates every file a publish writes against the schema with opis/json-schema, for a project with region overrides, a themed bar, custom CSS, a custom category, a necessary service and a text override, and for an empty project; it also checks that the validator rejects `{"schema":1}`. `ShippedSourcesTest` compiles a project with all 16 catalogue services and validates the result.

### A text-only change does not re-ask visitors; adding a service does

`tests/Feature/Publishing/PublishTest.php`:

- `a_text_only_change_raises_the_version_but_not_the_scope_version`: a text override and a theme change, then publish: version 2, scope version 1, and the new title in `l/<key>.v2/en.json`.
- `adding_a_service_raises_the_scope_version`: version 2, scope version 2.
- `moving_a_service_or_adding_a_category_raises_the_scope_version_and_removing_one_does_not`: move, add category, remove service give scope versions 2, 3, 3 at config version 4.
- `a_version_whose_file_exists_is_never_written_again`: a leftover `p_<key>.v1.js` makes the publish version 2 and stays unchanged.

The end-to-end run above shows the same in a browser: after the text-only publish the visitor who accepted sees no banner; after a service is added the banner returns.

### Client rights hold in tests for each of the three settings

`tests/Feature/Project/ClientRightsTest.php` (13 tests, a data provider over `read-only`, `approve`, `edit`):

| What a client's person tries on their own client's project | read-only | approve | edit |
| --- | --- | --- | --- |
| `projects.show`, `.services`, `.publications`, `.preview`, `projects.list` for their client | 200 | 200 | 200 |
| `projects.updateTexts`, `.updateTheme`, `.updatePolicy`, `services.update`, `services.create`, `categories.create`, `projects.publish` | 403, nothing written | 403, nothing written | 200, published directly |
| `projects.approve` on an agency publish | 403 | 200 | 403 (the agency's publish went live at once) |
| `projects.create`, `projects.delete`, `clients.list`, `projects.list` for every client | 403 | 403 | 403 |

Plus: a client's person reaches nothing of another client's project in the same team (queries, update, texts, publish, services, categories, approve, install check: all 403, nothing changed). `PublishTest` covers the approval flow itself: a publish for an `approve` client waits, writes nothing, and approval writes exactly what was requested even after later edits; a newer request supersedes a waiting one, which can then no longer be approved; a decline writes nothing. `ClientsTest` covers inviting a client's person through the real invite acceptance and the `client` field of `/auth/me`.

### Cross-team and cross-client tests on every new query, mutation and endpoint

`tests/Feature/Project/CrossTeamProjectsTest.php`: an admin of team A tries every operation of the four new features on team B's client, project, category, service and pending publication: all 4 queries and 17 mutations answer 404, the install check endpoint 404, nothing is written, no file is published, no HTTP request leaves. The listing and creating operations act in team A only. The test reads the reactive catalogue and fails when a new `clients.*`, `projects.*`, `categories.*` or `services.*` operation has no case. Cross-client: last test of `ClientRightsTest` above.

### Admin screenshots at 360, 768 and 1280 px in light and dark

[evidence/m04/](m04/): projects, project overview, services, texts, theme, policy and clients as the owner, and the project as the client's person, each at 360, 768 and 1280 px in light and dark: 48 files, written by `bun tests/e2e/publish.ts --screenshots` with the project the run just published. Looked at the overview, services, texts, theme, policy, projects, clients and client view at several widths in both modes, and fixed what they showed: the right column of the overview stretched its rows, the history wrapped unevenly, one-line texts were tall text areas, "1 hosts". At widths under 1024 px the shell's fixed bottom bar sits over the page in the full-page shots; that is how the screenshot captures a fixed element, not the layout.

## Checks

```
$ bin/gate
✓ oxlint ✓ pint ✓ oxfmt ✓ phpstan ✓ typecheck ✓ vitest ✓ phpunit ✓ types ✓ generators
✓ gate green, except tests/Reactive: not run, REACTIVE_TEST_DB is unset. CI runs it against MySQL and Redis.
```

PHPUnit: 350 tests, 2092 assertions on SQLite; the same 350 pass on MySQL 26.10 (`DB_CONNECTION=mysql DB_PORT=33071 … php artisan test`). The first MySQL run failed two tests that compared JSON columns by key order; regions and tokens are now sorted where they are shown and compiled. Vitest: 169 tests. `bun run build`, `bin/smoke-shared-host` (green), `bun run check` in `packages/fixtures` (green, 3 sites) and in `packages/runtime` (green, 37 browser tests; loader 3,151 B gzipped, UI chunk 3,793 B, unchanged: this milestone does not touch the runtime).

`bin/gate --changed` fails pint on `public/index.php`, a file this milestone does not touch: it differs from `main` since milestone 02, and the full gate passes it. The smoke test prints an `awk` warning about a missing cookie file in its temp directory and still passes; both predate this milestone.

## Not verified

- No real S3 or CloudFront: the S3 path is the same `Storage::disk()->put()` with `ContentType` and `CacheControl` metadata, tested on a fake disk. `league/flysystem-aws-s3-v3` is not installed; milestone 09 adds it.
- No real Apache read `public/crumb/.htaccess`; the end-to-end server applies the same headers by hand. nginx and CloudFront setups are documented, not run.
- The install check was tested with faked HTTP responses and the SSRF guard; no request went to a real site.
- Chromium only. The theme preview relies on `srcdoc` frames sharing the admin's origin and on the runtime's open shadow root.
- The live preview's guardrail measurement is a client-side check; the server enforces contrast and what custom CSS may contain, not button equality.
- MariaDB, PHP-FPM and a real shared host were not tried; MySQL 26.10 and PHP's built-in server stood in.
- The DE and EN texts are drafts without legal review.
