# Status

Updated 2026-11-30. Read by agents at the start of a thread; rewrite it before handing back.

## Branches

- `main` holds everything below, merged from `integration` on 2026-11-29 (`cdae05a`). Only milestones 01 to 08, the repo side of 09 and the local part of 10 are pushed to [coderscantina/crumb](https://github.com/coderscantina/crumb), where CI's Tests workflow is green.
- `integration` is fully contained in `main`. What it brought:
  - the release wave: decisions 0014 to 0018 and amendments, consent records outliving deletion with a per-network rate limit, fair-use limits removed, the runtime Reject/Accept guardrail and the 4/5/5 KB budgets, the single-host edge at `consent.coderscantina.com`, TCF labels in 24 locales, the hosted DPA draft, the shared-host zip with its web installer, the Scanners page, the banner look presets;
  - the UX overhaul: scope selector and project sections as routes ([shell](../evidence/ux/shell.md)), dashboard and statistics on a daily rollup ([dashboard](../evidence/ux/dashboard.md)), managed scripts with 33 templates and the cookie information embed ([managed scripts](managed-scripts.md)), the polished project workspace with a publish review ([project](../evidence/ux/project.md)), onboarding, lists, settings, sign-in and shell polish ([app](../evidence/ux/app.md));
  - council round 2 fixes: TCF strings outside the current and penultimate vendor list ask again, a Google legitimate interest objection denies `ad_user_data`, a fixed choices footer in both settings layers, switches visible in forced colours, the TCF first layer led by its notice with a partner search, crumb's own cookies in the cookie information, the client sees the changes before approving and can give a reason when declining, unchecked AI drafts shown per language in Texts, TCF and the publish review, and the TCF section set up from what it needs;
  - the agency wave (2026-11-29, merged from `t3/polish-on-integration`): the scope as three steps (team, client, project) and full-width content; 72 catalogue services with logos in the services list, the add-service list, managed scripts and scan findings; project templates (copy settings into a project, a team template, start from any project of the team) and the settings button on for new projects; passkey sign-in (`laravel/passkeys` 0.3); a white-label admin (Branding under settings, team brand in the shell and mails, install brand from `CRUMB_BRAND_*`); banner experiments ([0024](decisions/0024-banner-experiments.md), adopted) with their code only in projects that run one; Microsoft UET consent only in projects that use UET.

  Green on it: `bin/gate`, `bin/smoke-shared-host`, the fixtures, runtime and scanner checks, and `bun tests/e2e/{tcf-validate,onboarding,screens,shell,project,publish,managed,consent,dashboard,scan,hosted,release,locales,installer}.ts` and `locales.ts --tcf`. Waiting for Mike to push `main`.

- The agency wave follow-ups (2026-11-29, merged from `t3/agency-wave-follow-ups`): copy groups for languages, TCF and links plus `reaskAfterAcceptDays` and `consentMode` in policy; `*.zopim.com` in the `zendesk` entry; passkeys in the people table's badge and the brand as the authenticator issuer; a readable Snap logo; earlier experiment results, a start, stop and apply trail and experiment lines in the publish review; the sign-in pages' headline and three lines in Mike's wording. Green on it: `bin/gate`, `bun tests/e2e/project.ts` and `screens.ts`.

## Uncommitted work

None. Outside Git: the integration worktree's `.demo/seed-project.ts` now writes the new project key into `.demo/site/*.html` after a rebuild (checked on a copy of the pages, not run against the demo).

## Running

- Demo at https://consent.crumb.test and https://site.crumb.test (Mike's nginx, `/opt/homebrew/etc/nginx/sites-enabled/40-crumb.conf`; MySQL `crumb_demo`; brew `php@8.5`; `CRUMB_TCF_CMP_ID=4095` with IAB's live vendor list), served from this worktree. `php artisan schedule:work` plays cron, PID in `.demo/pids`. `.demo/seed-project.ts` recreates the "Demo site" project after a fresh seed.
- The demo's MySQL database was rebuilt with `migrate:fresh --seed` and `.demo/seed-project.ts` after the agency wave merged (Mike's go, 2026-11-29).

