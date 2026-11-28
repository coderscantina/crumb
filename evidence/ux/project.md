# Project workspace polish evidence

Run on 2026-11-28 on branch `ux-polish-project`, from `d1959d8` (`integration`). The checks below ran on the tree of the commit that holds this report.

Machine: Apple M1 Pro (arm64), macOS 27.2.1. Versions: PHP 8.5.13, bun 1.4.5, Playwright 1.65.1 with Chromium. The app ran in shared-host mode on SQLite with PHP's built-in server, on the dev seed, the demo data (`DemoSeeder`) and `tests/e2e/project-seed.php`, which gives the project "Nordlicht Shop" services, managed scripts, text overrides, a look that is not live, scan findings and the fixture Global Vendor List.

## What changed

| Section | Change |
| --- | --- |
| Overview | A status card (not published, live, changes waiting, with the client) with what the next publish changes for visitors in sentences; next steps for a new project; the install check per domain and the last scan; the crumb tag and the cookie information element with copy buttons and install steps for HTML, WordPress, Shopify, Webflow and Google Tag Manager; the history |
| Publish | A review dialog from every section's title row: the change list, whether visitors are asked again, what blocks it with a link to fix it; then the outcome (live with the tag to copy on a first publish, or sent to the client). A client's person reads the request on the overview and approves or declines |
| Services and scripts | One catalogue dialog for both sections: search by name, vendor, cookie or host, category tabs, Enter to pick. The second step fills the vendor's ID with a check against the template's pattern while typing, and shows cookies, hosts and where the service sits in the banner. After adding, the search is ready for the next one. The services list says per service whether crumb loads the tag or the site marks it |
| Theme | Look presets, layout and position as pictures; colour fields with a swatch, a reset and an "unset" state; dark colours, shape and CSS collapsed until used; the preview swaps between two frames so it never flashes, with the visitor's colour mode and phone width |
| Texts | A second language beside the one being edited, the shipped text under a changed one, search, "changed only", a count per language; edits in several languages survive switching and save together |
| Policy | Both modes in plain words, region rules picked by country or US state name, the three opt-in groups as fixed rules under opt-out, and a live summary of what a visitor of each region gets |
| TCF | One explanation when the installation has no CMP ID; otherwise a searchable vendor list with a count and "selected only", the publisher's country by name |
| Scans | A finding that belongs to a catalogue service adds that service in one click; on a phone the findings come right after the latest scan |
| Project settings | Languages as a grid with "select all"; the default language cannot be unticked |
| All editors | One save bar that stays in view once something is edited, Cmd or Ctrl and S, forms on `useReactiveForm`, so a colleague's save lands in untouched fields and a conflict offers "Take theirs" or "Save mine". Loading, empty and error states per section |

Server: `projects.preview` gained `changes`, `unchanged`, `pendingChanges` and `pendingAsksAgain` (`App\Actions\Publishing\DescribeChanges`, `PublishChangeData`, `PublishChangeType`). No migration, no schema change, nothing in the runtime.

## Checks

```
$ bin/gate
✓ oxlint  ✓ pint  ✓ oxfmt  ✓ phpstan  ✓ locales  ✓ typecheck  ✓ vitest  ✓ phpunit  ✓ types  ✓ generators
✓ gate green, except tests/Reactive: not run, REACTIVE_TEST_DB is unset. CI runs it against MySQL and Redis.
```

The gate ran three times on the final tree and was green twice. One run failed in PHPUnit on a kit test this branch does not touch (a reactive `notes` mutation, `assertJsonPath('mutationId', …)`); `php artisan test` alone then passed 572 of 572, and so did the next gate. `bin/gate --changed` fails pint on `public/index.php`, which this branch never changed; the full gate does not.

After `bun run build`:

