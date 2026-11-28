# App polish evidence

Run on 2026-11-28 on branch `ux-polish-app`, from `d1959d8`, which was the head of `integration` when the work started. The end to end scripts ran on `98c7378`; the commits after it add documentation only, and `bin/gate` ran again on the tree of `455b313`. `integration` has moved since (see [Not verified](#not-verified)).

Machine: Apple M1 Pro (arm64), macOS 27.2.1. Versions: PHP 8.5.13, bun 1.4.5, Playwright 1.65.1 with Chromium headless shell. The app ran in shared-host mode on SQLite with PHP's built-in server.

Scope: everything outside the project workspace. The project sections (`resources/js/pages/projects/` except the list, `components/projects`, scripts, scans, consent) belong to the parallel run.

## What changed

- **First run.** A team without a recorded choice gets a guided start on the dashboard instead of statistics that read zero: add a client, create a project, publish, add the snippet (with the tag to copy and a check of the site), see the first choice. Each step ticks itself off from `teams.onboarding`. A client's person gets a welcome that says whose banners these are and what they may do, and the publishes that wait for their approval stay listed while they wait.
- **Lists.** The projects list has search while typing, segments with counts, filter chips for client and last scan, sorting on every column, saved views, pages of 25, and "Scan now" for ticked rows. A row shows where the banner stands, what the last scan says, the opt-in rate with its course over 30 days and the choices. The clients list has search and sort, and a row opens the client's panel: people, open invitations, rights, projects, removal.
- **Settings.** One page header pattern (title, one short line, actions) for every page, settings included. Roles are explained in a sentence each where they are picked. Client people appear in the users list with their client, which leads to the client's panel. Webhooks and scanners got empty states.
- **Sign-in, signup, DPA, installer.** The brand half says what crumb is and shows the default banner; kit's placeholder copy and the line about terms of service are gone. The DPA step is wide enough to read. The installer has an error summary that links to each field, the admin's segmented control and alert, and quiet check marks.
- **Shell.** The scope selector and the palette stay fast with many clients, scan notifications lead to the project's scans, toasts sit on the popover surface, the error boundary has the shape of the other error pages.
- **Server.** `teams.onboarding` (new query), `projects.consent` takes `all`, `clients.list` carries a client's open invitations.

The rules these settle are in [docs/design.md](../../docs/design.md#settled-rules).

## Checks

All on `98c7378`, after `bun run build`.

| Check | Result |
| --- | --- |
| `bin/gate` | green, exit 0. `tests/Reactive` not run (`REACTIVE_TEST_DB` unset), as the gate says itself |
| `bun tests/e2e/shell.ts` | exit 0, 24 checks. Five are new: list search, a linked sort and segment, bulk scan, the client panel, users to client |
| `bun tests/e2e/onboarding.ts` (new) | exit 0, 11 checks, run twice |
| `bun tests/e2e/dashboard.ts` | exit 0 |
| `bun tests/e2e/hosted.ts` | exit 0, 10 checks |
| `bun tests/e2e/release.ts` | exit 0 in shared mode. Full mode not run |
| `bun tests/e2e/installer.ts` | exit 0 |
| `bun tests/e2e/publish.ts`, `managed.ts`, `scan.ts` | exit 0, one run each. Not in the brief's list; run because they start on the rebuilt projects page |
| `bun tests/e2e/screens.ts` (new) | exit 0: no page scrolls sideways and no table cuts a column off, 30 views at 360, 768 and 1280 px in both modes |
| `bun tests/e2e/consent.ts` | **2 of 4 runs failed**, see below |

### The consent script fails about every second run on this base

It times out waiting for a project's statistics right after `php artisan consent:rollup --lag=0`. The cause is in the rollup command, not in this branch: at lag 0 it stops at the start of the current second, so a beacon written earlier in that second is not counted, and the script's last beacon and its rollup often share a second. `integration` fixes this in `781c4f0` ("count the current second when the rollup runs without lag"); this branch does not carry that commit. `onboarding.ts` reads statistics the same way and waits 1.1 s before its rollup for this reason.

### Two checks that passed for the wrong reason, and what replaced them

- The first `screens.ts` only checked that a page does not scroll sideways. It was green while the projects table cut its last column off at 768 px, because a table scrolls inside its own box. It now also fails on a table whose box is narrower than its content. On the live page that check reads 47 px cut with the old column widths and 0 with the fix, and it then found a second table (users, 3 px) that nobody had noticed.
- In `shell.ts`, "a linked list opens sorted and on its segment" counted every link in the table body and expected six. After a row gained a second link it still passed, only because it read the table before that link's data had arrived. Both list checks now select the project's own link.

## Screenshots

[app/](app/): 210 files, `<view>-<width>-<mode>.png` at 360, 768 and 1280 px in light and dark. 30 views come from `screens.ts`, 5 from `onboarding.ts --screenshots`.

| Views | What they show |
| --- | --- |
| `onboarding-empty`, `onboarding-publish`, `onboarding-snippet`, `dashboard-first-choice` | the guided start from nothing to the first choice |
| `client-welcome`, `client-dashboard`, `client-projects` | a client's person |
| `dashboard`, `projects`, `projects-attention`, `projects-search`, `projects-none`, `projects-selected` | the dashboard and the projects list |
| `clients`, `client-panel` | clients and one client's panel |
| `consent`, `inbox` | consent records and the inbox |
| `settings-profile`, `-security`, `-notifications`, `-data`, `-api`, `-team`, `-users`, `-invite`, `-webhooks` | the settings area |
| `selector`, `selector-search`, `palette`, `shortcuts` | the shell's overlays |
| `login`, `login-error`, `forgot-password`, `not-found`, `access-denied` | sign-in and error pages |

The installer and the hosted pages are in [../release/](../release/) and [../m09/](../m09/), retaken by their own scripts.

Every view was looked at, as one sheet of its six pictures; single pictures were opened at full size where a sheet raised a question. The first set of sheets came out blank (the sheet page could not load local images), so nothing in it counted; they were rebuilt and read again. Found by looking and fixed, each seen again afterwards:

- the projects table cut its opt-in column off at 768 px;
- the users table cut 3 px off, and the first fix for it squeezed the role and the date onto three lines, which the width check could not see; the person column now takes the spare width, the others keep one line, and the date gives way first, by the table's width rather than the window's (at 1024 px the sidebar leaves the table as narrow as at 768 px);
- names in the users table were cut mid-letter without an ellipsis;
- the client panel wore a focus outline around its whole edge;
- the palette shortened project names before their secondary text on a phone;
- the warning on "Your data" and six other alerts had a coloured bar down one side;
- the inbox drew a dashed box inside a bordered card;
- a project listed under "Needs attention" for unchecked texts showed no reason in its row;
- the guided start and the client welcome overflowed or cramped at 360 px.

## Measured

With 400 clients and 1,200 projects in the dev team, one run each in Chromium on this machine: opening the scope selector took 841 ms with every row drawn (1,604 options) and 113 ms capped at 60 rows; the palette 464 ms (1,218 items) and 38 ms (23 items).

## Not verified

- **On top of today's `integration`.** That branch moved while this ran: the project workspace polish is merged there. A trial merge (`git merge-tree`) reports conflicts in `resources/js/i18n/en.json` and `de.json`, which both runs edited; `generated.d.ts`, `tests/e2e/installer.ts` and `release.ts` merge textually. Nothing was run on the merged result. After merging: resolve the two message files as a union of keys, rerun `php artisan types:generate`, then the gate and the e2e scripts. A key by key comparison of the base, this branch and `integration` finds, in both locales, no key that the two sides set differently and none that one removed and the other changed, so the union is the whole resolution. None of the 16 keys this branch removed is named on `integration` outside files this branch rewrote (a literal search; a key built from a template string would not show in it). Uses on `integration` of what this branch removed (the side-bar alert variant, `InviteClientDialog`, the settings description prop, a few message keys) are all in files this branch rewrote; the other run added none.
- How the project workspace's pages look with the changes to shared components (the one-row title, the toolbar's wrapping, the filter field, toasts, alerts). Only the pages listed above were looked at.
- `tests/Reactive` (MySQL and Redis), the suite on MySQL, `bin/smoke-shared-host`, `release.ts` in full mode, `locales.ts`, and the fixtures, runtime and scanner package checks. None of their inputs changed here.
- Safari and Firefox, a screen reader, 1440 px (the widest width shot is 1280), accent presets other than blue.
- The assistant page: AI is off without a provider key, so it never rendered.
- The translations and scanners pages as root: the dev seed has no root account. The scanners empty state is covered by `installer.ts`.
- The German texts were written with the English ones and not read by anyone else.
- Real data. Every figure is generated.
