# Milestone 02: Kit foundation, shared-host mode and team tenancy

## Outcome

The repo holds a clean copy of kit that runs in both modes: full (Docker, Redis) and shared host (PHP-FPM, database cache and queue, cron). Team tenancy isolates all data, and unused kit features are gone.

## Dependencies and ownership

Requires 01 for the repo layout. Platform owns the kit base, `database/migrations`, `bin/`, `docker/`, `.github/workflows/`.

## Work

1. Copy kit at the pinned revision without history; move its CLAUDE.md conventions into `docs/` and AGENTS.md checks.
2. Remove social login, web push, PhpSpreadsheet and the impersonation UI, with their tests and docs.
3. Add shared-host mode: database cache and queue, reactive registry on the database, polling without Reverb, no Octane. One env switch selects the mode.
4. Add team tenancy: `team_id` scoping, `can()` with a scope argument, a global scope, cross-team tests ([0003](../decisions/0003-tenancy.md)).
5. Run the gate on SQLite and MySQL, plus a shared-host smoke job without Redis, in GitHub Actions.
6. Rename the app, assets and favicon to crumb using `brand/`.

## Acceptance criteria

- `bin/gate` is green with the stripped features gone.
- The app boots and passes the smoke test with no Redis, no Octane and only cron for background work.
- A user in team A cannot read or change anything in team B, proven by tests on every shipped query, mutation and endpoint.

## Evidence and handoff

Report in `evidence/m02-kit-foundation.md`. Consumed by 04 to 09.
