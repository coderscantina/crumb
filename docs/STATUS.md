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

## Merged on 2026-11-30 (on `main`, pushed, CI green at `0c0f0cd`)

- Decisions [0025](decisions/0025-internal-beta.md) (internal beta) and [0026](decisions/0026-environments.md) (environments), 0019 and 0020 adopted, the milestone 11 brief.
- Milestone 11, environments, with Mike's follow-ups: test environments as `projects` rows below production, promote with the client's approval, the consent state under its own name (optional `state` field, loader +17 B), test records kept 30 days and left out of exports and statistics, links copied on create, no basic auth (a scan of a page that asks for a login fails and says so), the off-production bar.
- The scanner settles after every load and after accepting: a 2 s floor, 500 ms without requests, a 10 s cap.
- The runtime sets an unblocked iframe's `src` in a `setTimeout`, so a returning visitor who accepted sees iframes from the page HTML (+10 B). Loader: 3,873 of 4,096 B gzipped.
- Unmarked tags: confirmed that a `<script src>` or `<iframe src>` in the page HTML without crumb's markup is requested before consent; the docs and the install guide say so, the scanner already reports it.
- A publish requester who left the team or moved to another client no longer gets the decision.
- The hosted AWS template fixed from the inventory: Fargate launch type, public IPs, the shared Valkey with crumb's own user (`RedisUsername`).
- The Shopware and React install tabs.
- Two experiment tests compare JSON columns without key order, which MySQL drops.

Checked: CI (PHPUnit on SQLite, MySQL and MySQL with Redis, shared-host smoke, image builds, generators, types, pint, PHPStan, lint, typecheck, Vitest), and locally `bin/gate`, `bun run check` in packages/runtime, fixtures and scanner, `deploy/aws/check`, and `bun tests/e2e/{shell,project,onboarding,dashboard,screens,managed,hosted,publish,consent,scan,tcf-validate,locales,release}.ts`.

## Unmerged branches

- `t3/finish-shopify-install-guide` (`c410c71`): the Shopify consent bridge, parked. During a re-ask in an opt-out region it sends the preselected categories to Shopify before the visitor answers; it needs `crumb.state()` to tell a re-ask from a saved choice. Its commits are in `main`'s history but reverted by `f967774`. It replaces `t3/shopify-consent-install-guide` (WIP `e8c9542`, worktree `~/.t3/worktrees/crumb/t3-4cedd6e9-03a452e999c3bc83`, which holds uncommitted files that aren't ours).
- Shared Valkey code on `valkey-shared` in barkeep (`84b3663`), roadie (`41f17405`, worktree `.claude/worktrees/valkey-shared`) and b10cks (`90f731f1`, worktree `cms-valkey-shared`). Not merged; they ship with the Valkey runbook.

## Waiting on Mike

- A yes to start the shared Valkey runbook (barkeep `infra/valkey/README.md`): roadie has to move before 7 December. Every AWS step after that needs its own yes, and so does each of the crumb apply's four batches: certificates and DNS, IAM and CI, the stacks, go-live ([0025](decisions/0025-internal-beta.md)).
- Barkeep's WAF note says the shared load balancer has a WAF, but AWS shows none attached. Check whether it was removed on purpose.
- Before the first outside agency (not for the beta): the 19 `[MIKE: ...]` blanks in the DPA, the team closing and record deletion tools, per-service choices, and the other items 0025 moved past the beta.

## Next

1. The shared Valkey, in the order of barkeep's `infra/valkey/README.md`, with Mike's yes on every AWS step: create `platform-valkey`, rehearse the access rules on it, move roadie before its 7 December cutover (as a hotfix), then the crumb AWS apply in four batches on it.
2. Step 19's smoke test on hosted with one environment promote, and the Safari (real iPhone) and Firefox spot check.
3. Coder's Cantina's own sites for one week, then clients one at a time. b10cks moves to the shared Valkey in a quiet hour after crumb is live; the old `b10cks` cluster goes 7 days later with its own yes.
4. Follow-ups: host matching misses tags whose `src` is set a task after insertion (runtime README); the flaky `tests/e2e/project.ts` scripts check; `bin/gate --changed` fails pint on `public/index.php`; `lang/*/projects.php` `projects.tcf.off` still names `CRUMB_TCF_CMP_ID`; flaky `InvalidationTest` and `TcfSuspensionTest` runs; notification links don't switch teams; a replaced publish request doesn't tell its requester; the milestone index's known gaps.
