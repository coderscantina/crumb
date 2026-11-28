# Milestone 08 evidence: 24 locales and the translation pipeline

Run on 2026-11-28 on branch `m08-locales`, based on `5887064` (`integration` with milestones 01 to 04). The numbers below were taken at `6dcf8fd`; the commit that holds this report differs from it only by this report.

Machine: Apple M1 Pro (arm64), macOS 27.2.1. Versions: PHP 8.5.13 (CLI), Composer 2.11.3, bun 1.4.5, Playwright 1.65.1 with Chromium, SQLite for the end-to-end run. No OpenRouter key: every AI call in the tests goes to kit's `FakeAiDriver`.

## What exists

- `locales/de.json` and `locales/en.json`: new source drafts of the banner, category and service texts. GDPR and ePrivacy aware: consent is voluntary, reject as easy as accept, change or withdraw at any time, third-party providers named, no pre-ticked or nudging wording. Both say `"reviewed": false`. Not legal copy until a lawyer reviews them.
- 22 translations (`bg cs da el es et fi fr ga hr hu it lt lv mt nl pl pt ro sk sl sv`), drafted by Claude (claude-opus-5-5) from the DE and EN source. Every text carries `review.<path> = { state: "ai-draft", revision }`. No person has checked them, no lawyer reviewed them, all say `"reviewed": false`.
- Source revision per text: the first 12 hex digits of `sha256(de + "\0" + en)`. Changing the DE or EN text makes every translation of that text stale. The stale flag is computed (`App\Support\Translations`), never stored. Format and workflow: [locales/README.md](../locales/README.md).
- `php artisan locales:check`: all 24 locales exist, every one has every text of `en.json` with the same `{placeholders}`, every translated text has a valid review entry. Stale texts are listed and pass. It is a step in `bin/gate` and a PHPUnit test, so CI runs it too.
- AI action `translations.draft` (`app/Ai/Actions/DraftTranslation.php`) on kit's AI layer: JSON answer, temperature 0.2, source texts fenced through `Prompt::with()`. `App\Actions\Locales\DraftLocale` sends only stale texts, drops answers that are empty or change placeholders, and stores the rest as `ai-draft` with the current revision.
- Translation editor at `/translations` (list of 24 with draft, checked and stale counts) and `/translations/<locale>` (DE, EN and the translation side by side, filter "To check", tick "Checked", save, "Draft stale texts" when AI is configured). REST: `GET /api/translations`, `GET|PUT /api/translations/{locale}`, `POST /api/translations/{locale}/draft` (AI rate limiter). Needs the new ability `locales.manage`, which no role grants, so only `is_root` gets in. Writes also need `CRUMB_LOCALES_EDITABLE` (default true only with `APP_ENV=local`), because the editor writes `locales/*.json`.
- Admin UI translations: `lang/de` complete against `lang/en` (validation, passwords and pagination were still English); new `lang/*/translations.php`; the Vue messages for the editor and the 24 language names in `resources/js/i18n/{en,de}.json`.

No database tables: review state lives in the locale files, so nothing was added to `create_app_tables`.

## Acceptance criteria

### Every key exists in all 24 locales, checked in the gate

```
$ php artisan locales:check
   INFO  24 locales, 35 texts each, every placeholder and review entry in place.

$ bin/gate
✓ oxlint 0s
✓ pint 1s
✓ oxfmt 2s
✓ phpstan 2s
✓ locales 0s
✓ typecheck 5s
✓ vitest 6s
✓ phpunit 15s
✓ types 0s
✓ generators 18s

✓ gate green, except tests/Reactive: not run, REACTIVE_TEST_DB is unset. CI runs it against MySQL and Redis.
```

`StaleTranslationsTest::the_check_fails_on_a_missing_text_or_a_lost_placeholder` shows the check failing on a removed `banner.imprint` and a lost `{service}`. `ShippedSourcesTest` now expects exactly the 24 locales of `$defs/Locale` and compiles a project with all 16 catalogue services into schema-valid files.

### Changing a DE source key marks its translations stale

`tests/Feature/Locales/StaleTranslationsTest.php`:

- `changing_a_de_source_text_marks_its_translations_stale_and_nothing_else`: on a copy of `locales/`, DE `banner.rejectAll` changes; in each of the 22 translations exactly `banner.rejectAll` is stale, and `locales:check` lists `fr: 1 stale: banner.rejectAll` and passes.
- `writing_a_text_records_its_state_and_the_current_source_revision`: an EN change, then a checked FR text; FR is current again, ES still stale.

`TranslationEditorTest` covers the same through the API: checking a stale text clears it, drafting sends only stale texts.

