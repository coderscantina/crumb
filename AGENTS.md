# crumb agent guide

crumb is an open source cookie consent platform for agencies. One install runs banners, cookie scans and consent records for many clients and sites. It replaces hosted CMPs like Cookiebot and CookieYes for agencies that want to self-host on cheap PHP hosting, Docker, or the free hosted instance on AWS.

## Start here

Read [docs/README.md](docs/README.md) and follow its reading order. The technical briefing owns scope, the milestone index owns sequence and status, and the development workflow owns how you take, change and hand back work. Read [docs/STATUS.md](docs/STATUS.md) before starting.

## Rules that apply to every task

- Work from an assigned milestone or brief. Before editing, state the files you own, the interface you consume, the behavior you add and the check that proves it.
- Stay inside your file ownership. Changes to shared files (the published config schema, `create_app_tables`, design tokens, locale sources, `packages/runtime/src/contract.ts`) go to their owner as a request.
- Regenerate generated files with their generator (`php artisan types:generate` once milestone 02 lands the app). Never edit them by hand.
- Scope changes, relaxed targets, legal texts and anything touching privacy, consent records or secrets go to Mike. Routine choices inside the contract are yours.
- The banner runtime runs on client sites. Every byte and every request it adds needs a reason in the completion report.
- A subagent in its own worktree commits its checked task to its task branch. Everything else waits until Mike asks for a commit.
- Hand back with the [completion report](docs/development-workflow.md#completion-report).

## Checks

Once milestone 02 scaffolds the app and milestone 03 the runtime package, run the checks for the paths you changed:

- App: `bin/gate --changed` while working, `bin/gate` before handing back (inherited from kit).
- Contracts and fixtures: `bun run check` in `packages/fixtures` (typecheck, schema validation of every fixture, the fixture site scan). `bun sources/checkout.ts` checks out and verifies the pinned sources in `.sources/`.
- Runtime and scanner: the bun scripts the packages add (typecheck, lint, test, size budget). Named here once they exist.

Documentation names a command only after the code adds it.

## Demo

Filled in once the app runs: build command, data source, ports, logins. The `demo` skill reads this section.

## Gotchas

- `packages/runtime/src/contract.ts` is generated from `docs/contracts/schema.v1.json`. Change the schema, then run `bun run types` in `packages/fixtures`.
- Fixture sites run on `*.localhost` hosts, which Chromium resolves to loopback by itself. Fixture URLs carry no port; the fixture server adds its own.
- Chromium caps cookie lifetimes at 400 days. Expected scan results list what the browser stores, not what a tag asks for.

## Writing

Plain words, sentence case headings, straight quotes, no em dashes. Gitmoji commits with a lowercase plain-language subject, for example `✨ block iframes until their category is accepted`.
