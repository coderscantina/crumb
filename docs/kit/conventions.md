# Conventions

The rules for the Laravel and Vue app, carried over from kit's `CLAUDE.md` and `AGENTS.md` when crumb copied kit at `b144d0c`. Each contract also lives in a project skill that loads when the work touches it: `reactive-layer`, `list-surfaces`, `ai-actions`, `notifications`, `presence`, `records`, `machine-access`, `runtime-debugging` (in `.claude/skills/`).

## Where things go

One folder per layer, a domain subfolder inside the layers that need one. There is no `app/Features`; do not reintroduce it.

```
app/Actions/<Domain>/    plain classes that do one thing (CreateUser, AcceptInvite)
app/Ai/Actions/          streamed AI actions
app/Data/                every laravel-data class, args classes included
app/Http/                controllers, form requests, filters, middleware
app/Listeners/           event listeners, wired in a service provider
app/Mcp/                 the MCP server and its three tools
app/Models/              every model, on the App\Models\Model base
app/Models/Concerns/     Auditable, HasAttachments and BelongsToTeam, the opt-in model traits
app/Mutations/<Domain>/  reactive mutations
app/Notifications/       notifications; #[NotificationType] makes one configurable
app/Policies/            ResourcePolicy and the concrete policies
app/Queries/<Domain>/    reactive queries
app/Services/<Domain>/   the stateful pieces (Ai, Auth, Account)
app/Support/             FeatureGate, RuntimeConfigPayload, Ambient, Export
database/                migrations, factories, seeders
tests/Feature/<Domain>/  the PHP feature tests for that domain
resources/js/lib/        shared frontend constants; never a composable module
```

Nothing registers anything. `App\Models\Post` finds `App\Policies\PostPolicy` and `Database\Factories\PostFactory` by name, migrations are read from `database/migrations`, and queries and mutations are discovered from `app/Queries` and `app/Mutations` through their attributes. `config/reactive.php` `discovery` is the one place that says where to look.

## Which data path a change belongs on

**Most of what is shipped is REST.** Auth, account, the people export, invites, saved views, notification settings and the AI assistant are controller, FormRequest, action class and laravel-data, called from `resources/js/api/resources/*`.

**The reactive layer is what the generators produce, and what notifications run on.** The inbox and the people list are the shipped examples; [adding a feature](adding-a-feature.md) is the walkthrough.

Pick by surface, not by taste: a new list or detail view that wants live updates goes reactive; something the browser posts a form to, uploads a file to, or gets redirected back to (downloads, SSE) stays REST. A reactive query is called by the client directly, never through a controller.

## Generate, then edit

Every query, mutation, filter, endpoint and AI action starts from a generator, which writes the class, its test and the wiring. The generated code passes `bin/gate` as written; `php artisan <command> --help` has the options.

| Command                                                              | Writes                                                                                                |
| -------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------- |
| `make:feature Post --fields="title:string body:text?" [--versioned]` | model, migration, factory, policy, data class, list query, page, tests, abilities, route, nav, labels |
| `make:query posts.<name>`                                            | a query and its test                                                                                  |
| `make:mutation posts.create`                                         | a mutation, its args and its test                                                                     |
| `make:mutation posts.update --versioned`                             | the edit path: version lock, 409 test, a `useReactiveForm` dialog                                     |
| `make:filter Post`                                                   | the list filter with its sort allow list and whitelist                                                |
| `make:endpoint posts.import`                                         | REST: controller, FormRequest, action, route, `api` resource method, test                             |
| `make:ai-action posts.summarize`                                     | an AI action, its args and its test                                                                   |

The feature's create migration is the one place a column is declared: the later generators read the fields from it. Add a column there, then generate.

