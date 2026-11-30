# Milestone 11 evidence: environments

Run on 2026-11-30 on branch `t3/add-project-environments`, from `9bc5ff5` (the brief and decision [0026](../docs/decisions/0026-environments.md)). The checks below ran at `0d6fda2`, the full gate again on the commit that adds this report and the milestone row. Nothing was pushed or merged.

Machine: Apple M1 Pro (arm64), macOS 27.2.1. Versions: PHP 8.5.13, Laravel 13.44.1, bun 1.4.5, Playwright 1.65.1 with Chromium headless shell. Databases: SQLite only. MySQL was not run (see what was not verified).

## What was built

| Item | Behaviour | Where |
| --- | --- | --- |
| 1. Data model | `projects.parent_id`, `environment` and `promoted_at` in `create_app_tables`. `Project::production()` keeps the projects list, the attention, activity and consent lists, the onboarding count, the team and client statistics, client project counts and client scan reports to production. `projects.show` and every section work on a test environment unchanged. | `app/Models/Project.php`, `app/Models/Client.php`, `app/Queries/*` |
| 2. Create and delete | `projects.createEnvironment` (name, copy of production or empty). A copy takes every copy group but links, through `CopyProjectSettings`; domains, links and the cookie domain stay empty. `projects.delete` deletes a test environment with the right to edit, and deleting production deletes its test environments. | `app/Mutations/Project/CreateEnvironmentProject.php`, `DeleteProject.php`, `ProjectPolicy.php` |
| 3. Promote | `projects.promote` copies theme, services, scripts, policy, texts, locales and TCF into production and publishes through `Publish::request`, the client's approval included. `projects.promoteReview` compiles what production would publish without writing (`PromoteEnvironment::preview`), its changes against production's live version, whether visitors are asked again, and production's publishes requested since the environment was created or last promoted, with their combined change list. | `app/Actions/Projects/PromoteEnvironment.php`, `app/Queries/Project/PromoteReviewProject.php` |
| 4. Consent separation, server side | A test environment publishes no `cookieDomain`, and its TCF group page check is skipped. The runtime part waits for Mike (proposal below). | `app/Actions/Publishing/CompileProject.php` |
| 5. Test records | `consent_records.test`, set from the project at the beacon (no extra query). Labelled "Test" in the records list and the lookup; left out of `consent:rollup`, so out of the statistics and the dashboard; left out of the CSV and PDF exports and `consent:export`; `consent:purge` deletes them after 30 days. | `app/Actions/Consent/*`, `PurgeConsentRecordsCommand.php` |
| 6. Scanner | `scans.updateBasicAuth` stores a test environment's user name and password in `scan_settings.basic_auth` (`encrypted:array`); only the user name goes back to the admin. The scan job carries `basicAuth` with the environment's domains. `page-scan.js` (both drivers) gives Chromium the credentials only when the page is on one of those domains, and only for the page's own origin (`httpCredentials.origin`). `ResolvePages` sends them on robots.txt and sitemap fetches per hop, only to hosts on those domains. | `app/Models/Scan.php`, `packages/scanner/src/page-scan.js`, `app/Actions/Scanning/ResolvePages.php` |
| 7. Admin | The environment switch first among the title row's actions on every project section; a test environment's info bar with Delete and Promote to production; the create dialog; the promote review; basic auth in the scans section; the scope selector and the command palette treat a test environment as its production project. The bar rule is in [design](../docs/design.md#settled-rules). | `resources/js/components/projects/Environment*.vue`, `PromoteDialog.vue`, `CreateEnvironmentDialog.vue`, `resources/js/components/scans/BasicAuthDialog.vue` |

## Interface changes

- `docs/contracts/schema.v1.json`: `$defs/ScanJob` gains an optional `basicAuth` object (`username`, `password`, `domains`), added in schema 1. `packages/runtime/src/contract.ts` regenerated with `bun run types` in `packages/fixtures`. A worker of an older build rejects nothing: it ignores the field and the staging page answers 401, which becomes a page error. This is outside item 4's gate, but it is a change to the shared schema file, so Mike should know.
- The published config schema and the runtime's stored state are unchanged.
- New reactive operations: `projects.createEnvironment`, `projects.promote`, `projects.promoteReview`, `scans.updateBasicAuth`. `ProjectData` gains `parentId`, `environment`, `environments`; `ProjectSummaryData` gains `environmentIds`; `ConsentRecordData` gains `test`; `ScanOverviewData` gains `basicAuthUsername`.
- Runtime size and requests: unchanged, no runtime code changed.

## Acceptance criteria

| Criterion | Result | Check |
| --- | --- | --- |
| A test environment created from production publishes its own file under its own key, with no approval, and production's file does not change. | Passes | `CreateEnvironmentProjectTest::a_test_environment_publishes_its_own_file_without_approval_and_production_stays` (client with the approve right, production's publish still pending, the environment's file written under its own key without `cookieDomain`) |
| A promote with an added service publishes production through the client's approval, and production visitors are asked again. A promote with only text or theme changes keeps their choice. | Passes | `PromoteProjectTest::a_promote_with_an_added_service_waits_for_the_client_and_asks_visitors_again` (pending, approved by the client's person, scope version 2), `a_promote_of_texts_and_theme_keeps_the_visitors_choice` (scope version stays 1); in the browser on the demo data, a promote with an added service published version 3 with scope version 2 |
| On a fixture site with `cookieDomain`, a choice on the test environment's host does not change production's stored choice, and the other way round. | Not met yet | Waits for the state name decision. With the server side alone, a choice on the test host stays on that host (no `cookieDomain`), but production's shared cookie is still read on the test host. |
| A beacon from a test environment is recorded, shows as test, and is missing from exports, statistics and the dashboard; the purge removes it after 30 days. | Passes | `TestRecordsTest` (both cases); `bun tests/e2e/consent.ts` green for production records |
| A scan of a fixture page behind basic auth finds its cookies; the credentials are not sent to any other host. | Passes | `packages/scanner` `worker.test.ts`: "a test environment behind basic auth is scanned, and its credentials reach no other host" (the staging page's cookie is found; a second host that challenges with its own 401 never receives an `Authorization` header; the same job without credentials fails with 401). `UpdateBasicAuthScanTest` for storage, the job and the sitemap reader across a redirect to another host. |
| Every new query, mutation and endpoint has a cross-team and cross-client test. | Passes | `CrossTeamProjectsTest` and `CrossTeamScansTest` list the four new operations (their completeness check fails on an unlisted one); `CreateEnvironmentProjectTest::a_client_person_reaches_no_environment_of_another_client` covers all four across clients. |

## Checks

| Command | Result |
| --- | --- |
| `bin/gate` | green: pint, oxlint, oxfmt, PHPStan, locales, vue-tsc, Vitest, PHPUnit, generated types, generator round trip; `tests/Reactive` not run (`REACTIVE_TEST_DB` unset) |
| `php artisan test` | 707 passed |
| `bun run check` in `packages/scanner` | 10 pass, 0 fail (actionlint not installed, the action template was not linted) |
| `bun run build && bun tests/e2e/publish.ts` | green: "published project works on the fixture shop" |
| `bun tests/e2e/consent.ts` | green: "consent becomes a record" |
| Screens in the browser | `evidence/m11/`, below |

## Screenshots

Taken from a local install in shared mode on SQLite with the demo data, at 1280 px in light and dark and at 360 px in light. The test environment was created through the switch and the dialog; its changes (a Meta Pixel service, the bar layout) and production's later text publish were made through tinker so the review has something on both sides.

- The switch on production: [switch-light.png](m11/switch-light.png), [switch-dark.png](m11/switch-dark.png)
- The create dialog: [create-light.png](m11/create-light.png)
- The bar on a test environment: [bar-light.png](m11/bar-light.png), [bar-dark.png](m11/bar-dark.png), [bar-360-light.png](m11/bar-360-light.png)
- The promote review, with production's publish since the environment was created: [promote-light.png](m11/promote-light.png), [promote-dark.png](m11/promote-dark.png), [promote-360-light.png](m11/promote-360-light.png)

## Item 4: proposal for the consent state name

The problem: production with `cookieDomain: example.com` writes the `crumb` cookie for every subdomain, so `staging.example.com` reads it. The test environment there publishes no `cookieDomain`, so its own choice stays on its host, but it still reads production's choice and, with a different scope, asks again or treats it as its own. localStorage and the TCF key `crumb-tcf` are per origin and need nothing.

| | A: optional config field (recommended) | B: rule derived from the key |
| --- | --- | --- |
| What | Schema 1 gains an optional `state` string, `^crumb-[a-z0-9]{6,32}$`, published only by test environments as `crumb-<key>`. The runtime reads and writes its cookie and localStorage mirror under `config.state ?? "crumb"`; the cookie information embed names it. | Test environment keys get a reserved form (for example a `t` and a digit), and the runtime stores under `crumb-<key>` when the key has it. No schema field. |
| Loader, gzipped | +19 B (3,846 to 3,865 B, target 4,096 B); the experiment chunk +21 B, only where an experiment runs | +53 B (3,846 to 3,899 B), and the same in the experiment chunk |
| Cost | A schema 1 addition, like `cookieDomain` and `uet` before it. Scanner matching has to treat `crumb-<key>` as crumb's own state. | Gives the key a meaning it has never had; production keys must never take the reserved form; nothing in the config says the project is a test environment. |

Measured with the runtime's own build (`scripts/build.ts`) and gzip level 9 on a prototype of each option, then reverted; no runtime code is committed. Recommendation: A.

## What was not verified

- MySQL and MariaDB: the suite ran on SQLite only (no database credentials in this worktree). The self-referencing `projects.parent_id` key and the `(parent_id, environment)` unique index are plain on both, but CI's MySQL run is the first one.
- The Cloudflare driver with credentials: `page-scan.js` passes `httpCredentials` with `origin`, which Playwright 1.65 supports. Whether Cloudflare's browser accepts the `origin` restriction was not checked against Cloudflare (decision 0008: tested against a stand-in only). Without it, the credentials would answer any host's 401 challenge on that page.
- `tests/Reactive` (needs `REACTIVE_TEST_DB`), as in every local gate.
- The cookieDomain acceptance criterion, as above.
- `bun tests/e2e/project.ts`, `shell.ts` and `screens.ts` were not run; the title row now carries the switch on every project section, which those screenshot checks will show.

## Remaining work

- Item 4 in the runtime once Mike picks A or B, then the fixture test of the criterion above.
- The new EN and DE strings wait for Mike's approval; the other 25 locales are not touched (admin strings live in EN and DE only).
