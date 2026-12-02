# crumb agent guide

crumb is an open source cookie consent platform for agencies. One install runs banners, cookie scans and consent records for many clients and sites. It replaces hosted CMPs like Cookiebot and CookieYes for agencies that want to self-host on cheap PHP hosting, Docker, or the free hosted instance on AWS.

## Start here

Read [docs/README.md](docs/README.md) and follow its reading order. The technical briefing owns scope, the milestone index owns sequence and status, and the development workflow owns how you take, change and hand back work. Read [docs/STATUS.md](docs/STATUS.md) before starting.

## Rules that apply to every task

- Work from an assigned milestone or brief. Before editing, state the files you own, the interface you consume, the behavior you add and the check that proves it.
- Stay inside your file ownership. Changes to shared files (the published config schema, migrations, design tokens, locale sources, `packages/runtime/src/contract.ts`) go to their owner as a request.
- Regenerate generated files with their generator (`php artisan types:generate` once milestone 02 lands the app). Never edit them by hand.
- Scope changes, relaxed targets, legal texts and anything touching privacy, consent records or secrets go to Mike. Routine choices inside the contract are yours.
- The banner runtime runs on client sites. Every byte and every request it adds needs a reason in the completion report.
- A subagent in its own worktree commits its checked task to its task branch. Everything else waits until Mike asks for a commit.
- Hand back with the [completion report](docs/development-workflow.md#completion-report).

## Checks

Once milestone 02 scaffolds the app and milestone 03 the runtime package, run the checks for the paths you changed:

- App: `bin/gate --changed` while working, `bin/gate` before handing back. It runs pint, PHPStan, PHPUnit on SQLite, the generated types check, oxlint, oxfmt, vue-tsc, Vitest and the generator round trip. The app's layers, generators, data paths and migration rule are in [docs/kit/conventions.md](docs/kit/conventions.md); read it before changing anything under `app/`, `resources/`, `database/` or `routes/`.
- App on MySQL: `DB_CONNECTION=mysql DB_HOST=… DB_PORT=… DB_DATABASE=… DB_USERNAME=… DB_PASSWORD=… php artisan test` runs the same suite against MySQL or MariaDB; the shell environment wins over `phpunit.xml`. CI does this on MySQL 8.4.
- Shared-host mode: `bin/smoke-shared-host` after `bun run build` boots the app with `CRUMB_MODE=shared`, no Redis and plain PHP, and drains the queue with `schedule:run`. `SMOKE_DB_*` points it at MySQL. See [docs/shared-host.md](docs/shared-host.md).
- Shared-host zip: `bin/package-shared-host [version]` after `bun run build` writes `dist/crumb-<version>.zip`. `bun tests/e2e/installer.ts [--zip <file>] [--screenshots]` builds one, unpacks it, runs the web installer in Chromium, publishes, connects a scanner, drains the queue with `schedule:run`, runs an upgrade and checks the installer refuses to run again; `--app <dir> --url <url>` uses an unpacked copy served elsewhere, `E2E_DB_*` a MySQL database. The installer lives in `installer/`; [docs/install-shared-host.md](docs/install-shared-host.md) is the guide.
- Contracts and fixtures: `bun run check` in `packages/fixtures` (typecheck, schema validation of every fixture, the fixture site scan). `bun sources/checkout.ts` checks out and verifies the pinned sources in `.sources/`.
- Runtime: `bun run check` in `packages/runtime` (typecheck, unit and browser tests, fixture scans with the real runtime, axe, size budget). `bun run budget` alone prints sizes, requests, long tasks and CLS.
- Publishing end to end: `bun tests/e2e/publish.ts` after `bun run build` boots the app in shared mode on SQLite, publishes a project through the admin and checks it on the fixture shop in Chromium. [docs/publishing.md](docs/publishing.md) has the published files and the web server headers.
- TCF validation end to end: `bun tests/e2e/tcf-validate.ts` after `bun run build` syncs the fixture GVL, CMP list and ad tech providers from a fake IAB, publishes two TCF projects through the admin's mutations and drives the banner in Chromium: one line per check of IAB's controls catalogue (CC tech 1 to 13, CC pol 1 to 32) with the requirement of docs/tcf.md, every TC string decoded with iabtcf-es, re-consent on a moved clock and two new vendor lists. `--validator` also runs IAB's CMP Validator extension (needs Playwright's full Chromium, or one in `CRUMB_VALIDATOR_BROWSER`, and reaches IAB and Google) and writes `evidence/tcf-certification/`. [evidence/tcf-certification.md](evidence/tcf-certification.md) has the results and what stays manual; `php artisan tcf:republish [--dry-run]` republishes every live TCF project with the installed runtime ([docs/tcf.md](docs/tcf.md#the-global-vendor-list)).
- Shell end to end: `bun tests/e2e/shell.ts` after `bun run build` drives the scope selector, a project's sections, the projects list (search, sort, segments, bulk scan), a client's panel, the settings area and the command palette in Chromium, as an owner, a member, a client's person and on a phone; `--screenshots` writes the shell at 360, 768 and 1280 px in both modes to `evidence/ux/shell/`. [docs/kit/app-shell.md](docs/kit/app-shell.md#places) has the places, the route map and how to add a project section.
- First run end to end: `bun tests/e2e/onboarding.ts` after `bun run build` empties the dev seed's team and follows the guided start on the dashboard to the first recorded choice, with a client's person approving the first publish on the way; `--screenshots` writes each stage to `evidence/ux/app/`.
- Screenshots of the app outside the project workspace: `bun tests/e2e/screens.ts` after `bun run build` shoots every team page, the settings area, the shell's overlays, the sign-in pages and a client's person's view at 360, 768 and 1280 px in both modes into `evidence/ux/app/`. It fails when a page scrolls sideways or a table cuts a column off; the pictures still have to be looked at. [docs/design.md](docs/design.md#settled-rules) has the rules they are checked against.
- Managed scripts and cookie information end to end: `bun tests/e2e/managed.ts` after `bun run build` adds a managed Google Analytics 4 script through the admin, publishes, and checks on the fixture site `managed` that the tag loads only after consent and that the privacy policy page renders the cookie information. Script templates are in `resources/catalog/scripts`; [docs/managed-scripts.md](docs/managed-scripts.md) has the format.
- Project workspace end to end: `bun tests/e2e/project.ts` after `bun run build` boots the app in shared mode on SQLite with the demo data and `tests/e2e/project-seed.php`, sets up a project by keyboard (three services from the catalogue), reviews and publishes, changes look, texts and policy, turns scan findings into a service, approves as a client's person and meets a colleague's edit; `--screenshots` writes every project section at 360, 768 and 1280 px in both modes to `evidence/ux/project/`.
- Consent records end to end: `bun tests/e2e/consent.ts` after `bun run build` publishes a project, lets the real runtime send beacons from the fixture shop and checks the records, the lookup, the stats and the CSV and PDF exports. `bun tests/load/consent.ts` is the beacon and region workload for a running install. [docs/consent-records.md](docs/consent-records.md) has the route, retention and the region database (`php artisan geo:download`).
- Dashboard and statistics end to end: `bun tests/e2e/dashboard.ts` after `bun run build` boots the app in shared mode on SQLite with the demo data and compares the dashboard and a project's statistics with the database, for the agency and for a client's person; `--screenshots` writes them to `evidence/ux/dashboard/`. `php artisan consent:rollup` counts new records into the statistics ([docs/consent-records.md](docs/consent-records.md#statistics)).
- Locales: `php artisan locales:check` (in the gate) checks every banner and TCF key in all 27 locales and lists stale texts. `bun tests/e2e/locales.ts` after `bun run build` renders the banner in all 27 locales at 360 px and fails on overflow; `--tcf` does the same for the TCF layers with the fixture vendor list.
- Scanner: `bun run check` in `packages/scanner` (typecheck, the worker against every fixture deployment with the real runtime, actionlint on the Action template when installed). End to end: `bun tests/e2e/scan.ts` after `bun run build` runs the worker and the Cloudflare driver through the app in shared mode on SQLite and compares every stored result with `expected/`; `--screenshots` writes the findings UI to `evidence/m06/`. [docs/scanning.md](docs/scanning.md) has the setup.

Documentation names a command only after the code adds it.

## Demo

The app in shared-host mode on SQLite with PHP's built-in server: no Docker, Redis or worker. The `demo` skill reads this section.

- Build: `composer install && bun install && bun run build`. Once per checkout: `cp .env.example .env && php artisan key:generate`.
- Data: the dev seed (`database/seeders/DevSeeder.php`) in `.demo/db.sqlite`: team "Dev team", client "Demo client" (approves before publish) and one verified account per role. No projects; create one in the admin, or see `bun tests/e2e/publish.ts` for a scripted one in its own temp install.
- Demo data for the dashboard, after the load below: `php artisan db:seed --class=DemoSeeder` adds three clients, six projects in different states (live, waiting for approval, changed, scan violations, banner missing, draft) and 60,000 generated consent records over 180 days. `DEMO_RECORDS` and `DEMO_DAYS` change the amount. Local only; it refuses to run in production.
- Environment, set in the shell so `.env` stays untouched: `APP_ENV=local APP_DEBUG=true APP_URL=http://localhost:8790 CRUMB_MODE=shared DB_CONNECTION=sqlite DB_DATABASE=$PWD/.demo/db.sqlite MAIL_MAILER=log PHP_CLI_SERVER_WORKERS=1`. Mail goes to `storage/logs/laravel.log`; with no OpenRouter key, AI is off; nothing else leaves the machine.
- Load: `mkdir -p .demo && : > .demo/db.sqlite && php artisan migrate:fresh --seed --force`.
- Serve: `cd public && php -S 127.0.0.1:8790 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`. Published banners land in `public/crumb/` (gitignored) and are served from `http://localhost:8790/crumb/`. Queued mail and notifications wait for `php artisan schedule:run`, which plays cron.
- Port: 8790.
- Open the app on `localhost`, not `127.0.0.1`: passkeys are bound to `APP_URL`'s host and refuse an IP address.
- Logins: `http://localhost:8790/dev/login/<role>` for `owner`, `admin`, `member` or `client`, or `<role>@crumb.test` with the password `password`. The demo data adds `client-2@crumb.test` and `client-3@crumb.test` for its other two clients.

## Gotchas

- `packages/runtime/src/contract.ts` is generated from `docs/contracts/schema.v1.json`. Change the schema, then run `bun run types` in `packages/fixtures`.
- Fixture sites run on `*.localhost` hosts, which Chromium resolves to loopback by itself. Fixture URLs carry no port; the fixture server adds its own.
- Chromium caps cookie lifetimes at 400 days. Expected scan results list what the browser stores, not what a tag asks for.
- `create_app_tables` is frozen: hosted crumb runs it. Every schema change is a new migration that only adds, so the release before it still runs ([conventions](docs/kit/conventions.md#migrations)).
- Queries, mutations, endpoints, filters and AI actions start from their generator (`php artisan make:query`, `make:mutation`, `make:endpoint`, `make:filter`, `make:ai-action`, `make:feature`). `bin/generators-roundtrip` runs at the end of the gate and must stay green after any change to the generators or stubs.
- Statistics come from `consent_daily_stats`, not from the records. A test or a script that writes records runs `php artisan consent:rollup --lag=0` before it reads statistics.
- `resources/js/types/generated.d.ts` comes from `php artisan types:generate`. Rerun it after changing a data class, query, mutation or AI action and commit the result; the gate fails on a stale file.
- There is no `app/Features`; the layout is layer first. Composables are imported explicitly, a bare `fetch` fails lint.

## Writing

Plain words, sentence case headings, straight quotes, no em dashes. Gitmoji commits with a lowercase plain-language subject, for example `✨ block iframes until their category is accepted`.
