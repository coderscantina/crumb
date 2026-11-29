# Consent records

How a visitor's choice becomes proof a client can hand over, how long it is kept, and the region lookup. The wire formats are in the [consent model](contracts/consent-model.md#consent-beacon); this page is the control plane's side.

## The beacon route

`POST /api/consent` (`routes/consent.php`, `App\Http\Controllers\Consent\BeaconController`, `App\Actions\Consent\RecordConsent`). The runtime sends it with `navigator.sendBeacon` after each choice, a `text/plain` JSON body, so there is no CORS preflight.

- **Stateless.** The route file is loaded outside the `web` group: no session starts, no cookie is read or set, nothing authenticates. Only the global middleware runs.
- **Checked.** The body must be a `$defs/Beacon` (checked by hand, kept in step with the schema by `BeaconShapeTest`), at most 16 KB, for a config version of the project that was published, with choices only for that version's non-necessary categories.
- **Limited per project.** A project may record `CRUMB_CONSENT_RATE_LIMIT` beacons a minute (default 1,200); the count is the project's own records of the last minute, so the limit costs one indexed query and no cache writes.
- **Answers** `204` recorded, `404` unknown project or unpublished version, `422` not a valid beacon, `429` over the limit. The browser ignores the answer.

A record holds the consent ID, project, config version, choices, mode, region, GPC flag, TC string, the experiment variant of a first answer during a banner experiment ([0017](decisions/0017-banner-experiments.md)), the time the server received it, the visitor's network and the browser family. The network is the address cut to `/24` for IPv4 and `/48` for IPv6 (`App\Support\IpNetwork`); the address itself is never stored. The browser family is one of Chrome, Edge, Firefox, Opera, Safari, Samsung Internet or Other (`App\Support\UserAgent::family`); the user agent string is never stored. Records are written past Eloquent and never changed: the model refuses updates and deletes.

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

## Admin

- **Consent records** page: look up a consent ID (every record under it, oldest first), export a client's records, set the team's retention.
- **Consent** tab on a project: accept and reject counts per category over 7, 30, 90 or 365 days, the results of the latest banner experiment, and the project's export.
- **Experiment** tab on a project: variant b, start, stop and apply. Results count the first answers (records with a `variant`) of the publications that ran the experiment (`publications.experiment_id`), per variant: answers, accept all, reject all, own choice and opt-in per category. A difference is called significant by a two-proportion z-test at 95 % once each variant has 100 answers. Visitors who leave without choosing send nothing, so there is no shown count. The scanner aborts the beacon, so its accept-all pass never counts.
- Exports are CSV or PDF, oldest first, optionally for a range of UTC days (`GET /api/consent-records/export?format=csv|pdf&projectId=…|clientId=…&from=YYYY-MM-DD&to=YYYY-MM-DD`). A CSV carries up to 25,000 records, a PDF up to 1,000 (dompdf needs about 0.1 MB per record, and a shared host often allows 128 MB); a longer export says so (`X-Export-Truncated`) and the admin shows a warning.
- Abilities: `consent.view` for every role, `consent.manage` (retention) for owners and admins. A client's person sees and exports their own client's records only.
- Consent records never reach the AI layer.

## Checks

- `tests/Feature/Consent/`: the endpoint over HTTP, the schema agreement, the region lookup against a small database written by `tests/Support/TinyMmdb.php`, the download with faked responses, the purge under a controlled clock, lookup, stats, retention, exports and the cross-team and cross-client cases. All in `bin/gate`.
- `bun tests/e2e/consent.ts [--screenshots]` after `bun run build`: a published project on the fixture shop in Chromium, the records the real runtime's beacons create, the lookup, the stats and both exports in the admin.
- `bun tests/load/consent.ts --endpoint <url>/api/consent --keys <key,…> --rate 50 --seconds 60` (or `--concurrency 16 --requests 5000`, or `--region`): a generated workload against a running install, with p50, p95 and p99.
