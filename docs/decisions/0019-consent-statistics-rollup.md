# 0019: Consent statistics are a daily rollup that follows its project and the retention

Status: Adopted by Mike on 2026-11-30, as built ([0025](0025-internal-beta.md))

## Problem

The dashboard and a project's statistics count consent records. Counting them when the page opens took 2.2 s for 365 days on a million records ([evidence](../../evidence/m05-consent-records.md)) and grows with every record. Records outlive their project and team ([0016](0016-consent-record-lifecycle.md)) and are deleted when their team's retention runs out, so a stored count needs a rule for both.

## Constraints

- Shared-host mode: cron and `schedule:run`, no Redis, no daemon.
- MySQL, MariaDB and SQLite with the same code.
- The statistics hold nothing a record does not hold.

## Choice

- `consent_daily_stats` holds counts per project, UTC day and dimension: the total, the mode, the region, the browser family and each category. Every row counts records, how many accepted everything, how many rejected everything, and how many came with a GPC signal. No consent ID, network, TC string or timestamp finer than the day.
- `consent:rollup` runs every five minutes. It moves a cursor over the records by the time they were received and adds each record once, in the transaction that moves the cursor. The first run starts at the oldest record, so the backfill is the same code. It stays 60 seconds behind the clock.
- A deleted project's statistics go with the project (a foreign key with cascade). Its records stay as proof, as 0016 says, and the admin shows records of existing projects only, so there is no place such statistics would appear.
- The nightly purge deletes a team's statistics up to and including the day its retention cutoff falls into. The statistics never hold a day whose records are partly gone.
- `consent:rollup --rebuild` empties the statistics and counts every record of an existing project again.

## Rejected alternatives

- Counting from the records with a cache: the first load after every expiry is slow, and the cost grows with the records.
- A full cube (project, day, mode, region, browser, GPC, choices): on a low-traffic project it has almost as many rows as there are records.
- Counting inside the consent endpoint: one more write per beacon on the path every visitor choice takes, and a lock all beacons of a project share.
- Recomputing whole days on every run: simple, but each run reads the whole of today's records again.
- Keeping statistics of deleted projects: they could not be shown per client once the project and its client link are gone.

## Consequences

- `consent_records` gets an index on `created_at`: one more index entry per beacon.
- Statistics are up to five minutes behind, plus the 60 seconds. The dashboard says how far they are counted.
- A year of statistics on a million records reads in 85 ms for a team and 21 ms for a project on MySQL ([evidence](../../evidence/ux/dashboard.md)).
- The category counts go by category key. A key reused for a different purpose keeps its old counts.

## Affected contracts

None. [Consent records](../consent-records.md#statistics) describes the tables and the command.
