# Consent records

How the report a visitor's browser sends about a choice becomes a record a client can hand over, how long it is kept, and the region lookup. The wire formats are in the [consent model](contracts/consent-model.md#consent-beacon); this page is the control plane's side.

## The beacon route

`POST /api/consent` (`routes/consent.php`, `App\Http\Controllers\Consent\BeaconController`, `App\Actions\Consent\RecordConsent`). The runtime sends it with `fetch` and `keepalive` after each choice, a `text/plain` JSON body, so there is no CORS preflight, and reads the answer: without a 2xx it sends the same body again after 2 and 4 seconds in that page view, then logs `crumb: choice not recorded` to the browser console. Nothing is kept in the browser for a later page view.

- **Stateless.** The route file is loaded outside the `web` group: no session starts, no cookie is read or set, nothing authenticates. Only the global middleware runs.
- **Checked.** The body must be a `$defs/Beacon` (checked by hand, kept in step with the schema by `BeaconShapeTest`), at most 16 KB, for a config version of the project that was published, with a choice for each of that version's non-necessary categories and for nothing else, with `services` only from categories whose choice is false ([0028](decisions/0028-choices-per-service.md)), and with a `variant` only when that version ran a banner experiment. A partial set is refused: the statistics would count it as accepting everything asked.
- **Limited per network.** One visitor network (the `/24` or `/48` a record keeps) may send a project `CRUMB_CONSENT_NETWORK_RATE_LIMIT` beacons a minute (default 60). The count lives in the cache under the project key and the network, and is checked before the database is touched: one cache write per beacon, on Redis or on a shared host's database cache. The window starts with the network's first beacon and lasts one minute, which is how long the network stays in the cache. The database cache keeps expired rows until they are read again, so the scheduler runs `php artisan cache:prune-database` hourly when the default cache store is the database. Without this limit anyone could use up a project's limit, since the project key is public ([0016](decisions/0016-consent-record-lifecycle.md)).
- **Limited per project.** A project may record `CRUMB_CONSENT_RATE_LIMIT` beacons a minute (default 1,200); the count is the project's own records of the last minute, so the limit costs one indexed query and no cache writes.
- **Repeats.** A beacon equal to the latest record of the same consent ID and config version, made within the last 24 hours (choices, services, mode, GPC flag, TC and AC string) is answered `204` and not stored again, so the runtime's retry after a lost answer leaves one record. Going back to an earlier choice is recorded. Read through the `consent_id` index.
- **Answers** `204` recorded (or a repeat of a recorded one), `404` unknown project or unpublished version, `422` not a valid beacon, `429` over the limit, every one with `Access-Control-Allow-Origin: *` so the runtime can read it.

