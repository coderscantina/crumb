# Status

Updated 2026-11-28. Read by agents at the start of a thread; rewrite it before handing back.

## Branches

- `main` (pushed to [coderscantina/crumb](https://github.com/coderscantina/crumb)) holds milestones 01 to 08, the repo side of 09 and the local part of 10. CI's Tests workflow is green on it, including MySQL 8.4, the shared-host smoke job and the image builds.
- `integration` is `main` plus the release wave, not yet merged into `main` or pushed: the decision records from the open-topics session (0014 and 0015 adopted, 0016 to 0018 new, amendments to 0005, 0006, 0007, 0009, 0013), consent records outliving deletion with a per-network rate limit, fair-use limits removed, the runtime Reject/Accept guardrail and the 4/5/5 KB budgets, the single-host CloudFront edge at `consent.coderscantina.com` with a deploy workflow that skips until AWS is set up, TCF labels in all 24 locales, the hosted DPA draft, the shared-host zip with its web installer, the Scanners page, the banner look presets (Ink default, Outline and Accent), and the UX shell: scope selector, project sections as routes (`resources/js/lib/project-sections.ts`), the Settings area ([evidence/ux/shell.md](../evidence/ux/shell.md)), the dashboard with project statistics on a daily consent rollup ([evidence/ux/dashboard.md](../evidence/ux/dashboard.md)), and managed scripts with 33 templates plus the cookie information embed ([docs/managed-scripts.md](managed-scripts.md)). Green on it: `bin/gate`, `bin/smoke-shared-host`, the fixtures, runtime and scanner checks, `bun tests/e2e/{publish,consent,locales,scan,hosted,release,installer,shell,dashboard,managed}.ts`, `deploy/aws/check`. Waiting for Mike to merge it into `main` and push.

- `ux-polish-project` is `integration` plus the project workspace polish: the overview as a project's home, a publish review with a list of what changes for visitors (`projects.preview` gained `changes`), services and managed scripts from one catalogue dialog, the reworked theme, texts, policy, TCF, scans and project settings sections, one save bar with conflict handling, and `bun tests/e2e/project.ts`. Not merged, not pushed. Evidence: [evidence/ux/project.md](../evidence/ux/project.md). It touches `AGENTS.md`, `docs/design.md`, `docs/publishing.md`, `resources/js/i18n/*.json` and `resources/js/lib/project-routes.ts`, which the parallel polish of the rest of the admin may change too.

## Uncommitted work

None.

## Running

- Demo at https://consent.crumb.test (Mike's nginx, `40-crumb.conf`; MySQL `crumb_demo`; brew `php@8.5`), served from this worktree; `schedule:run` loop in `.demo/pids`.
- Second UX wave on Fable, each in its own worktree from `integration`: `ux-polish-project` (every project section: overview, services and scripts, theme, texts, policy, TCF, scans, statistics, publish) and `ux-polish-app` (shell, shared components, dashboard page, lists, settings, auth, signup, DPA, installer, onboarding).

## Waiting on Mike

- Merging `integration` into `main` and pushing. Recommended: yes.
- Filling the 19 `[MIKE: ...]` blanks in `resources/legal/dpa/2026-11-draft.md` and approving it before the first hosted invite.
- Decisions raised by the release wave, in the [milestone index](milestones/README.md#open-decisions).
- Two proposed records from the UX wave: [0019](decisions/0019-consent-statistics-rollup.md) (statistics rollup; a deleted project's statistics go with it) and [0020](decisions/0020-managed-scripts-and-cookie-information.md) (managed scripts and the cookie information embed: a 5 KB chunk target, new DE and EN source texts, default categories of the new catalogue services). Recommended: adopt both as built.
- The AWS apply of milestone 09, step by step with the barkeep skill, Mike's yes before every IAM step and every change to a shared resource ([evidence/m09-hosted-deploy.md](../evidence/m09-hosted-deploy.md)).
- A person checking the 22 AI-drafted banner and TCF locales (unreviewed is fine for the release, per 0009).

## Next

1. After the merge into `main`: the release, `bin/release` and the draft GitHub release with the shared-host zip.
2. The AWS apply, in its own session.
3. Follow-ups in the milestone index's known gaps.
