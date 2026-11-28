# Milestone 05 evidence: consent endpoint, records and exports

Run on 2026-11-28 on branch `m05-consent-records`, based on `8678ac1` (`integration` with milestones 01 to 04). The numbers below were taken at `d46fb1e`; the commit that holds this report differs from it only by this report.

Machine: Apple M1 Pro (arm64), macOS 27.2.1. Versions: PHP 8.5.13 (CLI and FPM, OPcache on), Laravel 13.30.1, Composer 2.11.3, bun 1.4.5, Playwright 1.65.1 with Chromium, MySQL 26.10.0 (Homebrew `mysqld`, a private instance on a random port with its data in the session's scratch directory, stopped afterwards), nginx 1.31.10, dompdf 3.1.6, maxmind-db/reader 1.15.0, poppler `pdftotext` for reading PDFs back. DB-IP IP to City Lite of 2026-11, fetched once with `php artisan geo:download`.

## What exists

- `POST /api/consent` (`routes/consent.php`, loaded outside the `web` group): checks the body against `$defs/Beacon` by hand, the project key, a published config version and the version's categories; limits each project to `CRUMB_CONSENT_RATE_LIMIT` records a minute (default 1,200) by counting its own records; stores the network (IPv4 /24, IPv6 /48, IPv4-mapped as IPv4) and the browser family, never the address or the user agent. Inserted past Eloquent, so no model event or reactive invalidation rides on the visitor path. Answers 204, 404, 422 or 429.
- `GET /api/consent/region`: DB-IP Lite through `maxmind-db/reader`, `US-<state>` from the English state name (the Lite file carries no subdivision codes), `Access-Control-Allow-Origin: *`, `Cache-Control: no-store`. `php artisan geo:download` fetches the month's file (or last month's until it is out), checks it with the reader and keeps the old one on failure; scheduled monthly once a file exists. Attribution in `NOTICE`.
- Tables `consent_records` and `consent_settings` as one block at the end of `create_app_tables`. Records are append-only: the model refuses updates and deletes.
- `consent:purge`, daily at 03:00, deletes per team past its retention (default 36 months, 1 to 120 settable) in batches of 5,000.
- Reactive `consentRecords.lookup`, `consentRecords.stats`, `consentSettings.show`, `consentSettings.update`; REST `GET /api/consent-records/export` as CSV (up to 25,000 records) or PDF (up to 1,000), per project or client, optional UTC day range. Abilities `consent.view` (every role) and `consent.manage` (owners, admins); `ConsentRecordPolicy` narrows a client's person to their own client.
- Admin: a consent records page (lookup, client export, retention) and a consent tab per project (accept rates per category over 7, 30, 90 or 365 days, project export).
- [docs/consent-records.md](../docs/consent-records.md); `tests/e2e/consent.ts`; `tests/load/consent.ts`.

## Acceptance criteria

### A beacon from the fixture site appears as a record with a truncated IP and no session cookie set

```
$ bun run build && bun tests/e2e/consent.ts --screenshots
✓ each choice is one record under the visitor's consent ID (2 records)
✓ the record holds the /24 network, not the address (127.0.0.0, 127.0.0.0)
✓ the record holds the browser family and has no user agent column
✓ the records carry the choices, the config version and the mode
✓ the endpoint answers 204 (got 204, 204)
✓ the beacon response sets no cookie
✓ the visitor holds no cookie of the app's host (none)
✓ the region lookup answers a fetch from the shop's origin (region null for loopback)
✓ the lookup finds the record of the consent ID
✓ the project shows 50% accepted per category for one accept and one reject
✓ the CSV holds the 2 stored records, in order
✓ the PDF opens and lists every stored record
✓ screenshots in …/evidence/m05
✓ consent becomes a record
```

The script boots the app in shared mode on SQLite with PHP's built-in server and the dev seed, publishes a project for "Demo client" through the admin (agency asks, client approves), and serves the published files next to the fixture shop as `.htaccess` would. The project's endpoint is the app itself, so the real runtime's `sendBeacon` reaches the real route from `shop.localhost`. Two fresh visitors click Accept all and Reject all; the script reads the SQLite file directly. Passed on three runs, the last two at `d46fb1e`.