A record holds the consent ID, project, config version, choices, the services accepted on their own (null when there are none), mode, region, GPC flag, TC string, Additional Consent string (on TCF projects with Google's ad tech providers), the time the server received it, the visitor's network, the browser family and, on a visitor's first answer during a banner experiment, the variant they answered (`a` or `b`, [0024](decisions/0024-banner-experiments.md)). The variant comes from the random consent ID and is exported and purged with the record, by the team's retention like everything else in it. The network is the address cut to `/24` for IPv4 and `/48` for IPv6 (`App\Support\IpNetwork`); the address itself is never stored. The browser family is one of Chrome, Edge, Firefox, Opera, Safari, Samsung Internet or Other (`App\Support\UserAgent::family`); the user agent string is never stored. Records are written past Eloquent and never changed: the model refuses updates and deletes.

A record is what a browser reported, as the server received it. It shows that a browser holding that consent ID sent that choice for that config version at that time; it does not show what the page ran, and a choice whose beacon never arrived (offline, blocked, refused) has no record. Records and their exports are received browser reports, not an observation of the visitor's page.

`(project_id, config_version)` joins `publications`, whose row holds the config and locale files that visitor was shown.

Behind a proxy or CDN, `TRUSTED_PROXIES` must name it (addresses or CIDRs, comma separated), or every record holds the proxy's network. It is read through `config/trustedproxy.php`, so it survives `php artisan config:cache`. Hosted crumb names the VPC, where the load balancer sits ([hosted](hosted.md)).

## Region lookup

`GET /api/consent/region` answers `{"region": "<region>"}` or `{"region": null}` with `Access-Control-Allow-Origin: *` and `Cache-Control: no-store`. The runtime calls it only for projects with region overrides and no CDN signal. The region is the ISO country code, or `US-<state>` in the United States (`US` when the database names no state). Groups such as `EEA` are the runtime's to resolve. The address is looked up and forgotten.

It reads DB-IP's free city database, IP to City Lite (CC BY 4.0, attribution in [NOTICE](../NOTICE)). The file is not in the repository:

```sh
php artisan geo:download                # this month's file, or last month's until it is out
php artisan geo:download --month=2026-11
```

The command writes `storage/app/geo/dbip-city-lite.mmdb` (`CRUMB_GEO_DATABASE`, about 130 MB), checks it with the reader before it replaces the old one, and keeps the old one when a download fails. Once the file exists, the scheduler fetches the new month on the 4th at 04:00. Without the file every lookup answers `null`, and the runtime asks the opt-in way.

## Retention and purge

Each team keeps records 36 months unless an owner or admin sets 1 to 120 months on the consent records page (`consent_settings`). `php artisan consent:purge` deletes records past their team's retention in batches of 5,000. The scheduler runs it daily at 03:00; on a shared host that is the cron line's `schedule:run`, nothing else to set up.

Records outlive their project and team ([0016](decisions/0016-consent-record-lifecycle.md)). Neither `consent_records` nor `consent_settings` has a foreign key, so deleting a project, a client or a team leaves both in place. The purge goes by the team ids the records carry, and a deleted team's settings row keeps its retention: its records go when that retention runs out, as if the team still existed. Once a deleted team's last record is gone, the purge deletes its settings row too. The project's publications go with the project, so a record of a deleted project no longer joins the config its visitor was shown.

The admin shows records of existing projects only. Records of a deleted project or team are reached through the operator's export:

```sh
php artisan consent:export                       # deleted teams with records left: id, count, first, last
php artisan consent:export <team-id> --output=records.csv [--from=YYYY-MM-DD] [--to=YYYY-MM-DD]
```

The CSV has the admin export's columns, oldest first, with no row limit. Where the project is gone, its column holds the project id. Without `--output` the CSV goes to standard output.

## Statistics

The dashboard and a project's statistics never count records while a page loads. They read `consent_daily_stats`, which holds counts per project, UTC day and dimension: `total`, `mode`, `region`, `browser` and `category`. A row holds the records, how many accepted everything they were asked, how many rejected everything, and how many came with a GPC signal; in the `category` dimension the second and third count that one category. A choice that is neither is a choice per category or per service. A category counts as accepted when all of it was; services accepted on their own are in the records and their exports, not in the statistics. Counts only: nothing in the table is in a record's consent ID, network or TC string ([0019](decisions/0019-consent-statistics-rollup.md)).

`php artisan consent:rollup` fills it. The scheduler runs it every five minutes; on a shared host that is the cron line's `schedule:run`. It keeps a cursor (`consent_rollup_cursor`): every record received before it is counted, none after it, and the cursor moves in the same transaction as the counts, so a record is added exactly once. The first run starts at the oldest record and works forward a day at a time, which is the backfill after an upgrade: about 20 s for a million records on MySQL. The command stays 60 seconds behind the clock (`--lag`), so a beacon that is still being written is not skipped.

```sh
php artisan consent:rollup             # count what arrived since the last run
php artisan consent:rollup --rebuild   # empty the statistics and count every record again
```

- Only records of existing projects are counted. A deleted project's statistics go with it; its records stay.
- `consent:purge` deletes a team's statistics up to and including the day its retention cutoff falls into.
- Days are UTC days, like the exports.
- Statistics are at most six minutes behind. The clock icon next to the period says how far they are counted, and open pages get the new numbers pushed after each run that added something.
- A year of statistics on a million records reads in 85 ms for a whole team and 21 ms for one project on MySQL ([evidence](../evidence/ux/dashboard.md)).

### Experiment results

A banner experiment's results are the one figure read from the records, since the rollup knows no variants (`experiments.results`, `App\Queries\Experiment\ResultsExperiment`). They cover one experiment over its whole run, the latest that started unless `experimentId` names an earlier one, and list every experiment that started so the admin can pick one: the records with a variant of the config versions that ran it, found by `(project_id, config_version, variant)`. The database groups them by variant and choices, so it returns one row per distinct answer, and the query counts per variant the answers, accept all, reject all and own choice by the rollup's rule, and per category how many answered and accepted it. A two-proportion z-test at 95 % compares accept all and each category's opt-in; until each variant has 100 answers the admin says "not enough data yet". The results are computed again whenever `consent:rollup` counts the project's new records, and when the experiment or a publication changes.

## Admin

- **Consent records** page: a project's latest records, newest first, 25 to a page, with the export's columns, narrowed by a range of UTC days, the outcome (accepted all, rejected all, chose per category, read off the choices like the statistics) and the region; its Export takes the same filters. Then look up a consent ID (every record under it, oldest first), export a client's records, set the team's retention. The list counts no total: a large project would pay for the count on every page, so it says whether an older page follows.
- **Dashboard**: choices over time split into accepted all, by category and rejected all, the opt-in rate against the period before, acceptance per category, regions, browsers and modes, the projects with the most choices, the projects that need someone and the latest publishes and scans. The agency sees every client; a client's person sees their own client's projects.
- **Consent** tab on a project: the same statistics for that project over 7, 30, 90 or 365 days, the results of its banner experiments (the latest first, earlier ones picked from a list), a year of choices per day, and the project's export. The **Experiment** section shows the results beside the experiment.
- Exports are CSV or PDF, oldest first, optionally for a range of UTC days, an outcome and a region (`GET /api/consent-records/export?format=csv|pdf&projectId=…|clientId=…&from=YYYY-MM-DD&to=YYYY-MM-DD&outcome=accepted|rejected|partial&region=DE|US-CA|none`). The labelled Export button offers both formats. A CSV carries up to 25,000 records, a PDF up to 1,000 (dompdf needs about 0.1 MB per record, and a shared host often allows 128 MB); a longer export says so (`X-Export-Truncated`) and the admin shows a warning.
- Abilities: `consent.view` for every role, `consent.manage` (retention) for owners and admins. A client's person sees and exports their own client's records only.
- Consent records never reach the AI layer.

## Checks

- `tests/Feature/Consent/`: the endpoint over HTTP, the schema agreement, the region lookup against a small database written by `tests/Support/TinyMmdb.php`, the download with faked responses, the purge and the rollup under a controlled clock, lookup, statistics, retention, exports and the cross-team and cross-client cases. All in `bin/gate`.
- `bun tests/e2e/dashboard.ts [--screenshots]` after `bun run build`: the dashboard and a project's statistics on the demo data, every figure compared with the database, for the agency and for a client's person.
- `bun tests/e2e/consent.ts [--screenshots]` after `bun run build`: a published project on the fixture shop in Chromium, the records the real runtime's beacons create, the lookup, the records list with a filter and its export, a client's person's list, the statistics after a rollup and both exports in the admin.
- `bun tests/load/consent.ts --endpoint <url>/api/consent --keys <key,…> --rate 50 --seconds 60` (or `--concurrency 16 --requests 5000`, or `--region`): a generated workload against a running install, with p50, p95 and p99.
