# Status

Updated 2026-11-28. Read by agents at the start of a thread; rewrite it before handing back.

## Branches

- `main` (pushed to [coderscantina/crumb](https://github.com/coderscantina/crumb)) holds milestones 01 to 08, the repo side of 09 and the local part of 10. CI's Tests workflow is green on it, including MySQL 8.4, the shared-host smoke job and the image builds.
- `integration` is `main` plus the release wave, not yet merged into `main` or pushed: the decision records from the open-topics session (0014 and 0015 adopted, 0016 to 0018 new, amendments to 0005, 0006, 0007, 0009, 0013), consent records outliving deletion with a per-network rate limit, fair-use limits removed, the runtime Reject/Accept guardrail and the 4/5/5 KB budgets, the single-host CloudFront edge at `consent.coderscantina.com` with a deploy workflow that skips until AWS is set up, TCF labels in all 24 locales, the hosted DPA draft, the shared-host zip with its web installer, the Scanners page, and the banner look presets (Ink default, Outline and Accent). Green on it: `bin/gate`, `bin/smoke-shared-host`, the fixtures, runtime and scanner checks, `bun tests/e2e/{publish,consent,locales,scan,hosted,release,installer}.ts`, `deploy/aws/check`. Waiting for Mike to merge it into `main` and push.
- `ux-shell` is `integration` plus the shell overhaul, not merged or pushed: a scope selector in the top bar (team, client, project, with search, recent projects and create actions), projects as a place with one route per section (`/projects/:id/<section>`, declared once in `resources/js/lib/project-sections.ts`), a settings area under `/settings` (account pages, team details, users, webhooks, translations, scanners), the command palette knowing projects and sections, and `POST /api/teams/update` behind the new `teams.manage` ability. Old `?tab=`, `/account/*`, `/users`, `/webhooks`, `/translations` and `/scanners` links redirect. Checks and screenshots: [evidence/ux/shell.md](../evidence/ux/shell.md). Waiting for Mike to merge it into `integration`.

## Uncommitted work

None.

## Running

- Demo at https://consent.crumb.test (Mike's nginx, `40-crumb.conf`; MySQL `crumb_demo`; brew `php@8.5`), served from this worktree; `schedule:run` loop in `.demo/pids`.
- UX wave on Fable, each in its own worktree from `integration`: `ux-shell` (nested team, client and project selector, project sections as routes, Settings area), `ux-scripts-embed` (managed scripts with templates, privacy policy cookie embed), `ux-dashboard` (stats rollups, dashboard, project stats). A second wave builds the scripts and embed screens into the new shell and polishes every screen.

## Waiting on Mike

- Merging `integration` into `main` and pushing. Recommended: yes.
- Merging `ux-shell` into `integration`. Recommended: yes, after the dashboard and runtime branches of the same wave, because all three touch `resources/js/i18n/*.json`.
- Filling the 19 `[MIKE: ...]` blanks in `resources/legal/dpa/2026-11-draft.md` and approving it before the first hosted invite.
- Decisions raised by the release wave, in the [milestone index](milestones/README.md#open-decisions).
- The AWS apply of milestone 09, step by step with the barkeep skill, Mike's yes before every IAM step and every change to a shared resource ([evidence/m09-hosted-deploy.md](../evidence/m09-hosted-deploy.md)).
- A person checking the 22 AI-drafted banner and TCF locales (unreviewed is fine for the release, per 0009).

## Next

1. After the merge into `main`: the release, `bin/release` and the draft GitHub release with the shared-host zip.
2. The AWS apply, in its own session.
3. Follow-ups in the milestone index's known gaps.