In the gate, `tests/Feature/Consent/BeaconTest.php` sends the beacon over HTTP with the admin's session cookie riding along and checks the response carries no cookie, every stored field, /24 and /48 truncation and IPv4-mapped addresses, refusal of non-beacons, of each invalid fixture beacon, of unknown projects and pending or missing versions, of choices for categories the version did not ask about, the per-project limit per minute under a controlled clock, and that the model refuses a change. `BeaconShapeTest` runs 29 beacons (the 4 fixture beacons, the 2 invalid fixtures and 23 variants of a valid one) through the hand check and through the schema with opis/json-schema and requires the same verdict.

### Records past retention are purged by the scheduled job, using a controlled clock in tests

`tests/Feature/Consent/PurgeTest.php`: at 2030-06-15 02:59 the schedule has no due `consent:purge`; at 03:00 it has one, and running it deletes exactly the records older than each team's retention (36 months by default, 12 for a team that set it) and keeps the ones a second inside it. `schedule:run` starts each command as its own process, which cannot see the test's in-memory database, so the test asks the schedule what is due and runs that command in the test. A second test purges 5,003 records across batches. On a shared host the purge is part of the cron line's `schedule:run`; `bin/smoke-shared-host` shows that line drains the scheduler there.

### Exports open and match the stored records

