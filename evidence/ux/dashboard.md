# Dashboard and statistics evidence

Run on 2026-11-28 on branch `ux-dashboard`, based on `b198bcf` (the head `ux-shell` and `ux-scripts-embed` also start from; the `integration` branch itself was at `87ee95f`).

Machine: Apple M1 Pro (arm64), macOS 27.2.1. Versions: PHP 8.5.13 (CLI), bun 1.4.5, Playwright with Chromium, MySQL 26.10.0 (Homebrew `mysqld`, a private instance on a random port with its data in the session's scratch directory, stopped afterwards).

## What exists

- `consent_daily_stats` and `consent_rollup_cursor` in `create_app_tables`, an index on `consent_records.created_at`, `php artisan consent:rollup` every five minutes, and the purge deleting statistics past retention ([docs/consent-records.md](../../docs/consent-records.md#statistics), [0019](../../docs/decisions/0019-consent-statistics-rollup.md)).
- Reactive `consentRecords.stats` (a project, a client or the team; rewritten on the rollup), `projects.attention`, `projects.activity`, `projects.consent`.
- The dashboard (`resources/js/pages/Dashboard.vue`) and a project's statistics (`resources/js/pages/projects/Stats.vue`, mounted as the project's Consent tab), built from the stat components in `resources/js/components/stats/`.
- `database/seeders/DemoSeeder.php` and `tests/e2e/dashboard.ts`.

## Rollup on a million records, MySQL

`DEMO_RECORDS=1000000 DEMO_DAYS=365 php artisan db:seed --class=DemoSeeder` wrote 999,992 records for five projects of one team (242 MB of rows, 396 MB of indexes).

| | Result |
| --- | --- |
| `consent:rollup --rebuild` over all 999,992 records | 19.5 s wall, 1.2 s of it PHP |
| Rows in `consent_daily_stats` afterwards | 52,512 (8 MB): 1,825 total, 3,648 mode, 28,868 region, 12,696 browser, 5,475 category |
| A run with nothing new | 0.2 s, most of it PHP starting |

Each query below is the handler called 20 times in one process, median.

| Query | Period | Median |
| --- | --- | --- |
| `consentRecords.stats`, whole team (999,992 records) | 365 days and the 365 before | 86.6 ms |
| `consentRecords.stats`, whole team | 30 days | 18.3 ms |
| `consentRecords.stats`, one project (380,001 records) | 365 days | 21.4 ms |
| `consentRecords.stats`, one project | 30 days | 4.5 ms |
| `projects.consent` | 365 days | 36.6 ms |
| `projects.attention` | | 5.3 ms |
| `projects.activity` | | 2.4 ms |

Milestone 05 measured 2.2 s for one project's 365 days on a million records, counted from the records.

## Checks

```
$ bin/gate
✓ oxlint ✓ oxfmt ✓ typecheck ✓ pint ✓ vitest ✓ phpstan ✓ locales ✓ phpunit ✓ types ✓ generators
✓ gate green, except tests/Reactive: not run, REACTIVE_TEST_DB is unset. CI runs it against MySQL and Redis.

$ DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=… DB_DATABASE=crumb_test DB_USERNAME=root DB_PASSWORD= php artisan test
Tests: 550 passed (3560 assertions)

$ bun run build && bun tests/e2e/consent.ts
✓ consent becomes a record          (13 checks, the statistics one after `consent:rollup --lag=0`)

$ bun tests/e2e/dashboard.ts --screenshots
✓ the rollup counted every record once (40011 of 40011)
✓ the team dashboard shows 3,807 choices and 72.6% opted in over 30 days
✓ the projects that need someone are listed with their reasons, the most urgent first
✓ the latest publishes and scans are listed
✓ a reason links to the place it is dealt with (the scans of the project)
✓ a project's statistics show its own 1,443 choices and a year as a calendar
✓ the chosen period carries over to the dashboard
✓ arrowing through the chart reads a step and its values
✓ the client's dashboard shows their 1,904 choices and no other client's project
```

Tests added: `tests/Feature/Consent/RollupTest.php` (a day per dimension, exactly once across runs and days, statistics go with the project, the purge, the schedule), `StatsTest.php` (rewritten), `tests/Feature/Project/AttentionTest.php`, `ActivityTest.php`, `ProjectConsentTest.php`, each with its client-scope case, the cross-team cases in `CrossTeamConsentTest.php` and `CrossTeamProjectsTest.php`, and `tests/js/lib/consent-stats.test.ts`.

The chart palette was run through the dataviz skill's `validate_palette.js` on the card rung of both modes: all checks pass, with a contrast warning for three light-mode colours that the legend's names and values and the screen-reader table answer.

## Screenshots

[dashboard/](dashboard/): `team-dashboard`, `client-dashboard` and `project-statistics` at 360, 768 and 1280 px in light and dark (18 files), and `team-dashboard-opt-in-90-days-1280-{light,dark}.png` for the opt-in rate view with a week pointed at. All were looked at. Fixed after looking: tile figures cut off on a phone (tiles became rows with the sparkline beside the text), the calendar running out of its panel and opening on its oldest weeks, the last axis label hanging outside the plot, a "−0%" change, hidden table columns showing in the stacked phone table, and the tick labels of the rate chart rounding 72.5% to 73%.

## Not verified

- MariaDB. The rollup uses no dialect-specific SQL, but only MySQL 26.10 and SQLite ran.
- A screen reader. The charts carry a table and a live region, and the keyboard path is in the end-to-end script; nobody listened to it.
- The cost of the new `created_at` index on the beacon path was not measured.
- Accent presets other than the default blue. The charts use fixed series colours, so only the period picker and focus rings change.
- Real traffic. All records are generated.
