# Status

Updated 2026-12-02. Read by agents at the start of a thread; rewrite it before handing back.

## Branches

- `main` holds everything below, merged from `integration` on 2026-11-29 (`cdae05a`). Only milestones 01 to 08, the repo side of 09 and the local part of 10 are pushed to [coderscantina/crumb](https://github.com/coderscantina/crumb), where CI's Tests workflow is green.
- `integration` is fully contained in `main`. What it brought:
  - the release wave: decisions 0014 to 0018 and amendments, consent records outliving deletion with a per-network rate limit, fair-use limits removed, the runtime Reject/Accept guardrail and the 4/5/5 KB budgets, the single-host edge at `consent.coderscantina.com`, TCF labels in 24 locales, the hosted DPA draft, the shared-host zip with its web installer, the Scanners page, the banner look presets;
  - the UX overhaul: scope selector and project sections as routes ([shell](../evidence/ux/shell.md)), dashboard and statistics on a daily rollup ([dashboard](../evidence/ux/dashboard.md)), managed scripts with 33 templates and the cookie information embed ([managed scripts](managed-scripts.md)), the polished project workspace with a publish review ([project](../evidence/ux/project.md)), onboarding, lists, settings, sign-in and shell polish ([app](../evidence/ux/app.md));
  - council round 2 fixes: TCF strings outside the current and penultimate vendor list ask again, a Google legitimate interest objection denies `ad_user_data`, a fixed choices footer in both settings layers, switches visible in forced colours, the TCF first layer led by its notice with a partner search, crumb's own cookies in the cookie information, the client sees the changes before approving and can give a reason when declining, unchecked AI drafts shown per language in Texts, TCF and the publish review, and the TCF section set up from what it needs;
  - the agency wave (2026-11-29, merged from `t3/polish-on-integration`): the scope as three steps (team, client, project) and full-width content; 72 catalogue services with logos in the services list, the add-service list, managed scripts and scan findings; project templates (copy settings into a project, a team template, start from any project of the team) and the settings button on for new projects; passkey sign-in (`laravel/passkeys` 0.3); a white-label admin (Branding under settings, team brand in the shell and mails, install brand from `CRUMB_BRAND_*`); banner experiments ([0024](decisions/0024-banner-experiments.md), adopted) with their code only in projects that run one; Microsoft UET consent only in projects that use UET.

  Green on it: `bin/gate`, `bin/smoke-shared-host`, the fixtures, runtime and scanner checks, and `bun tests/e2e/{tcf-validate,onboarding,screens,shell,project,publish,managed,consent,dashboard,scan,hosted,release,locales,installer}.ts` and `locales.ts --tcf`. Waiting for Mike to push `main`.

- The agency wave follow-ups (2026-11-29, merged from `t3/agency-wave-follow-ups`): copy groups for languages, TCF and links plus `reaskAfterAcceptDays` and `consentMode` in policy; `*.zopim.com` in the `zendesk` entry; passkeys in the people table's badge and the brand as the authenticator issuer; a readable Snap logo; earlier experiment results, a start, stop and apply trail and experiment lines in the publish review; the sign-in pages' headline and three lines in Mike's wording. Green on it: `bin/gate`, `bun tests/e2e/project.ts` and `screens.ts`.

## Released on 2026-12-02 (`v2026.12.2-9c95a89`, from `t3/branding-themes-scan-fix`)

- The public-only scanner tries a dual-stack site over IPv4 first (hosted scans of www.drivenbyprofessionals.net failed: the scanner task has no IPv6 egress and the guard took the first AAAA answer), the crumb mark in the header without a brand logo and on the settings button, nine more banner presets of crumb's own with quick type and shape choices, and the optional language switcher (`theme.languageSwitcher`, a globe beside the layer title; banner text `language` in 27 locales, EN and DE waiting for Mike, 25 AI drafts). The UI chunk budget is 6 KB for now (Mike, [0015](decisions/0015-performance-targets.md)); the chunk is 5,974 B.
- Checked before the merge: `bin/gate --changed`, `bun run check` in packages/runtime, scanner and fixtures. Deploy and Tests green on `ec99ba7`; the scheduled scanner runs `crumb-scanner:10` with that image. Not checked yet: a hosted scan of the drivenbyprofessionals project after the deploy.
- The Release workflow failed at its last step, "Create the GitHub deployment", for the four tags up to this one (`required_contexts` was sent as a string). Their images are in GHCR and their GitHub releases are drafts with the shared-host zip. Fixed with `v2026.12.2-6c0905a`, the first green run.

## Merged on 2026-12-02 (from `t3/usercentrics-research` and `t3/adversarial-review-fixes`, not pushed)

- The six items from the Usercentrics comparison ([0028](decisions/0028-choices-per-service.md), adopted): a switch per service in the settings layer, "Always allow" for one service, `services` in the beacon, the record, the lookup and the exports; "Ask every visitor again" with a reason in the publish review, which the client approves; `data-crumb-quiet`, cookie information after a client-side route change, the CSP nonce and the GPC notice (banner text `gpc` in 27 locales, EN and DE approved by Mike, 25 AI drafts). Migration `add_service_choices_and_ask_again_reason`, two nullable columns. Screenshots in `evidence/ux/service-choices/`.
- The adversarial review fixes: the stored choice carries the project key and the GPC flag (older choices are asked again once), returning GPC visitors in opt-out regions are rejected before anything runs, a revoke stops loaded iframes, other tabs follow a choice, beacons go out with fetch keepalive and two retries, and the endpoint refuses partial choices and drops repeats within 24 hours; the publish pointer moves after commit (`publish:pointers` repairs it); the scanner runs Chromium sandboxed (off on Fargate), keeps its credentials from the browser and bounds pages, results and claims; scan reports show coverage per pass; the client approves the frozen request it sees; `tcf:sync` retries stale projects and keeps experiment variants' TCF texts; the installer asks for a setup code from the host's files.
- Settled while merging: a change of one service is not a repeat. A scan past its deadline waits until its browser context is closed.
- The UI chunk budget is 8 KB for now (Mike); the chunk is 6,386 B. The loader is 4,344 B and its check stands at a proposed 4.5 KB ([0015](decisions/0015-performance-targets.md)).

Checked on the merged code: `bin/gate` (without `tests/Reactive`), `bun run check` in packages/runtime, fixtures and scanner, `deploy/aws/check`, and `bun tests/e2e/{consent,project,publish,managed,tcf-validate,scan,installer,dashboard,locales}.ts` and `locales.ts --tcf`. `tests/Feature` on a local MySQL 26.10: 664 passed, 2 failed in `ReactiveEndpointsTest` (`SAVEPOINT trans2 does not exist`), a file neither branch changed; CI runs MySQL 8.4. Not verified: the sandbox setting on real Fargate and in a real GitHub Action run, Firefox and Safari.

## Running

- Demo at https://consent.crumb.test and https://site.crumb.test (Mike's nginx, `/opt/homebrew/etc/nginx/sites-enabled/40-crumb.conf`; MySQL `crumb_demo`; brew `php@8.5`; `CRUMB_TCF_CMP_ID=4095` with IAB's live vendor list), served from this worktree. `php artisan schedule:work` plays cron, PID in `.demo/pids`. `.demo/seed-project.ts` recreates the "Demo site" project after a fresh seed.
- The demo's MySQL database was rebuilt with `migrate:fresh --seed` and `.demo/seed-project.ts` after the agency wave merged (Mike's go, 2026-11-29).

