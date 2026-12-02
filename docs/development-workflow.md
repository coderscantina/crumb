# Development workflow

How work is taken, changed and handed back. Kit's own conventions (layers, generators, data paths, migrations, tenancy, definition of done) are in [kit conventions](kit/conventions.md); kit's other docs are in [docs/kit](kit/index.md).

## Begin an assignment

1. Read your milestone, its dependencies, and the decisions and contracts it links.
2. State the files you own, the interface you consume, the behavior you add and the check that proves it.
3. One task is one usable behavior, small enough to review in one pass.
4. Briefs are written for an agent that knows nothing of earlier conversations. If a brief needs context it doesn't carry, fix the brief.

## Roles and module ownership

| Role | Responsibility |
| --- | --- |
| Platform | The kit base, shared-host mode, tenancy, migrations, CI, deploys |
| Runtime | The banner runtime package, its size budget and accessibility |
| Control plane | Project editing, publishing, consent API, exports, portal |
| Scanner | The worker package, drivers, matching |
| Compliance | Consent semantics, legal text sources, TCF, locale review flow |

| Module | Owned paths | Owner | Interface and test surface |
| --- | --- | --- | --- |
| Contracts | `docs/contracts/`, `packages/runtime/src/contract.ts`, `packages/fixtures/` | Compliance | JSON Schemas, TS types, fixture validation |
| Kit base | `app/Services/Auth`, `app/Policies`, `config/`, `bin/`, `docker/` | Platform | `bin/gate`, tenancy tests |
| Database | `database/migrations` | Platform | `migrate:fresh --seed` on MySQL and SQLite |
| Runtime | `packages/runtime/` | Runtime | Vitest, Playwright against fixture sites, size budget |
| Control plane | `app/Actions/Projects`, `app/Queries`, `app/Mutations`, `resources/js/pages` | Control plane | PHP feature tests, Vitest |
| Publishing | `app/Actions/Publishing`, `app/Http/Controllers/Consent*` | Control plane | Published files validate against the schema |
| Scanner | `packages/scanner/`, `app/Actions/Scanning` | Scanner | Worker against fixture sites, signed result tests |
| TCF | `packages/runtime/src/tcf/`, `app/Actions/Tcf` | Compliance | IAB test vectors |
| Locales | `locales/`, `lang/` | Compliance | Every key present in all 27 locales |

Paths under `app/` follow kit's layout and are final once milestone 02 lands.

## Shared changes

- The published config schema and `contract.ts`: Compliance integrates. A change needs a schema version decision.
- Migrations: Platform integrates. every schema change is a new migration that only adds ([conventions](kit/conventions.md#migrations)).
- Design tokens (`resources/js/assets/css/app.css` and the runtime's token map): Runtime for the banner, Platform for the admin.
- Locale sources: Compliance. DE and EN legal texts change only with Mike's approval.

## Parallel work

One worktree and task branch per implementing subagent under `.claude/worktrees/`, one shared bun and composer cache outside the worktrees. Task branches merge into an integration branch per milestone. Worktrees are removed at closeout; no work exists only in a worktree. Mike merges the integration branch.

The local Redis is shared with other projects and with every worktree. crumb keeps to databases 6 and 7 and sets a worktree apart by key prefix, never by database number: `bin/worktree-redis env <tag>` prints the worktree's `.env` lines (the prefix `crumb-wt-<tag>-` for every key, Horizon's included, its own session cookie and Reverb scaling channel), and `bin/worktree-redis clean <tag>` deletes its keys at closeout. Never run `flushdb` or `flushall` against it: the main checkout, the other worktrees and other projects keep keys there.

## Decisions

Write a record in `docs/decisions/` when a choice affects several modules or a contract. Relaxing scope, targets, privacy rules or legal texts is Mike's decision; write the record as Proposed and add it to the open decisions.

## Testing

- Correctness: fixtures in `packages/fixtures/`: configs, fake sites with known services, expected scan results, TCF vectors.
- Capacity: a generated workload for consent beacons and scans, never real visitor data.
- Tests go through real interfaces: the published file in a real browser, the consent endpoint over HTTP, the worker against a fixture site.
- Time is controllable: re-ask waits, retention and scan schedules use an injected clock.
- Both deployment modes: the gate runs feature tests on SQLite and MySQL, and a shared-host smoke test without Redis.
- UI milestones close with a visual check: screenshots of the banner layouts in light and dark, at 360 and 1280 px wide, in `evidence/mNN/`.

## Completion report

- Behavior added and files changed.
- Interface changes, with the contract or schema version they touch.
- Checks run with their results, including failed and unavailable ones.
- Runtime size and request count before and after, when the runtime changed.
- Evidence locations.
- Remaining work and known gaps, added to the milestone index.