### The banner renders in each locale on the fixture site without overflow at 360 px

```
$ bun run build && bun tests/e2e/locales.ts
✓ published one project with every locale (…)
✓ 24 published locale files validate against the schema
✓ bg: the banner shows the bg title
✓ bg: no overflow in the first layer
✓ bg: no overflow in the settings layer
✓ bg: the placeholder names YouTube and fits its frame
… the same four lines for each of the 24 locales, 100 ✓ in all …
✓ editor screenshots in …/evidence/m08
! de first layer: "Alle ablehnen" 143×44 px, "Alle akzeptieren" 143×60 px
! de settings layer: "Alle ablehnen" 143×44 px, "Alle akzeptieren" 143×60 px
! el first layer: "Απόρριψη όλων" 143×60 px, "Αποδοχή όλων" 143×44 px
! el settings layer: (same)
! et first layer: "Keeldu kõigist" 143×44 px, "Nõustu kõigiga" 143×60 px
! et settings layer: (same)
! nl first layer: "Alles weigeren" 143×44 px, "Alles accepteren" 143×60 px
! nl settings layer: (same)
! sk first layer: "Odmietnuť všetko" 143×60 px, "Prijať všetko" 143×44 px
! sk settings layer: (same)

✓ the banner renders in all 24 locales at 360 px without overflow
```

The script publishes one project with all 24 locales, GA4, the ads tag and YouTube through the real publish pipeline (shared mode, SQLite), then loads the fixture blog with the real runtime build in Chromium at 360×780 once per locale, the page's `lang` set to the locale. It checks every box in the banner's shadow root stays inside the viewport and no text leaf is wider than its box, in the first layer and the settings layer, and that the click-to-load placeholder fits its frame. The blog embeds a fixed 560 px iframe; the script adds `iframe { max-width: 100% }` as a responsive site would. Ran three times: the first two flagged the settings header, where the runtime lets the × button bleed into the padding on purpose, so the check now looks at text leaves only; the third run is the one in `evidence/m08/`.

Screenshots, all of which I looked at as contact sheets: `banner-<locale>-360.png`, `settings-<locale>-360.png`, `placeholder-<locale>-360.png` for all 24.

Findings for the runtime (not fixed here, packages/runtime is not mine): no text overflows, and reject and accept have the same width everywhere. In de, el, et, nl and sk one of the two labels wraps to two lines at 360 px and the other does not, so the buttons differ in height (44 vs 60 px). `docs/design.md` asks for the same size. `align-items: stretch` on `.actions` would likely fix it; the parallel fix for `min-width: 0` on `.button` may change these numbers. In bg and ga both labels wrap, so they match.

### Cross-team tests on the new endpoints

`tests/Feature/Locales/TranslationEditorTest.php` (8 tests, 11 runs): root lists and reads; an owner of a team gets 403 on list, show, check and draft and the files stay unchanged (data provider over the four calls); a non-root owner calling `translations.draft` through `/api/ai/stream` gets 403. The texts belong to the platform, not a team, so the cross-team case is "no team can read or write them". Also: placeholders and unknown paths are 422, `CRUMB_LOCALES_EDITABLE=false` refuses writes with 403, drafting with nothing stale is 422, without a provider key 503 `not_configured`, the prompt carries the DE text fenced and not in the system message, and the action knows all 22 target languages.

### Editor screenshots at 360 and 1280 px in light and dark

`evidence/m08/translations-{360,1280}-{light,dark}.png` (list) and `translation-hu-{360,1280}-{light,dark}.png` (Hungarian editor with one text edited and ticked). Looked at all eight. The first pass showed the sticky save button covering the last text at 1280 px; it moved into the page actions.

## Other checks

| Command | Result |
| --- | --- |
| `bin/smoke-shared-host` after `bun run build` | green |
| `bun run check` in `packages/fixtures` | exit 0 |
| `bun run check` in `packages/runtime` | exit 0, 0 failures |
| `php artisan test tests/Feature/Locales` | 16 runs green |
| `bunx vitest run tests/js/pages/translations tests/js/i18n` | 4 tests green |

## Not verified

- No person has checked any of the 22 translations. That check is Mike's to arrange.
- No lawyer has reviewed the DE and EN texts.
- The AI action never ran against OpenRouter (no key, and the task forbids calling it). Prompt quality and JSON reliability of a real model are unmeasured.
- Maltese and Irish are the drafts I am least sure of; Maltese keeps the English "Settings", which is common usage there but worth a native check.
- `tests/Reactive` did not run (no `REACTIVE_TEST_DB`); nothing here touches the reactive layer.
- The editor's draft button was only exercised in tests: without a key the UI hides it.
