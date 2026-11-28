# 0002: Build on a clean copy of kit, with a shared-host mode

Status: Adopted by Mike on 2026-11-28

## Problem

crumb needs auth, roles, invites, i18n, an app shell and generators, which kit has. Kit requires PHP 8.5, Redis, Horizon and Octane, which shared PHP hosts like all-inkl don't offer.

## Constraints

- Self-hosters on shared hosting are a target ([technical briefing](../technical-briefing.md#architecture)).
- Hosted crumb runs the full kit stack ([0010](0010-hosted-on-aws-ecs.md)).
- Kit changes stay in this repo, not upstream.

## Choice

Copy kit at the pinned revision without history. In this repo, add a shared-host mode: database cache, database queue drained by `schedule:run` from cron, the reactive registry on the database, polling instead of Reverb, PHP-FPM instead of Octane. Strip social login, web push, PhpSpreadsheet and the impersonation UI. Keep the AI layer, i18n and dompdf. Support MySQL or MariaDB and SQLite.

## Rejected alternatives

- Plain Laravel without kit: keeps shared hosting simple, loses kit's auth, roles, generators and shell.
- Kit control plane on a VPS only: drops the shared-host target.
- Keep kit as a git remote for upstream merges: Mike chose a clean copy; kit fixes get ported by hand.
- Add Postgres: more CI surface without a user asking for it.

## Consequences

- Milestone 02 does this before any product feature.
- The gate runs both modes so shared-host mode doesn't rot.
- Kit fixes are ported by hand. Kit-level changes in crumb stay in separate commits.

## Affected contracts

[Technical briefing: process model](../technical-briefing.md#architecture)
