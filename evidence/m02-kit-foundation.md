# Milestone 02 evidence: kit foundation, shared-host mode and team tenancy

Run on 2026-11-28 on branch `m02-kit-foundation`, based on `99e542c` (milestone 01). Source: kit at `b144d0cc9be0704faf0f564494f33c10c079d914`, checked out and verified by `bun sources/checkout.ts`. The commit that holds this report contains the code it describes.

Machine: Apple M1 Pro (arm64), macOS 27.2.1. Versions: PHP 8.5.13 (CLI), Composer 2.11.3, bun 1.4.5, MySQL 26.10.0 (Homebrew `mysqld`, a private instance on 127.0.0.1:33061 with its data in a temp directory, stopped afterwards), Redis 8.12.0 (a private instance on 127.0.0.1:6380, stopped afterwards), Playwright 1.65.1 with Chromium for the screenshots, actionlint for the workflows. Docker was not running, so no container was used.

## What exists

- Kit copied without history as its own commit (`c7170f9`); crumb's README, LICENSE, CHANGELOG, AGENTS.md, CLAUDE.md, community files, `.editorconfig` and `docs/` won the collisions. Kit's docs are in `docs/kit/` with the vitepress root moved, and kit's `CLAUDE.md` and `AGENTS.md` rules are in [docs/kit/conventions.md](../docs/kit/conventions.md) and the AGENTS.md checks and gotchas.
- Social login, web push, PhpSpreadsheet and impersonation removed with their packages, routes, tables, flags, frontend, tests and docs. Notifications escalate mail then SMS; exports are CSV and PDF.
- `CRUMB_MODE=shared|full` ([docs/shared-host.md](../docs/shared-host.md)): database cache, sessions, queue and reactive registry (a new `DatabaseRegistry` in `packages/reactive`), no broadcaster so the client polls, and `schedule:run` drains the queue. `kit:doctor` and `config:validate` know the mode.
- Team tenancy ([decision 0003](../docs/decisions/0003-tenancy.md), [conventions](../docs/kit/conventions.md#team-tenancy)): `Team`, `Membership` with a role per team, `BelongsToTeam` with a fail-closed global scope on invites, saved views, audit entries, attachments, webhook endpoints and deliveries, `can($user, $ability, $team)`, team-partitioned reactive computations, per-team presence rosters, the team id carried by queued jobs, a team switch endpoint and menu entry, team-scoped generator stubs.
- `.github/workflows/tests.yml` gains `PHPUnit (MySQL)` and `Shared-host smoke`; `bin/smoke-shared-host` is the smoke test.
- The app is named crumb, with the PWA icons, apple-touch icon, favicon and sidebar mark rendered from `brand/`.

## Acceptance criteria

### `bin/gate` is green with the stripped features gone

```
$ bin/gate
✓ oxlint 1s
✓ pint 1s
✓ oxfmt 0s
✓ phpstan 1s
✓ typecheck 6s
✓ vitest 5s
✓ phpunit 12s
✓ types 1s
✓ generators 15s
✓ gate green, except tests/Reactive: not run, REACTIVE_TEST_DB is unset. CI runs it against MySQL and Redis.
```

PHPUnit: 307 tests, 1681 assertions on SQLite. Vitest: 164 tests. The same PHP suite on MySQL:

```
$ DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=33061 DB_DATABASE=crumb_test DB_USERNAME=root DB_PASSWORD= php artisan test
Tests:    307 passed (1681 assertions)
```

The first MySQL run failed four kit tests that compared JSON columns by key order or by text, which MySQL's JSON type does not keep; they now compare values. Kit's own MySQL and Redis suite also passes:

```
$ REACTIVE_TEST_DB=crumb_reactive REACTIVE_TEST_DB_PORT=33061 REACTIVE_TEST_REDIS_PORT=6380 … vendor/bin/phpunit --testsuite=reactive --fail-on-skipped
OK (11 tests, 81 assertions)
```

`git grep -i 'socialite\|webpush\|phpspreadsheet\|impersonat'` over `app config routes resources/js tests database composer.json package.json` finds nothing; `composer remove` dropped 16 packages.

### The app boots and passes the smoke test with no Redis, no Octane and only cron

```
$ bin/smoke-shared-host
✓ shared mode: database cache, queue, sessions and registry, no broadcaster
✓ kit:doctor passes without Redis, Horizon or a worker
✓ plain PHP serves /up on port 8765
✓ the SPA shell boots with realtime off, so the client polls
✓ the first account signs up as owner of its own team
✓ a reactive query and a mutation run on the database registry
✓ the security alert waits in the database queue (2 job(s))
✓ one schedule:run drained the queue and sent the mail
✓ nothing tried to reach Redis

✓ shared-host smoke green
```

Run three ways: in the worktree on SQLite, in the worktree on MySQL (`SMOKE_DB_*`), and the way the CI job runs it, on a `git archive` export of HEAD with `composer install --no-dev --optimize-autoloader`, `bun install --frozen-lockfile` and `bun run build`, against MySQL. Redis points at port 1, so any use of it fails the request or the job; the log is checked for `redis`, `predis` and `Connection refused`. The server is PHP's built-in server with the router `artisan serve` uses: one PHP process per request, no Octane.

The smoke found two bugs, both fixed in this branch: the scheduler passed `--stop-when-empty=1` to `queue:work`, which refuses it, and full mode defaulted to the Reverb broadcaster without a key, which broke `package:discover` on a fresh install.

### A user in team A cannot read or change anything in team B

`tests/Feature/Teams/CrossTeamTest.php`, 13 tests, green on SQLite and MySQL. Alice owns team A with every ability there; team B has its own owner, an invite, a webhook endpoint with deliveries, a record with history and a file, a saved view, and a person who is in both teams.

| Surface | What is tried from team A | Result |
| --- | --- | --- |
| `GET /api/users`, `people.list`, `GET /api/people/export` | list people and invites | only team A |
| `PATCH /api/users/{id}/role`, `DELETE /api/users/{id}`, `GET /api/users/{id}/avatar` | a person only in B | 404, B unchanged |
| the same, on a person in both teams | change role, remove | only the A membership changes |
| `GET /api/invites`, `POST /api/invites/{id}/resend`, `DELETE /api/invites/{id}`, `POST /api/invites` | B's invite | not listed, 404, 404; a new invite lands in A |
| `webhooks.list`, `webhooks.deliveries` | B's endpoint | empty |
| `webhooks.update`, `.rotateSecret`, `.test`, `.delete`, `.create` | B's endpoint | 404, no ping sent, B unchanged; a new endpoint lands in A |
| record change fan-out | a change in A | delivered to A's endpoints only |
| `audit.history`, `attachments.list` | B's record | empty |
| `GET`/`DELETE /api/attachments/{id}`, `/thumbnail`, `POST /api/attachments` | B's file and record | 404, 404, 404, 403 (as for any unknown id) |
| `audit.history` on a person only in B | read their history | 403 |
| `GET`/`PATCH`/`DELETE /api/account/views` | the same person's view saved in B | not listed, 404, 404 |
| `notifications.list`, `.summary`, `.markSeen`, `.archive`, `.restore` | B's owner's inbox | 403, nothing changes |
| reactive subscriptions | the same query in A and B | two computations; a write in A pushes to A only |
| queued job | `DeliverWebhook` dispatched in B, run by a worker with no team | finds its delivery in B |
| MCP `run_query` with an access token | `webhooks.list` | team A only |
| no current team | a team query, a new team row | no rows; the insert is refused |

Also: `SwitchTeamEndpointTest` (switching to a team the user is not in is a 404), `PresenceChannelTest` (another team's roster is refused whatever the role at home), `AuthorizationServiceTest` (a role in one team grants nothing in another), and the generator round trip, whose generated feature now carries the team scope and passes its own cross-team tests.

## Other checks

- `bun run check` in `packages/fixtures` passes under the new root workspace (26 fixtures, the three fixture sites). `bun install` also works with a stand-in `packages/runtime/package.json` and without one.
- `actionlint .github/workflows/*.yml` passes.
- Screenshots of the renamed app and the team switcher, light and dark at 1280 px and the login at 360 px, are in [evidence/m02](m02/). Switching from "Dev team" to a second team in the browser opened the app in the second team.

## Not verified

- GitHub Actions did not run: there is no remote. The jobs' steps were run locally instead, on MySQL 26.10 rather than the 8.4 service image CI uses, and MariaDB was not tried.
- PHP-FPM itself was not run; PHP's built-in server stands in for it. No real shared host (all-inkl) was tried, and cron was simulated by calling `schedule:run` once.
- The `Image builds` job and the full-mode Docker stack (`bin/dev up`, Octane, Horizon, Reverb) were not run: Docker was not running. `bin/dev start` was not run either.
- The polling client was checked through the runtime config (`realtime: false`, `echo: null`), not by watching a second browser pick up a change.
- The kit docs site (`bun run docs:build`) was not built after moving it to `docs/kit`.