| Script | Result |
| --- | --- |
| `bun tests/e2e/project.ts --screenshots` | 32 checks, green (new) |
| `bun tests/e2e/publish.ts` | 14 checks, green |
| `bun tests/e2e/managed.ts` | 18 checks, green |
| `bun tests/e2e/scan.ts` | 23 checks, green |
| `bun tests/e2e/shell.ts` | 20 checks, green |
| `bun tests/e2e/consent.ts` | 13 checks, green in 3 of 4 runs. One run stopped at the statistics: `consent:rollup --lag=0` counted one of the two records, in code this branch does not touch |
| `bun tests/e2e/installer.ts` | 19 checks, green |
| `bun tests/e2e/release.ts` | 21 checks, green (shared mode) |

publish, managed, scan, shell, consent, installer and release ran one commit before the final one; after them only `tests/e2e/project.ts` (one wait), this report and the status documents changed. The gate and `project.ts` ran on the final tree.

The steps of the older scripts that moved follow the new screens: a catalogue service with its own key goes through "Change details", a publish through the review dialog, and the wait after an approval now waits for the request to be gone, because the approval headline names the version too. `managed.ts` checks the refused measurement ID twice: the form stops it, and the same value posted to `/rq/mutate` answers 422.

`project.ts` in short: a new project says where it stands and what comes first; Google Analytics, the Meta pixel and YouTube are added by keyboard (0.6 to 1.6 s of machine time; the under-a-minute target is a person's), a wrong ID is stopped in the form; the first publish is reviewed and confirmed; a preset redraws the preview, Cmd+S saves, the publish button counts two changes; texts beside another language, saved for two languages at once; opt-out keeps the opt-in regions fixed and the summary says so, a region is picked by name; version 2 publishes without asking again; a colleague's save is met with a conflict notice; one click turns a finding into Hotjar; the vendor search; a client's person approves; German; no section scrolls sideways at 360 px.

New tests: `tests/Feature/Publishing/PublishChangesTest.php` (3), `tests/js/lib/publish-changes.test.ts` (3), `tests/js/lib/service-catalog.test.ts` (4).

## Screenshots

[project/](project/): 96 files, `<view>-<width>-<mode>.png` at 360, 768 and 1280 px in light and dark.

| View | What it shows |
| --- | --- |
| `overview`, `overview-new`, `overview-client` | a project with changes waiting, one whose banner is missing from its domain, and the request as a client's person sees it |
| `services`, `scripts`, `texts`, `texts-compare`, `theme`, `policy`, `tcf`, `scans`, `consent`, `settings` | every section |
| `add-service`, `add-service-configure`, `publish-review` | the catalogue, its second step with a wrong ID, and the review |

Every file was looked at, the phone widths in both modes side by side. Fixed on the way: the shared combobox printed "undefined" for an empty value, the status card showed "version 1" before an approval had finished (which also fooled the older scripts), a look preset left the theme form dirty after saving, the next steps showed to a client's person who cannot do them, on a phone the scan findings sat below the schedule and TCF service names were cut off, the catalogue highlight started on a service already added, and a long description scrolled inside its field.

## Not verified

- No pass with the `design-variants` skill and no rating by Mike: the workspace was built in one direction. The rules it follows are in [design](../../docs/design.md) as proposed.
- The install steps for WordPress, Shopify, Webflow and Google Tag Manager are written from those products' documented admin paths. Nobody followed them on a live site.
- Chromium only. No Safari or Firefox, no screen reader walkthrough. The preview's colour mode switch relies on the frame inheriting `color-scheme`, and growing text fields on `field-sizing`; elsewhere the fields keep a fixed height.
- TCF with the six vendors of the fixture list, not the real Global Vendor List.
- `tests/e2e/hosted.ts` and `tests/e2e/locales.ts` did not run; they touch none of the changed screens.
- `tests/Reactive` needs MySQL and Redis; the suite ran on SQLite.
- The gaps listed in the [milestone index](../../docs/milestones/README.md#known-gaps) under "Project workspace".
