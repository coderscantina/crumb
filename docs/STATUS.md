# Status

Updated 2026-11-28. Read by agents at the start of a thread; rewrite it before handing back.

## Branches

- `main` holds the kickoff.
- `integration` holds every milestone built so far: 01 to 08 complete with evidence, the repo side of 09 (infra code, deploy workflow, hosted signup, not deployed), and the local part of 10 (end-to-end run, targets, security pass, audits, install guides). Green on it: `bin/gate` (PHPUnit on SQLite), `bin/smoke-shared-host`, `bun run check` in `packages/fixtures`, `packages/runtime` and `packages/scanner`, `bun tests/e2e/{publish,consent,locales,scan,hosted,release}.ts`, `deploy/aws/check`. Waiting for Mike to merge it into `main`.
- `m01-contracts-and-fixtures` is fully contained in `integration`. Drop it once `integration` is merged.
- `rw-shared-host` (from `integration` at `ada21ce`): decision 0014 built. `bin/package-shared-host` and the release zip (25.7 MB, TypeScript transformer moved to `require-dev`), the web installer in `installer/`, owner-confirmed upgrades, the root-only Scanners page, the release workflow step and the guides. Green: `bin/gate`, `bin/smoke-shared-host`, `bun tests/e2e/{installer,publish,consent,locales,scan,hosted,release}.ts`; the installer e2e also on MySQL and on Apache with PHP-FPM. Evidence in [evidence/release/](../evidence/release/README.md). Waiting for review, then merge into `integration`.

## Uncommitted work

None.

## Running

None.

## Waiting on Mike

- Merging `integration` into `main`. Recommended: merge.
- Creating the GitHub repo `coderscantina/crumb`, pushing, and the repo variable `AWS_DEPLOY_ROLE_ARN`.
- A yes on the AWS and IAM changes of milestone 09, in the order of the apply checklist in [evidence/m09-hosted-deploy.md](../evidence/m09-hosted-deploy.md). Nothing on AWS is touched until then.
- The release steps of milestone 10: `bin/release`, npm publish of `@crumb-consent/runtime`, GitHub release notes, image push.
- Legal review of the DE and EN texts, the TCF labels and the DPA (who, budget), and a person checking the 22 translations.
- On `rw-shared-host`: the installer makes the first account root (needed for the Scanners page on a host without a shell), and anyone who opens a fresh upload first can install it; a setup code read over FTP would close that. Recommended: keep root, decide on the setup code before the first release.
- Product decisions in the [milestone index](milestones/README.md#open-decisions), including five privacy questions from 05 and four TCF semantics from 07.

## Next

1. After the merge and the GitHub repo: the first CI run, which also runs the MySQL and shared-host jobs for real.
2. Milestone 09 on AWS once Mike says yes, then its acceptance criteria; then milestone 10's release steps.
3. Follow-ups in the milestone index's known gaps, for example the per-network rate limit if Mike adopts it and the Reject guardrail on the server side.
