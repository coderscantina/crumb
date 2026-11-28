# Status

Updated 2026-11-28. Read by agents at the start of a thread; rewrite it before handing back.

## Branches

- `main` holds the kickoff.
- `m01-contracts-and-fixtures` holds milestone 01, complete: the schema, generated contract types, fixtures, fixture sites and server, the sources checkout script and NOTICE. `bun run check` in `packages/fixtures` and `bun sources/checkout.ts` pass. Waiting for Mike to merge into `main`, which starts wave 2.

## Uncommitted work

None.

## Running

None.

## Waiting on Mike

- Merging `m01-contracts-and-fixtures` into `main`. Recommended: merge, then start wave 2.
- Creating the public repo `coderscantina/crumb` on GitHub and pushing `main`. Recommended: do it before wave 2, so CI exists when 02 adds workflows.
- Five product decisions in the [milestone index](milestones/README.md#open-decisions).

## Next

1. Wave 2, in parallel: 02 [kit foundation](milestones/02-kit-foundation.md) and 03 [runtime](milestones/03-runtime.md). 03 builds against [packages/fixtures](../packages/fixtures/README.md) and passes its own `publish` to the fixture server. 02 should add `packages/*` as bun workspaces when it copies kit's root `package.json`.
