# Milestone 06: cookie scanner with two drivers

Source revision: branch `m06-scanner` from `integration` at `8678ac1`; the checks below ran on `3b525b0`, the last code commit before this report.

Machine: Apple M1 Pro (arm64), macOS 27.2.1. Versions: PHP 8.5.13 (CLI), Laravel 13.30.1, bun 1.4.5, Playwright 1.65.1 with Chromium headless shell, MySQL 26.10.0 (Homebrew `mysqld`, a private instance on a random free port with its data in the scratchpad, stopped and removed afterwards), actionlint 1.7.12. The Open Cookie Database is the pinned `7786335` from `bun sources/checkout.ts`.

## Acceptance criteria

| Criterion | Evidence | Result |
| --- | --- | --- |
| Both drivers produce results for the fixture sites that equal the expected results | `bun tests/e2e/scan.ts`: the app in shared mode on SQLite, the fixture server publishing the real runtime build (the runtime's browser-test harness), one project per deployment with the fixture config's key and services. Round 1 runs the worker CLI against the app with an installation token; round 2 switches to `CRUMB_SCANNER_DRIVER=cloudflare` and drains the queue, so `RunCloudflareScan` calls a stand-in for Cloudflare's `/script` endpoint that runs the shipped `page-scan.js` in a local Chromium. Each stored result is checked with `compareScans` and the schema. Also `bun run check` in `packages/scanner` (the worker alone against a fake app, signatures checked) | Equal for `shop.localhost`, `blog.localhost` and `blog-tcf.localhost` with both drivers, 4 page loads each |
| A tampered result is rejected | e2e: a real worker result for a claimed job, signed, then edited (`_ga` renamed): 401; the untampered body: 204; a replay: 409. `ScannerEndpointsTest`: tampered body and wrong secret are 401 with nothing stored; another installation's claim 404; a replay 409; a cookie value or a page outside the job 422 | Rejected |
| The late-injected tag on the fixture site is found and flagged when it fires before consent | e2e, both drivers: the blog's violations are exactly `chat_uid`, `chat:visitor`, `chat:open` and `widget.localhost`, and a `scans.violations` notification went to the team; the shop has none (the runtime blocks its late Meta pixel). Worker test: the widget's requests carry an initiator. Screenshots below | Found and flagged |

No consent beacon reached the fixture install in either round (`site.beacons` stays empty): both drivers abort requests to the config's `endpoint` before `acceptAll()`.

## Commands and results

| Command | Result |
| --- | --- |
| `bin/gate` | Green: oxlint, pint, oxfmt, phpstan, vue-tsc, vitest, phpunit (389 tests on SQLite), types, generator round trip. `tests/Reactive` not run (needs `REACTIVE_TEST_DB`, as on every milestone so far) |
| `DB_CONNECTION=mysql … php artisan test` on MySQL 26.10 | 389 passed. The first run failed one new test that compared a JSON column by key order; it now compares by value |
| `bun run build && bin/smoke-shared-host` | Green |
| `bun run check` in `packages/fixtures` | Green: 26 fixtures, 3 sites |
| `bun run check` in `packages/runtime` | Green: 9 unit, 37 browser tests; loader 3,151 B gzipped, unchanged (this milestone does not touch the runtime) |
| `bun run check` in `packages/scanner` | Green: typecheck, 4 tests (every deployment equal to expected, the chat widget with its initiator, a failing page as an error, the signature), actionlint on the Action template |
| `bun tests/e2e/scan.ts --screenshots` | 22 checks green, including "Add as service opens a prefilled dialog, and the finding then names its new service"; 8 screenshots |
| `php artisan schedule:list` | `scans:schedule` hourly |

## What was built

- **Worker** (`packages/scanner`, MIT): pulls `GET /api/scanner/jobs` with an installation token, runs both passes per page in a fresh context with the 2 s settle, records cookies without values, storage keys and third-party hosts with the outermost initiating script (CDP; null elsewhere), aborts the consent beacon, posts results signed with HMAC-SHA256 hex in `X-Crumb-Signature`. `--once` drains and exits; without it the worker polls. `src/page-scan.js` is plain, self-contained JavaScript so the Cloudflare driver can send its source.
- **Container and Action**: `packages/scanner/Dockerfile` (oven/bun 1.4.5 with Chromium headless shell) and `deploy/github-action.yml` (every 30 minutes, the Playwright 1.65.1 image, `--once`).
- **Cloudflare driver**: `app/Actions/Scanning/CloudflareDriver.php` in the queued `RunCloudflareScan` job. One `/script` call per page and pass with the worker's page scan, a few sessions reused and closed, 429 waited out.
- **Jobs, tokens, verification**: `scanner_installations`, `scans`, `scan_findings`, `scan_settings` as one block at the end of `create_app_tables`. `scanner:install` / `scanner:revoke` print and revoke a token and secret (token stored as SHA-256, secret encrypted). Claims are a compare-and-set; a stale claim is handed out again. Pages come from `robots.txt` sitemaps or `/sitemap.xml`, then the start URLs, at most 50, fetched through `OutboundUrlGuard`. `scans:schedule` hourly queues the weekly scan of each published project; `scans.request` scans on demand.
- **Matching**: services first with the runtime's own rules, then the Open Cookie Database (`resources/data/open-cookie-database.json`, regenerated by `packages/scanner/scripts/open-cookie-database.ts`), then `scans.suggest`, which asks the `scans.classify` AI action and stores the answer as a suggestion only after checking ids, categories and lengths. Matching runs when findings are read, so adding a service updates them live.
- **Findings UI**: a Scans tab on the project with the latest scan and "Scan now", weekly switch and start URLs, history, and findings grouped into violations, not in any service, and covered. "Add as service" opens the existing service dialog prefilled. "Explain" streams `scans.explain` for agency and client. Violations notify the team's own people who manage projects (`scans.violations`, mail by default).
- **Docs**: [docs/scanning.md](../docs/scanning.md), [packages/scanner/README.md](../packages/scanner/README.md), the AGENTS.md Scanner line.

## Screenshots

`evidence/m06/findings-{agency,client}-{360,1280}-{light,dark}.png`, the blog project after both rounds, with AI suggestions and an explanation from a stand-in model in the e2e (not OpenRouter). I looked at all of them. Fixed on the way: the AI button sat in an empty section when every unknown finding was a violation, the right column stretched with gaps, "loaded by" named crumb's own loader (the runtime wraps DOM insertion; the outermost script is now reported), "Add as service" squeezed the text at 360 px, and two badges wrapped.

## Not verified

- **Cloudflare itself.** The driver follows developers.cloudflare.com/browser-run/script/ (read on 2026-11-28; the docs show both `/browser-run/` and `/browser-rendering/` paths, the driver uses the API reference's `/browser-rendering/`) and was tested only against the stand-in. Whether the real runner supports `browser.newContext()`, `context.cookies()`, `context.route()` and CDP sessions inside `/script` is undocumented. Cloudflare cannot reach `*.localhost`; a self-hoster points start URLs at public addresses (docs/scanning.md).
- **OpenRouter.** Both AI actions ran against kit's `FakeAiDriver` in PHPUnit and a stand-in SSE server in the e2e. Prompt quality and the real model's JSON were not tried.
- **The container image** was not built: the Docker daemon is not running on this machine. The GitHub Action never ran (no remote); actionlint passed. The Action checks out `coderscantina/crumb`, which does not exist yet.
- **Real sites**: sitemaps were tested with faked responses only; the fixture sites have no sitemap.
- Chromium only, as for milestones 01 and 03. MariaDB, PHP-FPM and a real shared host were not tried.

## Gaps

- The notification in the inbox links to the project list, not the project: the presentation map takes a fixed route. The mail links to the project's Scans tab.
- Installation tokens are made with `php artisan scanner:install`; a shared host without a shell has no UI for it yet.
- The hosted worker loads whatever start URLs a team sets on its own domains; a domain that resolves to an internal address would be loaded by the worker's browser (results carry no page content). Worth a network policy on the ECS task in milestone 09.
- `scans.suggest` calls the model inside the mutation's transaction, a few seconds per click.
- The Open Cookie Database is used for cookie and storage names, not hosts: its domain column is free text.
- With the Cloudflare driver on the database queue, `DB_QUEUE_RETRY_AFTER` must exceed the scan time (docs/scanning.md).
