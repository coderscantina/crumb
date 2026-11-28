# Status

Updated 2026-11-28. Read by agents at the start of a thread; rewrite it before handing back.

## Branches

- `main` holds the kickoff.
- `integration` is the stacked branch for unmerged milestone work: milestones 01, 02 and 03, each complete with evidence. `bin/gate`, `bin/smoke-shared-host`, and `bun run check` in `packages/fixtures` and `packages/runtime` are green on it. Later waves branch from here and merge back. Waiting for Mike to merge it into `main`.
- `m01-contracts-and-fixtures` is fully contained in `integration`. Drop it once `integration` is merged.

## Uncommitted work

None.

## Running

None.

## Waiting on Mike

- Merging `integration` into `main`. Recommended: merge; waves keep stacking on `integration` until then.
- Creating the public repo `coderscantina/crumb` on GitHub and pushing. Recommended before milestone 09, which deploys from GitHub Actions.
- Eight product decisions in the [milestone index](milestones/README.md#open-decisions).

## Next

1. Wave 3: 04 [control plane and publishing](milestones/04-control-plane.md), branched from `integration`.
2. Wave 4 after 04: 05, 06, 07, 08 in parallel.