`tests/Feature/Consent/ExportTest.php`: a project CSV and a client CSV (both projects, not another client's) equal the stored rows field by field, read back from the database, oldest first; a day range selects the right records; the PDF starts with `%PDF-` and `pdftotext` finds every consent ID, timestamp, network and region in it (skipped where poppler is missing); a PDF stops at 1,000 records and says so in `X-Export-Truncated`; format, scope and range are validated; a client's person exports their own client only. The end-to-end run above downloads both files through the admin's export menu in Chromium and compares them with the SQLite rows.

### Lookup, stats, cross-team and cross-client

- `LookupTest`: every record of a consent ID oldest first, case-insensitive, with project, client, version, accepted and rejected categories and the network; a client's person looks up within their own client and gets 403 for another client or none; a non-UUID is a 422.
- `StatsTest`: accepts and rejects per category in the period, records before it and in other projects left out, a custom category with its name; only 7, 30, 90 and 365 days are accepted. The query runs on SQLite and on MySQL (different JSON boolean reads, both tested).
- `RetentionTest`: 36 months by default, owners and admins change it, members read but get 403 on change, bounds 1 and 120.
- `CrossTeamConsentTest`: fails when a new `consentRecords.*` or `consentSettings.*` operation has no case. An admin of team A gets no records of team B through lookup (with or without B's client), 404 on B's stats and both exports, A's own retention from show, and an update that writes A's row only. A client's person gets 403 on another client's lookup, stats and exports and on the retention update.

### Geo lookup

`RegionTest` writes a small MaxMind DB in DB-IP Lite's shape (`tests/Support/TinyMmdb.php`) and checks US states, the District of Columbia, the US without a state, a country, GB, IPv6, an unknown address, the CORS and cache headers, no cookie, and `null` without a database file. `DownloadGeoDatabaseTest` fakes db-ip.com: last month's file is taken while this month's answers 404, and a broken download leaves the file in use. No test downloads anything. Against the real 2026-11 file (127 MB) through nginx and PHP-FPM: 8.8.8.8 → `US-CA`, 193.170.192.1 → `AT`, 81.2.69.142 → `GB`, 2001:4860:4860::8888 → `CA`.

### Admin screenshots at 360 and 1280 px in light and dark

[evidence/m05/](m05/): the consent records page with a lookup result as the owner and as the client's person, and the project's consent tab, each at 360 and 1280 px in light and dark, 12 files, written by the end-to-end run. Looked at all of them. The first pass clipped the project tab at 360 px (the period tabs and date fields ran past the edge because the page grid sized to the tabs); fixed with a `minmax(0,1fr)` track and inline-size containment, so the period tabs now scroll inside the card like the project tab bar. As in milestone 04, the shell's fixed bars sit over the page in full-page shots under 1024 px; that is how the screenshot captures fixed elements.

## Load test

The shared-host reference (all-inkl) was not available and Docker (OrbStack) was not running. Stand-in, all on the M1 Pro: nginx 1.31.10 with 2 workers, PHP-FPM 8.5.13 with `pm = static` and 8 children, OPcache on with `validate_timestamps = 0`, MySQL 26.10, the app copied out of the worktree with `CRUMB_MODE=shared` (database cache, queue and sessions), `APP_ENV=production`, `config:cache`, `route:cache` and an optimized autoloader. One team with 20 published projects. The load generator, `tests/load/consent.ts`, ran on the same machine with keep-alive and sent random consent IDs and choices with forwarded public addresses.

| Workload | Requests | Statuses | p50 | p95 | p99 | max |
| --- | --- | --- | --- | --- | --- | --- |
| Beacons, 50/s for 60 s over 20 projects | 3,000 | 204: 3,000 | 5.8 ms | 6.7 ms | 8.1 ms | 95.1 ms |
| Beacons, 16 in flight (1,663/s) | 5,000 | 204: 5,000 | 9.4 ms | 11.9 ms | 14.7 ms | 23.3 ms |
| Region, 50/s for 30 s | 1,500 | 200: 1,500 | 4.1 ms | 5.9 ms | 21.6 ms | 103.4 ms |
| Region, 16 in flight (1,921/s) | 3,000 | 200: 3,000 | 7.8 ms | 12.1 ms | 15.4 ms | 24.5 ms |
| Beacons, 50/s for 60 s, one project holding 1,000,000 records | 3,000 | 204: 3,000 | 5.9 ms | 13.8 ms | 66.4 ms | 154.9 ms |
| Beacons to that project, 16 in flight (1,263/s) | 1,000 | 204: 1,000 | 11.6 ms | 19.4 ms | 30.6 ms | 39.2 ms |

Target "consent endpoint p95 under 100 ms at fair-use volume" (proposed, [0015](../docs/decisions/0015-performance-targets.md)): met on this stand-in at 50 beacons a second (about 4.3 million a day, far above any single site) with p95 6.7 ms, and 13.8 ms with a million stored records. **Measured locally only**, on a fast laptop with no network between client and server; an all-inkl account will be slower, and the fair-use volume is still open.

Admin side with the million records: stats over 30 days (29,149 records) 194 ms, over 365 days (337,064 records) 2,169 ms. A 25,000-record CSV 1.2 s at 44 MB peak; a 1,000-record PDF 1.3 s at 100 MB peak under `memory_limit=128M`. The load run found two problems, both fixed before the numbers above: the PDF used the shared table layout, which costs dompdf about 0.6 MB per 12-column row (250 rows 168 MB, 1,000 rows 860 MB, the 2,000-row cap ran out of 512 MB), so consent PDFs now print one paragraph per record and stop at 1,000; and the truncation check counted every record (3.8 s on a million), now it probes one record past the cap.

## Checks

```
$ bin/gate
✓ oxlint ✓ pint ✓ oxfmt ✓ phpstan ✓ typecheck ✓ vitest ✓ phpunit ✓ types ✓ generators
✓ gate green, except tests/Reactive: not run, REACTIVE_TEST_DB is unset. CI runs it against MySQL and Redis.
```

- PHPUnit: 421 tests on SQLite, the same 421 on MySQL 26.10 (`DB_CONNECTION=mysql DB_PORT=<private port> … php artisan test --exclude-testsuite=Reactive`). The first MySQL run failed one test: MySQL stores JSON object keys in its own order, so choices read differently than on SQLite. The model now sorts them on reading. Vitest: 169 tests.
- `bun run build`, then `bin/smoke-shared-host` green on SQLite and on MySQL 26.10 (`SMOKE_DB_*`). It prints the `awk` warning about a missing cookie file that predates this milestone.
- `bun run check` in `packages/fixtures` green (3 sites) and in `packages/runtime` green (9 unit and 37 browser tests; loader 3,151 B, UI chunk 3,793 B gzipped, unchanged: this milestone does not touch the runtime).
- `bun tests/e2e/consent.ts` green on three runs, `bun tests/e2e/publish.ts` still green.

## Not verified

- No all-inkl or other real shared host, no MariaDB, no Apache, no Docker image: native nginx, PHP-FPM and MySQL 26.10 on the laptop stood in. Load generator and server shared one machine.
- Behind a proxy or CDN: `bootstrap/app.php` reads `TRUSTED_PROXIES` with `env()`, which returns nothing once `config:cache` stops reading `.env`. The load test passed it as an FPM pool variable to exercise the region lookup. Without that, records behind a proxy hold the proxy's network. Not fixed here (Platform's file).
- Chromium only. The region lookup's CORS was checked with a cross-origin `fetch` from the shop; no project with region overrides went through the runtime's own lookup in this run (milestone 03 covers that against the fixture server).
- The PDF test reads text with poppler's `pdftotext`; where it is missing (CI as configured today) the text check is skipped and only the `%PDF-` header is checked.
- The admin pages did not go through a `design-variants` pass; they follow the existing settings and project page patterns.
- `tests/Reactive` did not run (no `REACTIVE_TEST_DB`).
