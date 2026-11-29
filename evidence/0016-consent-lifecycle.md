# Consent record lifecycle and the network limit

Run on 2026-11-28 on branch `rw-consent-lifecycle`, based on `ada21ce` (`integration`). Builds [0016](../docs/decisions/0016-consent-record-lifecycle.md) and the [0013](../docs/decisions/0013-hosted-signup-and-dpa.md) amendment.

Machine: Apple M1 Pro (arm64), macOS 27.2. PHP 8.5.13 (CLI and FPM, OPcache on), MySQL 26.10.0 (a private `mysqld` on a random port, data in the session's scratch directory, stopped afterwards), nginx 1.31.10, bun 1.4.5.

## What changed

- `consent_records` and `consent_settings` have no foreign keys. Deleting a project, client or team keeps the records, and a deleted team's settings row keeps its retention.
- `consent:purge` goes by the team ids in `consent_records` and deletes a deleted team's settings row once its last record is gone.
- `consent:export` lists deleted teams with records left; `consent:export <team-id> [--from] [--to] [--output]` writes the admin export's CSV with no row limit. A deleted project's column holds its id.
- The admin lookup leaves out records of deleted projects.
- `POST /api/consent` limits each visitor network (/24, /48) per project to `CRUMB_CONSENT_NETWORK_RATE_LIMIT` beacons a minute (default 60), counted in the cache before the database queries.
- `cache:prune-database`, hourly when the default cache store is the database: Laravel's database store keeps an expired row until its key is read again, so counters of networks that never come back would stay.
- The hosted fair-use limits (projects and retained records per team) are gone: code, config, translations, `FairUseTest`, docs.

## Checks

- `bin/gate`: green (PHPUnit on SQLite; `tests/Reactive` not run without `REACTIVE_TEST_DB`, as on `integration`).
- `php artisan test` on MySQL 26.10: 521 passed.
- `bun run build`, `bin/smoke-shared-host`, `bun tests/e2e/consent.ts`, `bun tests/e2e/hosted.ts`: green.
- `tests/Feature/Consent/LifecycleTest.php`: records of a deleted project and a deleted team stay until the team's 12-month retention runs out under a controlled clock, then the settings row goes; the lookup leaves out deleted projects; the operator listing and CSV, day range, a bad day and an unknown team.
- `tests/Feature/Consent/BeaconTest.php`: the network limit per network, project and window, IPv6 /48, on the database cache with the expired row reused and pruned.

## Load test

nginx with 2 workers, PHP-FPM with `pm = static` and 8 children, OPcache with `validate_timestamps = 0`, the app copied out of the worktree with `CRUMB_MODE=shared` (database cache), `APP_ENV=production`, `config:cache`, `route:cache`, optimized autoloader, `TRUSTED_PROXIES=127.0.0.1`. One team with 20 published projects, fresh database per run. Before is `ada21ce`'s app, config and migration in the same copy. `tests/load/consent.ts` on the same machine, with random forwarded public addresses, so almost every beacon comes from a new network and pays the cache insert.

| Workload | Before p50 / p95 / p99 | After p50 / p95 / p99 |
| --- | --- | --- |
| Beacons, 50/s for 60 s, run 1 | 6.0 / 7.5 / 14.6 ms | 6.4 / 7.8 / 12.3 ms |
| Beacons, 50/s for 60 s, run 2 | 5.9 / 6.9 / 9.0 ms | 6.5 / 7.9 / 9.6 ms |
| Beacons, 16 in flight, 5,000, run 1 | 10.4 / 16.4 / 21.1 ms | 9.9 / 13.8 / 21.3 ms |
| Beacons, 16 in flight, 5,000, run 2 | 9.5 / 15.3 / 21.3 ms | 10.4 / 13.4 / 16.3 ms |
| Region, 16 in flight, 3,000, run 1 | 5.3 / 8.5 / 10.0 ms | 4.7 / 6.2 / 7.7 ms |

Every beacon answered 204 and every lookup 200. At 50 beacons a second the cache write adds about half a millisecond at p50 and p95; under concurrency the difference is inside the run-to-run noise. After: 7,993 rows in the `cache` table for 8,000 beacons, and `cache:prune-database` a minute later deleted 7,995 expired rows (left 0).

70 beacons from one forwarded address to one project within a minute: 60 × 204, 10 × 429. 70 region lookups from the same address: 70 × 200.

**Measured locally only**, as in milestone 05.