## Merged on 2026-12-02 (from `t3/dps-trigger-design-polish`, released as `v2026.12.2-6c0905a`)

- Versioned catalogue services: every entry in `resources/catalog/services.json` has a semver `version` (MAJOR changes what a visitor agrees to, MINOR adds hosts, cookies, storage or Consent Mode signals, PATCH corrects) and `changes` lines, locked by `services.lock.json` (`CatalogVersionsTest`, `php artisan catalog:lock`). A project service keeps `catalog_version` and `catalog_updates` (`auto` or `manual`); the services section offers "Version x available" with "Apply update", an update merges lists so hand additions stay, the hourly `catalog:update` puts minor updates into drafts and publishes patches by itself when the project has nothing else waiting ([0027](decisions/0027-catalogue-patches-publish-themselves.md), in the history as "Published by crumb"), and the publish review says "updated to version x". Rules in [managed scripts](managed-scripts.md#catalogue-versions). Also checked: `bun tests/e2e/project.ts`.
- `create_app_tables` is frozen; the three catalogue columns are the first additive migration, `add_catalog_versions` ([conventions](kit/conventions.md#migrations)).
- The privacy trigger in the theme editor, headed "Way back to the settings" ("Zugang zu den Einstellungen"): a switch, a privacy button or a privacy link, four positions (floating left or right, recessed left or right, flush against the edge like a tab) and margins from the side and the bottom (0 to 200 and 0 to 600 px). The published config gains `edge-left`/`edge-right` for `theme.settingsButton` and an optional `theme.settingsButtonMargin: [side, bottom]`, both in schema 1; a link publishes nothing and the editor and install guide show `<a href="#" onclick="crumb.open();return false">`. TCF projects keep the button bottom left and the editor says so. UI chunk 5,456 of 5,632 B (+97 B). Screenshots in `evidence/ux/privacy-trigger/`. Also checked: `bun run check` in packages/runtime and fixtures, `bun tests/e2e/{project,publish}.ts`.
- The banner preview draws every change in place within a frame instead of loading the banner again (`resources/js/lib/preview-frame.ts`), keeps the focus in the field, and has a "Way back" tab for the button or link after the choice. The button shows the crumb mark or a cookie (`theme.settingsButtonIcon`, optional in schema 1).
- The "Layered" admin palette, Mike's pick from [round 1](https://claude.ai/artifact/7fTu8RVFAtgat9GpwYABJS), built into the tokens (`resources/js/assets/css/app.css`), with the fix button on scan violations outlined in the tone (`FindingRow.vue`), the rule in [design](design.md#settled-rules) and `evidence/ux/app/` shot again. Every item reached 8 or more with no open note ([round 2](https://claude.ai/artifact/SE8KhB8SaxhTdnb4AnZVMi), [round 3](https://claude.ai/artifact/Evc7XyPS5kNZZYXXJLJqgX)); `evidence/ux/project/` shot again too. Checked: `bun tests/e2e/screens.ts`.
- Without a pick the settings button shows a cookie on TCF projects and the crumb mark on every other (Mike). A TCF project that was live before shows that as an unpublished change, and catalogue patches wait in its draft until its next publish.

Checked: `bin/gate` (without `tests/Reactive`), `bun run check` in packages/runtime and fixtures, `bun tests/e2e/{project,publish}.ts`. The new migration ran on a SQLite database with the old schema, not on MySQL. After the TCF default again: `bin/gate` (without `tests/Reactive`) and `bun tests/e2e/{project,tcf-validate}.ts`.

## Merged on 2026-12-01 (from `t3/cookie-consent-ux-direction`)

- The 2027 design direction, rated by Mike and built ([design](design.md#settled-rules)). Admin: paper canvas with 8% hairlines, Geist, teal accent only for what reaches visitors (highlights are a neutral tint), the dashboard and statistics as one sheet, the publish review with three answers and live and proposed banner side by side (from `projects.preview`), the client approval with both banners. Banner: "Choose what to allow" row, new tokens, round switches, "Always on", services row, placeholder with "Always allow <provider>" (accepts its category and records a choice; not in TCF projects), optional texts `placeholderAllow`, `alwaysOn`, `serviceCount` in 27 locales (EN and DE approved by Mike), responsive iframe markup. UI chunk budget 5.5 KB (Mike, [0015](decisions/0015-performance-targets.md)); the chunk is 5,359 B.
- YouTube's cookieless mode is its own catalogue entry, `youtube-nocookie` ("YouTube (privacy-enhanced)", `www.youtube-nocookie.com`), in functional like Google Maps (Mike); `youtube` keeps marketing and lost that host. Its EN and DE description waits for Mike's approval, 25 AI drafts.

Checked: `bin/gate` (without `tests/Reactive`), the runtime budget, `locales:check`, and `bun tests/e2e/{project,screens,publish,consent}.ts`; before the merge each half ran its own suites green (dashboard, shell, onboarding, locales and `--tcf`, tcf-validate, runtime and fixtures checks).

## Merged on 2026-12-01 (from `t3/improve-service-recognition`)

- 11 cloud content management systems and 3 entries for a site's own cookies (`i18n_redirected`, `PHPSESSID`, `laravel_session`) in the service catalogue as necessary services (86 entries now), YouTube's thumbnail and video hosts in its entry, their descriptions in all 27 locales (DE and EN approved by Mike, 25 AI drafts), and a paragraph in [scanning](scanning.md#findings). A project that already has YouTube keeps its copied hosts, so its thumbnail hosts stay unknown there until added by hand; the new entries have no logos.

Checked: `bin/gate` (without `tests/Reactive`) and `bun tests/e2e/project.ts`. Adding "Nuxt i18n" from an `i18n_redirected` finding was not driven in a browser.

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

- `t3/managed-script-nonce` (`b6379f8`): superseded, the nonce is in `main` with 0028. Can be deleted.
- `t3/isolate-redis-key-prefixes`: crumb's local Redis keys set apart by prefix. `.env.example` names every prefix (databases 6 and 7, `crumb-database-`, `crumb_horizon:`, `crumb-cache-`, `crumb-session`, `crumb:reverb`), `bin/worktree-redis` gives a worktree `crumb-wt-<tag>-` and deletes its keys by that prefix, and the reactive suite writes under `crumb-test-reactive-`. Checked: the reactive suite on MySQL and Redis, pint, PHPStan, a worktree run with a cache key, a plain key, a queued job and Horizon, then the cleanup. Waiting for Mike's merge.
- `t3/finish-shopify-install-guide` (`c410c71`): the Shopify consent bridge, parked. During a re-ask in an opt-out region it sends the preselected categories to Shopify before the visitor answers; it needs `crumb.state()` to tell a re-ask from a saved choice. Its commits are in `main`'s history but reverted by `f967774`. It replaces `t3/shopify-consent-install-guide` (WIP `e8c9542`, worktree `~/.t3/worktrees/crumb/t3-4cedd6e9-03a452e999c3bc83`, which holds uncommitted files that aren't ours).
- Shared Valkey code on `valkey-shared` in barkeep (`84b3663`), roadie (`41f17405`, worktree `.claude/worktrees/valkey-shared`) and b10cks (`90f731f1`, worktree `cms-valkey-shared`). Not merged; they ship with the Valkey runbook.

## Hosted

Since 2026-12-01 (`3b69b79`) `crumb-web`, `crumb-horizon`, `crumb-scheduler` and `crumb-setup` run on `nb-clients01`'s EC2 instances in bridge mode instead of Fargate; the scanner stays on Fargate ([hosted](hosted.md#what-runs-where), barkeep note `2026-12-01-crumb-on-ec2`). A deploy now takes about 9.5 minutes, the rollout 5. Not checked yet: that the app still reads the visitor's address (not `172.17.0.1`) through Docker's port mapping. Live since 2026-12-01 at https://consent.coderscantina.com (milestone 09 applied, all four batches, [evidence](../evidence/m09-hosted-deploy.md)): `crumb-ci`, `crumb-edge` (behind the b10cks web ACL), `crumb-app` on `nb-clients01` (Fargate), database `crumb` on Aurora `nb`, databases 6 and 7 on the shared `platform-valkey`, the CNAME at Namecheap. The first invite went to Mike. Every push to `main` deploys through the Deploy workflow; the first full run went green on 2026-12-01 (`79f9834`). barkeep's inventory has the entry.

## Waiting on Mike

- Choices that go back within 24 hours are not recorded: after accept, reject, accept, the last beacon equals the first record, so the endpoint drops it and the records end on "reject" (the same for a withdrawal). Comparing with the latest record only fixes it, but then the runtime must stop retrying a choice the visitor has replaced, and such a choice may go unrecorded. Recommended before the push.
- The loader budget: 4.5 KB instead of 4 KB ([0015](decisions/0015-performance-targets.md)).
- The push of `main`, which deploys hosted crumb.
- The EN and DE banner text `language` ("Language", "Sprache"), the name of the language switcher.
- Whether to publish or delete the four older draft GitHub releases (`v2026.12.1-4e57e29` to `v2026.12.2-9c95a89`). `v2026.12.2-6c0905a` is published.
- The EN and DE description of `youtube-nocookie` ("Plays embedded videos in YouTube's privacy-enhanced mode, which sets no cookies before you play a video. Playing it sends data such as your IP address to Google.").
- Completing the signup from the invite mail and accepting the draft DPA for Coder's Cantina's team, then a test project for the step 19 check (publish, the banner file with `self.crumbRegion`, a recorded choice with Mike's own network).
- Confirming the `crumb-alerts` SNS subscription mail (the newest one).
- The b10cks move to the shared Valkey in a quiet hour, and later the removal of `roadie-production` (after 2026-12-02 23:00 UTC) and of the old `b10cks` cache, each with its own yes.
- Before the first outside agency (not for the beta): the 19 `[MIKE: ...]` blanks in the DPA, the team closing and record deletion tools, and the other items 0025 moved past the beta.

## Next

1. Step 19 once Mike has signed up, then a project promote on hosted and the Safari (real iPhone) and Firefox spot check.
2. Coder's Cantina's own sites for one week, then clients one at a time.
3. Follow-ups: a rerun of a Deploy run fails at the image push (immutable `sha-` tags), so the workflow could skip a tag that exists; `TcfSuspensionTest` is flaky and now also stops Deploy runs; host matching misses tags whose `src` is set a task after insertion; `bin/gate --changed` fails pint on `public/index.php`; `lang/*/projects.php` `projects.tcf.off` still names `CRUMB_TCF_CMP_ID`; flaky `InvalidationTest`; a reactive key of digits only (about 1 in 2,000) becomes an integer array key and a saved mutation answers 500 (`packages/reactive/src/Invalidation/Invalidator.php`, seen in CI on 2026-12-02); notification links don't switch teams; a replaced publish request doesn't tell its requester; `app.yaml` is over CloudFormation's inline template size; the milestone index's known gaps.
