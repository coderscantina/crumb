# Status

Updated 2026-11-28. Read by agents at the start of a thread; rewrite it before handing back.

## Branches

- `main` holds the kickoff.
- `integration` is the stacked branch for unmerged milestone work: milestones 01 to 08, each complete with evidence. Green on it: `bin/gate`, `bin/smoke-shared-host`, `bun run check` in `packages/fixtures`, `packages/runtime` and `packages/scanner`, and `bun tests/e2e/{publish,consent,locales,scan}.ts`. Waiting for Mike to merge it into `main`.
- `m01-contracts-and-fixtures` is fully contained in `integration`. Drop it once `integration` is merged.
- Task branches from `integration` while their children run: `m09-local` (the repo side of hosted crumb) and `m10-local` (security pass, target measurements, install guides). Each is merged into `integration` when it reports back.

## Uncommitted work

None.

## Running

None. Child agents work in their own worktrees.

## Waiting on Mike

- Merging `integration` into `main`.
- Creating the GitHub repo `coderscantina/crumb` and pushing: milestone 09 deploys from GitHub Actions through an OIDC role.
- A yes on the AWS changes milestone 09 needs on the coderscantina account: ECS service on `nb-clients01`, S3 and CloudFront for banner files, the scanner scheduled task, the OIDC deploy role (IAM). Nothing on AWS is touched until then.
- Legal review of the DE and EN texts and the DPA (who, budget), and the person check of the 22 translations.
- Product decisions in the [milestone index](milestones/README.md#open-decisions).

## Next

1. Merge `m09-local` and `m10-local` into `integration` when they report back.
2. Milestone 09 on AWS once Mike says yes; then milestone 10's release steps (`bin/release`, npm publish, GitHub release), which also need Mike.
