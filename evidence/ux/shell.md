# Shell overhaul evidence

Run on 2026-11-28 on branch `ux-shell`, from `b198bcf` (`integration`). The checks below ran on the tree of the commit that holds this report.

Machine: Apple M1 Pro (arm64), macOS 27.2.1. Versions: PHP 8.5.13, Laravel 13.44.1, bun 1.4.5, Playwright 1.65.1 with Chromium headless shell. The app ran in shared-host mode on SQLite with PHP's built-in server, on the dev seed plus `tests/e2e/shell-seed.php` (five clients, six projects, a second team for the owner).

## What changed

- One scope selector in the top bar for team, client and project (`components/app/AppScopeSelector.vue` on `composables/useScope.ts`), with search, recent projects and create actions.
- A project is a place: `/projects/:id/<section>`, one route per section, declared once in `resources/js/lib/project-sections.ts`. The sidebar, the phone drawer and the tab bar list the sections while a project is open.
- A settings area under `/settings` for the account pages, team details, users, webhooks, translations and scanners, each behind its own ability.
- The command palette lists the open project's sections, every project, the team's pages and the settings pages.
- `POST /api/teams/update` renames the team, behind the new `teams.manage` ability (owner only).

## Route map

| Path | Route name | Needs |
| --- | --- | --- |
| `/` | `dashboard` | `app.access` |
| `/projects`, `/projects?client=<id>` | `projects` | `projects.view` |
| `/projects/:id` | `project` (overview) | `projects.view` |
| `/projects/:id/services`, `texts`, `theme`, `policy`, `tcf`, `scans`, `settings` | `project-<section>` | `projects.view` |
| `/projects/:id/consent` | `project-consent` | `projects.view` and `consent.view` |
| `/clients`, `/consent`, `/assistant`, `/notifications` | unchanged | unchanged |
| `/settings` | `settings` | redirects to `/settings/profile` |
| `/settings/profile`, `security`, `notifications`, `data`, `api` | `account-*` | `app.access` |
| `/settings/team` | `team-settings` | `teams.manage` |
| `/settings/users` | `users` | `users.view` or `invites.view` |
| `/settings/webhooks` | `webhooks` | `webhooks.manage` |
| `/settings/translations`, `/settings/translations/:locale` | `translations`, `translation` | `locales.manage` |
| `/settings/scanners` | `scanners` | `scanners.manage` |

Redirects for links from before: `/projects/:id?tab=<section>`, `/account`, `/account/<page>`, `/users`, `/webhooks`, `/translations`, `/translations/:locale`, `/scanners`. `/account/email/confirm` stays where it is. The mails that linked to `/users`, `/account/security` and `?tab=scans` now carry the new paths.

## Checks

```
$ bin/gate
✓ oxlint  ✓ pint  ✓ oxfmt  ✓ phpstan  ✓ locales  ✓ typecheck  ✓ vitest  ✓ phpunit  ✓ types  ✓ generators
✓ gate green, except tests/Reactive: not run, REACTIVE_TEST_DB is unset. CI runs it against MySQL and Redis.

$ bun run build && bun tests/e2e/shell.ts --screenshots
✓ the selector lists the teams, every client with its projects and the create actions
✓ typing filters to the matching project, under its client (1 option)
✓ Escape closes the selector and returns focus to it
✓ Enter opens the first hit, and the selector names the project
✓ the sidebar lists the project sections and marks the open one
✓ the section survives a reload
✓ back and forward move between sections
✓ arrow keys pick a row, and choosing another project keeps the open section
✓ the project opened before is offered first, as recent
✓ links from before the move (?tab=, /account, /users) still land
✓ choosing a client lists its projects only, and the URL holds the client
✓ an owner gets the account and team settings, and not the installation pages
✓ renaming the team shows in the selector at once
✓ leaving settings returns to the page the user came from
✓ the palette opens a section of this project and another project by name
✓ a member sees only their own account in settings, and the team page refuses them
✓ a client's person sees their own client and its projects, and no create action
✓ another client's project reads as not found, with the shell still usable
✓ at 360 px the drawer navigates and the page has no sideways scroll (0px)
✓ screenshots in evidence/ux/shell
✓ the shell works
```

The other end to end scripts, on the same build, with their section and settings URLs moved to the new routes:

| Script | Result |
| --- | --- |
| `bun tests/e2e/publish.ts` | 14 checks, green |
| `bun tests/e2e/consent.ts` | 13 checks, green |
| `bun tests/e2e/scan.ts` | 21 checks, green |
| `bun tests/e2e/hosted.ts` | 10 checks, green |
| `bun tests/e2e/release.ts` | 21 checks, green (shared mode) |
| `bun tests/e2e/locales.ts` | 100 checks, green |
| `bun tests/e2e/installer.ts` | green |

publish, consent, scan, hosted, release and locales ran one commit earlier in the work than the final build. What changed after them is the scroll padding of the selector's list, a helper call in `access-control.ts` and the pages "Back to the app" refuses to return to. `bin/gate`, the shell script and the installer script ran on the final build.

Server tests added: `tests/Feature/Teams/UpdateTeamEndpointTest.php` (an owner renames; 422 on a bad payload; admin and member get 403; a client's person gets 403; owning one team renames no other, and a `teamId` in the payload reaches nothing). Frontend tests: `tests/js/lib/scope.test.ts`, and the navigation, access-control and shell tests cover the three places.

## Screenshots

[shell/](shell/): 58 files, `<view>-<width>-<mode>.png` at 360, 768 and 1280 px in light and dark.

| View | What it shows |
| --- | --- |
| `shell` | the projects list in the frame |
| `selector`, `selector-search` | the scope selector open, and filtered by "son" |
| `project-overview`, `project-services` | two sections of a project, with the project navigation |
| `settings-profile`, `settings-team`, `settings-users` | the settings area |
| `drawer` (360 and 768) | the phone drawer inside a project |
| `palette` | the command palette inside a project |

Every file was looked at. Fixed on the way: settings pages had lost their title row, the project's own "Settings" sat next to the settings area's, focus did not return to the selector after Escape, the create actions scrolled out of view in a long list, and a search hit sat behind its client row so Enter opened the wrong thing.

## Not verified

- `tests/Reactive` needs MySQL and Redis (`REACTIVE_TEST_DB`); CI runs it.
- MySQL: the suite ran on SQLite only. The one new write is a single-row update.
- Safari and Firefox. Everything ran in Chromium.
- A team with hundreds of clients. The selector renders every row; it has no virtual list.
