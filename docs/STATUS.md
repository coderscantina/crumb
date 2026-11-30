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

- `beta-integration`: `main` plus decisions [0025](decisions/0025-internal-beta.md) and [0026](decisions/0026-environments.md), the milestone 11 brief, and these merged branches: `t3/client-publish-approval-notifications` (a requester who left the team or moved to another client no longer gets the decision; the notifications themselves existed since `5f2d33f`), `t3/fix-hosted-aws-deploy-assumptions` (Fargate launch type, public IPs, the shared Valkey, the checklist with the inventory's facts), `t3/install-tabs-shopware-react` (Shopware and React install tabs, the 360 px fix). Merged into `main` and pushed on 2026-11-30.
- Also merged: `t3/add-project-environments` (milestone 11). Mike settled its open points on 2026-11-30: the consent state name as an optional `state` field (option A), no basic auth for scans (protected test environments are not scanned), links copied when a test environment is created from production, the off-production bar adopted. `t3/environments-followups` built and merged those (loader +17 B gzipped, 3,863 of 4,096).
- Also merged: `t3/scanner-network-idle-settle`. The scanner settles after every load and after accepting: a 2 s floor, 500 ms without requests, a 10 s cap (Mike accepted the settle after accepting on 2026-11-30). `scan.ts` passed 6 of 6 runs under load.
- Also merged: `t3/runtime-iframe-unblock` (a blocked iframe in the page HTML now loads for a returning visitor who accepted; `src` is set in a `setTimeout`, +10 B gzipped). Loader on `beta-integration`: 3,873 of 4,096 B gzipped.
- Green on `beta-integration` (2026-11-30): `bin/gate`, `bun run check` in packages/runtime, fixtures and scanner, `deploy/aws/check`, and `bun tests/e2e/{shell,project,onboarding,dashboard,screens,managed,hosted,publish,consent,scan,tcf-validate,locales,release}.ts`.
- Also merged: `t3/unmarked-iframes`. Confirmed through crumb: an unmarked `<script src>` or `<iframe src>` in the page HTML is requested before consent in full Chromium (30 of 30), though crumb keeps it from running or loading. The docs and the install guide now say tags in the HTML need crumb's markup; the scanner already reports such requests as violations. Mike approved the rewritten `projects.install.markupHint` in EN and DE on 2026-11-30.
- `t3/finish-shopify-install-guide` (`c410c71`): the Shopify consent bridge, parked. During a re-ask in an opt-out region it sends the preselected categories to Shopify before the visitor answers; it waits for a runtime change. It replaces `t3/shopify-consent-install-guide` (WIP `e8c9542`, worktree `~/.t3/worktrees/crumb/t3-4cedd6e9-03a452e999c3bc83`, which holds uncommitted files that aren't ours).

## Waiting on Mike

- Texts approved by Mike on 2026-11-30: the approval notifications, the Shopware and React install tabs, milestone 11's environment and promote strings, and the scanner's login error.
- The AWS apply in four batches ([0025](decisions/0025-internal-beta.md)): certificates and DNS, IAM and CI, the stacks, go-live. The read-only inventory found that the shared Valkey `b10cks` runs in cluster mode (only database 0, no Horizon), that `nb-clients01` has no capacity providers, and that there are only public subnets without NAT. The template fix is merged into `beta-integration`.
- Mike decided on 2026-11-30: one shared Valkey with cluster mode off, TLS and auth, for crumb, roadie and b10cks. b10cks moves over and the old `b10cks` cluster is deleted. That touches a live app and can't be undone, so every AWS step waits for Mike's yes. The plan and its decisions are in [0025](decisions/0025-internal-beta.md); the code side is on `valkey-shared` in barkeep (`84b3663`, on its first commit `83c6c1d`), roadie (`41f17405`, worktree `.claude/worktrees/valkey-shared`) and b10cks (`90f731f1`, worktree `cms-valkey-shared`); its access rules passed 186 of 186 checks on a local Valkey 9.1. Roadie ships it as a hotfix, a one-off exception to roadie's 0056 that Mike approved on 2026-11-30. crumb signs in as its own user (`RedisUsername`, merged). Mail goes from `noreply@coderscantina.com`, alarms go to Mike's work address.
- Barkeep's WAF note says the shared load balancer has a WAF, but AWS shows none attached. Check whether it was removed on purpose.
- Filling the 19 `[MIKE: ...]` blanks in the DPA before the first outside agency (not needed for the beta).
- Per-service choices, TCF wording lock and CMP version warning, and the other items [0025](decisions/0025-internal-beta.md) moved past the beta.

## Next

1. Watch the first CI run on `main`. Merge `t3/unmarked-iframes` when it reports.
2. The AWS apply in four batches, then step 19's smoke test with one environment promote, and the Safari and Firefox spot check.
3. Coder's Cantina's own sites for one week, then clients one at a time.
4. Follow-ups: host matching doesn't block an iframe or script whose `src` is set a task or more after insertion (lazy loaders), see the runtime README's table; the flaky `tests/e2e/project.ts` check "the scripts section lists the two tags" (five of six runs failed on 2026-11-30, also without the new tabs); `bin/gate --changed` fails pint on `public/index.php` (the full gate excludes it); `lang/*/projects.php` `projects.tcf.off` still names `CRUMB_TCF_CMP_ID`; flaky `InvalidationTest` and `TcfSuspensionTest` runs; the milestone index's known gaps.
