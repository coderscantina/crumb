# Milestone 11 evidence: environments

Run on 2026-11-30 on branch `t3/add-project-environments`, from `9bc5ff5` (the brief and decision [0026](../docs/decisions/0026-environments.md)). The checks below ran at `0d6fda2`, the full gate again on the commit that adds this report and the milestone row. Nothing was pushed or merged.

The follow-ups Mike decided the same day were built on `t3/environments-followups`, from `beta-integration` at `0c656b8`: the consent state name as option A, no basic auth for scans, links copied on create, the bar rule adopted. This report describes the result; [the follow-ups](#follow-ups-of-2026-11-30) has their checks.

Machine: Apple M1 Pro (arm64), macOS 27.2.1. Versions: PHP 8.5.13, Laravel 13.44.1, bun 1.4.5, Playwright 1.65.1 with Chromium headless shell. Databases: SQLite only. MySQL was not run (see what was not verified).

## What was built

| Item | Behaviour | Where |
| --- | --- | --- |
| 1. Data model | `projects.parent_id`, `environment` and `promoted_at` in `create_app_tables`. `Project::production()` keeps the projects list, the attention, activity and consent lists, the onboarding count, the team and client statistics, client project counts and client scan reports to production. `projects.show` and every section work on a test environment unchanged. | `app/Models/Project.php`, `app/Models/Client.php`, `app/Queries/*` |
| 2. Create and delete | `projects.createEnvironment` (name, copy of production or empty). A copy takes every copy group, the privacy policy and imprint links included, through `CopyProjectSettings`; domains and the cookie domain stay empty. `projects.delete` deletes a test environment with the right to edit, and deleting production deletes its test environments. | `app/Mutations/Project/CreateEnvironmentProject.php`, `DeleteProject.php`, `ProjectPolicy.php` |
| 3. Promote | `projects.promote` copies theme, services, scripts, policy, texts, locales and TCF into production and publishes through `Publish::request`, the client's approval included. `projects.promoteReview` compiles what production would publish without writing (`PromoteEnvironment::preview`), its changes against production's live version, whether visitors are asked again, and production's publishes requested since the environment was created or last promoted, with their combined change list. | `app/Actions/Projects/PromoteEnvironment.php`, `app/Queries/Project/PromoteReviewProject.php` |
| 4. Consent separation | A test environment publishes no `cookieDomain`, and its TCF group page check is skipped. Its config carries `state`, `crumb-<key>`, and the runtime stores the choice, cookie and localStorage mirror, under `config.state ?? "crumb"`; the cookie information names it. The scanner (`IngestScanResult`, `compareScans`) counts `crumb-<key>` as crumb's own state. | `app/Actions/Publishing/CompileProject.php`, `packages/runtime/src/state.ts`, `packages/runtime/src/cookies/index.ts` |
| 5. Test records | `consent_records.test`, set from the project at the beacon (no extra query). Labelled "Test" in the records list and the lookup; left out of `consent:rollup`, so out of the statistics and the dashboard; left out of the CSV and PDF exports and `consent:export`; `consent:purge` deletes them after 30 days. | `app/Actions/Consent/*`, `PurgeConsentRecordsCommand.php` |
| 6. Scanner | A test environment behind a login is not scanned. A page that answers 401 fails its pass with "the page asks for a login (401), and crumb does not scan pages behind a login", which the scans section shows for a failed scan. The basic auth storage, mutation, job field and dialog built first were removed. | `packages/scanner/src/page-scan.js` |
| 7. Admin | The environment switch first among the title row's actions on every project section; a test environment's info bar with Delete and Promote to production; the create dialog; the promote review; the scope selector and the command palette treat a test environment as its production project. The bar rule is in [design](../docs/design.md#settled-rules), rated and adopted by Mike. | `resources/js/components/projects/Environment*.vue`, `PromoteDialog.vue`, `CreateEnvironmentDialog.vue` |

## Interface changes

- `docs/contracts/schema.v1.json`: the config gains an optional `state` string, `^crumb-[a-z0-9]{6,32}$`, added in schema 1 and published only by test environments. `$defs/ScanJob` is unchanged (the `basicAuth` object of the first build is gone). `packages/runtime/src/contract.ts` regenerated with `bun run types` in `packages/fixtures`.
- The runtime's stored state: unchanged for production. A test environment's choice is stored under `crumb-<key>`.
- New reactive operations: `projects.createEnvironment`, `projects.promote`, `projects.promoteReview`. `ProjectData` gains `parentId`, `environment`, `environments`; `ProjectSummaryData` gains `environmentIds`; `ConsentRecordData` gains `test`.
- Runtime size and requests: no new requests. Gzipped, the loader grows by 17 B (3,846 to 3,863 of 4,096 B), the experiment chunk by 8 B (708 to 716 B) and the cookie information chunk by 11 B (3,136 to 3,147 B). See [the follow-ups](#follow-ups-of-2026-11-30).

## Acceptance criteria

| Criterion | Result | Check |
| --- | --- | --- |
| A test environment created from production publishes its own file under its own key, with no approval, and production's file does not change. | Passes | `CreateEnvironmentProjectTest::a_test_environment_publishes_its_own_file_without_approval_and_production_stays` (client with the approve right, production's publish still pending, the environment's file written under its own key without `cookieDomain`) |
| A promote with an added service publishes production through the client's approval, and production visitors are asked again. A promote with only text or theme changes keeps their choice. | Passes | `PromoteProjectTest::a_promote_with_an_added_service_waits_for_the_client_and_asks_visitors_again` (pending, approved by the client's person, scope version 2), `a_promote_of_texts_and_theme_keeps_the_visitors_choice` (scope version stays 1); in the browser on the demo data, a promote with an added service published version 3 with scope version 2 |
| On a fixture site with `cookieDomain`, a choice on the test environment's host does not change production's stored choice, and the other way round. | Passes | `packages/runtime` `consent.test.ts`: "a test environment's choice and production's never meet, though production shares its cookie (0026)": production on `www.shared.localhost` with `cookieDomain`, the test environment's config (with `state`, without `cookieDomain`) on `shop.shared.localhost`; a reject on the test host, then an accept on production, leave the test host rejecting and production accepting on the same host, in `crumb` for `.shared.localhost` and `crumb-fxsharedtest` for the test host. Without `state` the same test fails. `CreateEnvironmentProjectTest` checks the published `state`. |
| A beacon from a test environment is recorded, shows as test, and is missing from exports, statistics and the dashboard; the purge removes it after 30 days. | Passes | `TestRecordsTest` (both cases); `bun tests/e2e/consent.ts` green for production records |
| A scan of a page behind a login fails with a message that says so. | Passes | `packages/scanner` `worker.test.ts`: "a page behind a login fails with a message that says so" (a page answering 401 with a Basic challenge gives no page and the error above). |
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

## Item 4: the consent state name

Mike picked A on 2026-11-30. The proposal as it was put:

The problem: production with `cookieDomain: example.com` writes the `crumb` cookie for every subdomain, so `staging.example.com` reads it. The test environment there publishes no `cookieDomain`, so its own choice stays on its host, but it still reads production's choice and, with a different scope, asks again or treats it as its own. localStorage and the TCF key `crumb-tcf` are per origin and need nothing.

| | A: optional config field (recommended) | B: rule derived from the key |
| --- | --- | --- |
| What | Schema 1 gains an optional `state` string, `^crumb-[a-z0-9]{6,32}$`, published only by test environments as `crumb-<key>`. The runtime reads and writes its cookie and localStorage mirror under `config.state ?? "crumb"`; the cookie information embed names it. | Test environment keys get a reserved form (for example a `t` and a digit), and the runtime stores under `crumb-<key>` when the key has it. No schema field. |
| Loader, gzipped | +19 B (3,846 to 3,865 B, target 4,096 B); the experiment chunk +21 B, only where an experiment runs | +53 B (3,846 to 3,899 B), and the same in the experiment chunk |
| Cost | A schema 1 addition, like `cookieDomain` and `uet` before it. Scanner matching has to treat `crumb-<key>` as crumb's own state. | Gives the key a meaning it has never had; production keys must never take the reserved form; nothing in the config says the project is a test environment. |

Measured with the runtime's own build (`scripts/build.ts`) and gzip level 9 on a prototype of each option, then reverted. Recommendation: A. As built, A came to +17 B on the loader and +8 B on the experiment chunk (below).

## What was not verified

- MySQL and MariaDB: the suite ran on SQLite only (no database credentials in this worktree). The self-referencing `projects.parent_id` key and the `(parent_id, environment)` unique index are plain on both, but CI's MySQL run is the first one.
- The Cloudflare driver's message for a page behind a login: it runs the same `page-scan.js`, but was not run against Cloudflare (decision 0008).
- `tests/Reactive` (needs `REACTIVE_TEST_DB`), as in every local gate.
- `bun tests/e2e/project.ts`, `shell.ts` and `screens.ts` were not run; the title row now carries the switch on every project section, which those screenshot checks will show.

## Remaining work

- The new EN and DE strings wait for Mike's approval; the other 25 locales are not touched (admin strings live in EN and DE only).

## Follow-ups of 2026-11-30

Built on `t3/environments-followups` from `beta-integration` at `0c656b8`, same machine and versions as above.

| Follow-up | What changed |
| --- | --- |
| Consent state name, option A | Schema 1 gains the optional `state` (`^crumb-[a-z0-9]{6,32}$`). `CompileProject` publishes `crumb-<key>` on test environments only. `read` and `write` in `packages/runtime/src/state.ts` take the name with `"crumb"` as default; the loader and the experiment chunk pass `config.state`, the cookie information lists the cookie and its mirror under it. `IngestScanResult::OWN_STATE` and `compareScans` match `/^crumb(-tcf\|-[a-z0-9]{6,32})?$/`. |
| No basic auth for scans | `basicAuth` is gone from `$defs/ScanJob`, `scan_settings.basic_auth` from `create_app_tables`, `scans.updateBasicAuth`, its args, test and dialog, `basicAuthUsername` from `ScanOverviewData`, the credential paths in `page-scan.js`, `worker.ts`, `ResolvePages` and the Cloudflare driver. A 401 page used to fail with "the page answered 401"; it now fails with "the page asks for a login (401), and crumb does not scan pages behind a login". |
| Links on create | A copy of production takes `ProjectCopyGroup::Links` as well; promote still copies `PromoteEnvironment::GROUPS`, which leaves links out. |
| Bar rule | Marked rated and adopted by Mike in [design](../docs/design.md#settled-rules). |

Runtime bytes, gzipped at level 9 with `bun run budget`:

| Part | Before | After | Why |
| --- | --- | --- | --- |
| Loader | 3,846 B | 3,863 B (+17, target 4,096) | Reads and writes the choice under the config's name: the `state` default parameter in `read` and `write`, and `config.state` at the two call sites. Cookie names are matched by splitting on `=` instead of a fixed `slice(6)`, which a name of any length needs. |
| Experiment chunk | 708 B | 716 B (+8, target 1,024) | Its `read` passes `config.state`, so a test environment's experiment sees its own stored choice. |
| Cookie information | 3,136 B | 3,147 B (+11, target 5,120) | Names the test environment's cookie and mirror `crumb-<key>` instead of `crumb`. |

No request is added. Production configs carry no `state`, so their project files only grow by the loader's bytes.

Strings removed (EN and DE): `scans.basicAuth.title`, `.description`, `.username`, `.password`, `.remove`, `.set`, `.none`, `mutations.scans.updateBasicAuth.error` and `.success`, and the server string `scans.basicAuth.testOnly` in `lang/*/scans.php`. Changed: `projects.environments.startsHint.copy` now names the links ("Services, scripts, texts, look, policy, languages, TCF and the privacy policy and imprint links. Domains are the staging site's own." / "Dienste, Skripte, Texte, Aussehen, Richtlinie, Sprachen, TCF und die Links zu Datenschutzerklärung und Impressum. Domains gehören der Staging-Seite."). New: the scanner's English error above, which the admin shows as the scanner wrote it.

| Command | Result |
| --- | --- |
| `bin/gate` | green, with `deploy/aws/app.yaml` formatted for the run and restored afterwards: that file, untouched on this branch, fails oxfmt on `beta-integration` already. Without it the gate fails on that file alone, which also stops the JS lane and the round trip; vue-tsc and Vitest ran green separately too. `tests/Reactive` not run (`REACTIVE_TEST_DB` unset). |
| `bun run check` in `packages/runtime` | green: unit and browser tests (33 and 181 pass), axe, budget as above |
| `bun run check` in `packages/scanner` | 10 pass. The first run failed once on `blog.localhost` with Chromium "Failed to find context" errors; the next two runs passed. actionlint not installed. |
| `bun run check` in `packages/fixtures` | green: 52 fixtures, 0 problems, the fixture site scan |
| `bun run build && bun tests/e2e/publish.ts` | green: "published project works on the fixture shop" |
| `bun tests/e2e/consent.ts` | green: "consent becomes a record" |
| `bun tests/e2e/scan.ts` | green: "both drivers scan the fixture sites as expected" |