A generated feature belongs to a team: its model uses `BelongsToTeam`, its migration carries `team_id`, and its tests include the cross-team case. See [team tenancy](#team-tenancy).

## The loop

- `bin/gate --changed` while working: one line per check, the output of the one that failed, the generator round trip only when its inputs moved.
- `bin/gate` once before calling the work done.
- `bin/dev start` runs the stack on the host and returns when it answers; `/dev/login/<owner|admin|member>` signs in as a seeded account. `bin/dev stop` stops what it started.
- Claude Code runs the project hooks once you copy `.claude/settings.example.json` to `.claude/settings.local.json`, which git ignores. They format every file you write and rerun `types:generate` after a change to a data class, query, mutation or AI action.
- Without the hooks: run `php artisan types:generate` after changing a data class, query, mutation or AI action, and commit `resources/js/types/generated.d.ts` with the change; CI fails on a stale one. Format what you write with `vendor/bin/pint <file>` for PHP and `bunx oxfmt <file>` for the frontend. Leave `generated.d.ts` and `auto-imports.d.ts` to their generators.

## Frontend rules

Colour is a token from `resources/js/assets/css/app.css`, never a palette shade. Pick the rung by nesting: `bg-sidebar` for the frame, `bg-surface` for the canvas, `bg-card` for a boxed block, `bg-popover` for anything floating. [Design tokens](design-tokens.md) has the ladder, the fills and the contrast rules.

Everything modal dims the page with `overlayClass` from `~/components/ui/overlay`, never its own scrim string.

A field that carries a button, an icon or a unit composes `InputGroup`; `InputField` is already built that way, so `actions` and the `prepend` and `append` slots reserve space instead of floating over the text.

Data reaches the client through three doors: an `api` resource in `resources/js/api/resources/` for REST, `~/lib/reactive` for the reactive layer, `useAiStream` for AI. A lint rule rejects a bare `fetch`.

Composables are imported explicitly. Only `vue` and `vue-router` APIs are auto-imported; a directory auto-import silently drops a composable that imports a sibling, and typecheck, lint and tests all stay green while the app renders blank.

## Migrations

Hosted crumb has run the first migrations since 2026-12-01, so they are frozen: the framework's three and `create_app_tables`. Every schema change is a new migration, `php artisan make:migration add_<what>`, with a nullable column or a default. It only adds, because a deploy runs it while the release before still serves, and a rollback keeps it. Dropping or renaming a column takes two releases: one that stops using it, one that removes it. A generated feature gets its own `create_<table>_table`. Never edit a migration that is on `main`.

## Team tenancy

Every model below a team carries `team_id` and uses `App\Models\Concerns\BelongsToTeam` ([0003](../decisions/0003-tenancy.md)). The trait adds a global scope, so a query only ever sees the current team's rows, and it fills `team_id` on create. `make:feature` writes both, and a cross-team test.

- The current team is `App\Support\CurrentTeam`. In a request it is the signed-in user's `current_team_id` while a membership in it exists, otherwise their oldest membership. A queued job runs in the team that dispatched it (the team id rides in the job payload), and a reactive recompute in the team its computation was made in.
- Without a current team (a console command, a scheduled prune) a `BelongsToTeam` query returns no rows, never every team's. Code that genuinely works across teams says so: `Model::query()->withoutTeamScope()`, or `app(CurrentTeam::class)->run($team, fn () => ...)` to act as one team.
- A raw `DB::table()` query skips the global scope. Where one reads team data (the people list's union), it states `team_id` itself.
- Another team's row is a 404 at the route binding, so an id cannot be probed. `{user}` binds members of the current team only; the token-gated invite pages bind `{publicInvite}` across teams.
- Abilities are checked against a team: `AuthorizationService::can($user, 'ability', $team)`. Left out, the scope is the current team; `ResourcePolicy` passes the row's own team. A person's role is per team (`memberships.role_id`), and `$user->role` is the role in the current team. `is_root` holds every ability in every team, but still needs a membership to have a current team.
- The reactive layer partitions computations by team (`Kit\Reactive\Contracts\Partition`), so the same query with the same args in two teams is two computations. Presence rosters are `presence.<team>.<resource>`.
- Every query, mutation and endpoint that reads or writes team data has a cross-team test: a user of team A gets nothing of team B and cannot change it. `tests/Feature/Teams/CrossTeamTest.php` covers what kit ships.

Users, sessions, tokens, notification settings and the inbox belong to a person, not a team, and stay unscoped. Roles are shared definitions; the assignment is what is per team.

## Definition of done

`bin/gate` green locally, with its last line saying so. One test per query, per mutation and per endpoint; the generators write them, keep them meaningful. Tests use `#[Test]` attributes; PHPUnit 13 ignores a `@test` docblock silently, and `tests/Architecture/NoDocblockTestAnnotationsTest.php` catches one.

`bin/gate` ends on `bin/generators-roundtrip`, which scaffolds a throwaway `Fixture` feature with every field type and every generator, and checks it passes everything. Any change to the generators, the stubs, or where files go has to keep that green.

`bin/release` cuts a release from `main`; [release procedure](release.md) has the steps and the rollback.

## Accepted trade-offs

Decisions reviewers keep re-filing. They are deliberate.

**Table-level invalidation over-notifies.** Without a declared `reads()`, any write to a table wakes every subscription that read it. The recompute almost always hashes to the same result and pushes nothing, so the cost is CPU on the `reactive` queue, not traffic or flicker. Predicate inference from the query builder is on the backlog; declaring `reads()` is the fix today.

**Non-Eloquent writes are invisible.** Invalidation rides on model events, so `DB::table()->update()`, raw SQL and mass `Model::query()->update()` never reach the buffer and subscribers keep a stale result until the TTL. A PHPStan rule flags them inside `Mutations/`, and bulk writes use `withoutReactiveEvents()` plus an explicit `Invalidate::table(...)`. CDC from the binlog is the real fix and is out of scope.

**`config/reactive.php` duplicates the package's own config.** The published copy is what the app reads; the file in `packages/reactive/config/` is the package default. They are kept in sync by hand.
