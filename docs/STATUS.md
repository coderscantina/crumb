# Status

Updated 2026-11-28. Read by agents at the start of a thread; rewrite it before handing back.

## Branches

- `main` (pushed to [coderscantina/crumb](https://github.com/coderscantina/crumb)) holds milestones 01 to 08, the repo side of 09 and the local part of 10. CI's Tests workflow is green on it, including MySQL 8.4, the shared-host smoke job and the image builds.
- `integration` is `main` plus the release wave, not yet merged into `main` or pushed: the decision records from the open-topics session (0014 and 0015 adopted, 0016 to 0018 new, amendments to 0005, 0006, 0007, 0009, 0013), consent records outliving deletion with a per-network rate limit, fair-use limits removed, the runtime Reject/Accept guardrail and the 4/5/5 KB budgets, the single-host CloudFront edge at `consent.coderscantina.com` with a deploy workflow that skips until AWS is set up, TCF labels in all 24 locales, the hosted DPA draft, the shared-host zip with its web installer, the Scanners page, and the banner look presets (Ink default, Outline and Accent). Green on it: `bin/gate`, `bin/smoke-shared-host`, the fixtures, runtime and scanner checks, `bun tests/e2e/{publish,consent,locales,scan,hosted,release,installer}.ts`, `deploy/aws/check`. Waiting for Mike to merge it into `main` and push.

- `ux-scripts-embed` is `integration` plus managed scripts and the cookie information embed ([0019](decisions/0019-managed-scripts-and-cookie-information.md), proposed): 33 script templates with their vendor sources in `resources/catalog/scripts` ([managed scripts](managed-scripts.md)), 18 more catalogue services, `scripts` in the published config (schema major still 1), injection in the loader, the lazy `crumb-cookies` chunk for `<div data-crumb-cookies></div>`, a Scripts tab and the snippet in the project page, the fixture deployment `managed.localhost`, and `bun tests/e2e/managed.ts`. Not merged, not pushed. Evidence: [evidence/ux-scripts-embed.md](../evidence/ux-scripts-embed.md). It touches `resources/js/pages/projects/Show.vue` (one tab, one snippet), which the shell rebuild on `ux-shell` also changes.

## Uncommitted work

None.

## Running

None.

## Waiting on Mike

- Merging `integration` into `main` and pushing. Recommended: yes.
- Filling the 19 `[MIKE: ...]` blanks in `resources/legal/dpa/2026-11-draft.md` and approving it before the first hosted invite.
- Decisions raised by the release wave, in the [milestone index](milestones/README.md#open-decisions).
- Managed scripts and the cookie information embed: merging `ux-scripts-embed`, and the four points [0019](decisions/0019-managed-scripts-and-cookie-information.md) leaves open (a 5 KB target for the new chunk, the new DE and EN source texts, default categories of the new catalogue services, TCF vendors and client-side routes in the embed). Recommended: merge and adopt as built.
- The AWS apply of milestone 09, step by step with the barkeep skill, Mike's yes before every IAM step and every change to a shared resource ([evidence/m09-hosted-deploy.md](../evidence/m09-hosted-deploy.md)).
- A person checking the 22 AI-drafted banner and TCF locales (unreviewed is fine for the release, per 0009).

## Next

1. After the merge into `main`: the release, `bin/release` and the draft GitHub release with the shared-host zip.
2. The AWS apply, in its own session.
3. Follow-ups in the milestone index's known gaps.
