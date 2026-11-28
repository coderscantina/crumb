# Evidence: managed scripts and the cookie information embed

Run on 2026-11-28 on branch `ux-scripts-embed`, based on `b198bcf` (`integration`). The numbers below were taken on the tree this report is committed with.

Machine: Apple M1 Pro (arm64), macOS 27.2.1. Versions: PHP 8.5.13 (CLI), bun 1.4.5, Playwright 1.65.1 with Chromium, SQLite for the end-to-end runs. No vendor account and no real vendor tag: Google's host is answered by the fixture's fake gtag.js.

## What exists

- 33 script templates in `resources/catalog/scripts`, each with the vendor page its code was taken from ([managed scripts](../docs/managed-scripts.md#shipped-templates)). 18 more services in `resources/catalog/services.json` (34 in all), with first-party cookies from the pinned Open Cookie Database, and their descriptions in all 24 locales.
- `Config.scripts` and `$defs/ManagedScript` in `docs/contracts/schema.v1.json`, nine optional labels in `LocaleFile.banner`. Schema major 1. `contract.ts` regenerated.
- Runtime: the loader adds a managed script once its service is allowed. A third lazy chunk, `crumb-cookies.<hash>.js`, renders `<div data-crumb-cookies></div>`.
- App: `managed_scripts` in `create_app_tables`, the model, `managedScripts.list`, `.templates`, `.create`, `.update`, `.delete`, parameters checked against the template, the compile into the published config, the new chunk published with every project.
- Admin: a Scripts tab and the cookie information snippet in the project page, plain. Screenshots in [ux/admin](ux/admin/).
- Fixtures: the deployment `managed.localhost` (site `managed`, config `managed-scripts`) with its scan job and expected result, and an invalid config with both `src` and `inline`.

## Runtime sizes and requests

Gzipped at level 9, from `bun run budget`.

| File | Before | After | Why |
| --- | --- | --- | --- |
| Loader (every page view) | 3,287 B | 3,444 B | 92 B to add managed scripts, 65 B to look for the embed element and load its chunk. Target under 4,096 B |
| UI chunk | 4,404 B | 4,420 B | Its token helpers moved to a module the new chunk shares; same code, another order in the bundle |
| TCF module | 4,046 B | 4,046 B | Unchanged |
| Cookie information chunk | none | 2,395 B | New. Loaded only on pages with the element |
| Project file, `managed-scripts` fixture | none | 4,138 B | The loader plus a config with three managed script entries (GA4 tag and init, Meta pixel) |

Requests to the crumb host, Chromium cache on:

| Visit | Before | After |
| --- | --- | --- |
| First visit, no embed | pointer, project file, locale file, UI chunk | The same four |
| Returning visitor, no embed | pointer (project file from cache) | The same |
| Returning visitor on a page with the embed | not possible | pointer, locale file, cookie information chunk |
| Consenting visitor with managed scripts | not possible | No request to crumb beyond the above; the vendors' own tags load |

Managed scripts add no request: they ride in the project file, which is cached forever per version. The embed adds two requests, on pages that contain the element only.

Main thread at 4x CPU throttling and fast 4G, first visit: no task over 50 ms and CLS 0 in all seven measured cases, the privacy policy page with banner and embed included (longest task 31 to 33 ms over three runs).

## Checks

| Command | Result |
| --- | --- |
| `bin/gate` | green: oxlint, pint, oxfmt, phpstan, locales, typecheck, vitest, phpunit, types, generators. `tests/Reactive` not run (`REACTIVE_TEST_DB` unset), as on `integration` |
| `php artisan locales:check` | 24 locales, 62 texts each (was 35), nothing stale |
| `bun run check` in `packages/fixtures` | 32 fixtures, 0 problems; four deployments scan as expected with the stub |
| `bun run check` in `packages/runtime` | typecheck, unit tests, browser tests (the four deployments with the real runtime, 4 managed script tests, 11 cookie information tests with axe on three presets in light and dark at 360 px), budget |
| `bun run check` in `packages/scanner` | green; actionlint is not installed here, so the Action template was not linted |
| `bun tests/e2e/publish.ts` | green |
| `bun tests/e2e/scan.ts` | green, the worker and the Cloudflare driver find the expected result on `managed.localhost` too |
| `bun tests/e2e/managed.ts` | 17 checks green |
| `bin/smoke-shared-host` | green |

`bun tests/e2e/managed.ts` in short: a measurement ID with a quote in it is refused; the script is listed and its catalogue service came along; the published config validates and carries the tag; before a choice the tag is not in the page and not requested; after Accept all it is requested once with the Consent Mode update ahead of its `config`; the privacy policy lists the cookies with retention, the vendor, the consent ID and the date; revoking in the settings reloads the page without the tag and deletes `_ga`.

## Screenshots

- [ux/embed](ux/embed/): the cookie information in Ink, Outline and Accent, light and dark, at 360 and 1280 px (12 files, `bun run screenshots --embed` in `packages/runtime`). Looked at: text contrast holds in both schemes, the tables line up across services at 1280 px and fit without scrolling at 360 px, the button follows the preset.
- [ux/admin](ux/admin/): the Scripts tab, the template dialog and the overview with the snippet (`bun tests/e2e/managed.ts --screenshots`).

## Not verified

- No real vendor tag ran, and no template was tried against a real vendor account. 32 of the 33 templates are checked only for their patterns and the shape of what they render.
- Three templates are not the vendor's dashboard snippet, which is shown only to signed-in customers: Hotjar, Tawk.to and Reddit ([managed scripts](../docs/managed-scripts.md#shipped-templates)).
- The 22 translations of the new labels and descriptions are AI drafts, like the rest. The DE and EN texts are new source texts and wait for Mike.
- Chromium only. No screen reader walkthrough of the embed.
- The gaps listed in the [milestone index](../docs/milestones/README.md#known-gaps) under "Scripts and embed".
