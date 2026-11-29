# Status

Updated 2026-11-29. Read by agents at the start of a thread; rewrite it before handing back.

## Branches

- `main` holds the kickoff.
- `integration` holds every milestone built so far: 01 to 08 complete with evidence, the repo side of 09 (infra code, deploy workflow, hosted signup, not deployed), and the local part of 10 (end-to-end run, targets, security pass, audits, install guides). Green on it: `bin/gate` (PHPUnit on SQLite), `bin/smoke-shared-host`, `bun run check` in `packages/fixtures`, `packages/runtime` and `packages/scanner`, `bun tests/e2e/{publish,consent,locales,scan,hosted,release}.ts`, `deploy/aws/check`. Waiting for Mike to merge it into `main`.
- `m01-contracts-and-fixtures` is fully contained in `integration`. Drop it once `integration` is merged.

## Uncommitted work

- `t3/polish-navigation-integrations` (worktree): team / client / project switcher in the top bar, service logos, full width content. Checked with `bin/gate --changed`, not committed. Waiting for Mike to look and say commit.

## Running

None.

## Waiting on Mike

- Merging `integration` into `main`. Recommended: merge.
- Creating the GitHub repo `coderscantina/crumb`, pushing, and the repo variable `AWS_DEPLOY_ROLE_ARN`.
- A yes on the AWS and IAM changes of milestone 09, in the order of the apply checklist in [evidence/m09-hosted-deploy.md](../evidence/m09-hosted-deploy.md). Nothing on AWS is touched until then.
- The release steps of milestone 10: `bin/release`, npm publish of `@crumb-consent/runtime`, GitHub release notes, image push.
- Legal review of the DE and EN texts, the TCF labels and the DPA (who, budget), and a person checking the 22 translations.
- Product decisions in the [milestone index](milestones/README.md#open-decisions), including five privacy questions from 05 and four TCF semantics from 07.

## Next

1. After the merge and the GitHub repo: the first CI run, which also runs the MySQL and shared-host jobs for real.
2. Milestone 09 on AWS once Mike says yes, then its acceptance criteria; then milestone 10's release steps.
3. Follow-ups in the milestone index's known gaps, for example the per-network rate limit if Mike adopts it and the Reject guardrail on the server side.