## Unmerged branches

- `t3/finish-shopify-install-guide`: the Shopify Customer Privacy bridge and the Shopware and React install tabs ([integrations](integrations.md)), finished and checked on 2026-11-30, ready to merge. Not tried on a live shop or app. It replaces `t3/shopify-consent-install-guide` (WIP `e8c9542`, worktree `~/.t3/worktrees/crumb/t3-4cedd6e9-03a452e999c3bc83`, which holds uncommitted files and was left untouched).

## Waiting on Mike

- The Shopify bridge: approving the new EN and DE install guide texts (`projects.install.platforms.shopify.step3`, `step4`, `code`, and all of `shopware` and `react`). And one privacy call: when crumb asks a returning visitor again in an opt-out region, the bridge sends the preselected categories to Shopify, `sale_of_data` included, before the visitor answers, which can replace an earlier opt-out. `crumb.state()` has no field that tells this apart from a stored choice.
- Pushing `main`, which runs CI on everything since milestone 10's local part. Recommended: yes, after reviewing the demo.
- Approving the new EN and DE texts `cookieChoices`, `cookieChoicesDescription` and `vendorSearch` (locales/en.json, de.json, tcf); the other 25 locales carry AI drafts.
- A client's decline reason is free text kept on the publication and visible to everyone who sees the project history.
- Per-service choices in the standard banner (both reviewers mark it needed for 9 on parity): category defaults stay, a visitor may override single services, and the overrides go into tag gating, withdrawal and the consent record. Recommended: yes, as an opt-in project setting.
- TCF projects: lock the TCF wording and button labels (recommended), and warn in the publish review when a hand-started publish ships a runtime without a raised `CRUMB_TCF_CMP_VERSION` (recommended).
- Approving the rewritten DE and EN descriptions of the Google services (commit `988637b`).
- Proposed records [0019](decisions/0019-consent-statistics-rollup.md) (statistics rollup) and [0020](decisions/0020-managed-scripts-and-cookie-information.md) (managed scripts and cookie information). Recommended: adopt both.
- The design rules the UX wave wrote into [design.md](design.md) as proposed, and the other open decisions in the [milestone index](milestones/README.md#open-decisions), among them notifications for pending approvals and the installer setup code.
- Assumptions of the agency wave: copying settings and the team template reach every project of the team, not only the client's; UET's `ad_storage` follows the visitor's categories on TCF projects too; the published config gains an optional `uet` field (schema 1); the `microsoft-ads` script template no longer sends its own consent lines.
- Assumptions of the follow-ups: the Links copy group starts unticked; copying TCF leaves out `resurface_link` (the agency's confirmation that every page links to the settings) and removes the target's TCF settings when the source has none; auditing experiments also sends `experiments.*` events to webhooks.
- Filling the 19 `[MIKE: ...]` blanks in `resources/legal/dpa/2026-11-draft.md` before the first hosted invite.
- The AWS apply of milestone 09, step by step, Mike's yes before every IAM step and every change to a shared resource ([evidence/m09-hosted-deploy.md](../evidence/m09-hosted-deploy.md)).

## Next

1. Finish the install paths branch, then council round 3, until every axis is 9 from both reviewers. Per-service choices wait on Mike.
   Follow-ups: `tests/e2e/project.ts` check "the scripts section lists the two tags" is flaky (failed in five of six full runs on 2026-11-30, one of them with the install guide components of `9bc5ff5`); `bin/gate --changed` fails pint on `public/index.php` (the full gate excludes it); `lang/*/projects.php` `projects.tcf.off` still names `CRUMB_TCF_CMP_ID`; one flaky `InvalidationTest` run (`array_keys` turning digit keys into integers, suspected). One flaky `TcfSuspensionTest` run: `liftedAt` compared with `now()` one second later.
2. After the merge into `main`: the first release.
3. Follow-ups in the milestone index's known gaps.
