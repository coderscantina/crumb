# Milestone 03: Banner runtime

## Outcome

A site that embeds a published config file gets a fast, accessible banner that blocks scripts and iframes until consent, sets Consent Mode v2 signals, and remembers the choice.

## Dependencies and ownership

Requires 01. Runs in parallel with 02. Runtime owns `packages/runtime/` except `src/contract.ts` and `src/tcf/`.

## Work

1. Loader: read inline config, read stored state, decide whether to show the banner, apply Consent Mode v2 defaults before any Google tag.
2. Blocking: `type="text/plain"` scripts and `data-src` iframes per category, a MutationObserver for late tags, click-to-load placeholders.
3. Banner UI chunk: bar, box, modal and inline layouts, tokens, scoped custom CSS, the settings layer, locale loading.
4. Modes and geo: opt-in and opt-out, region overrides, GPC, re-ask rules ([consent model](../contracts/consent-model.md)).
5. Public API: open settings, read state, accept or reject programmatically (used by the scanner), events.
6. Consent beacon via `sendBeacon`.
7. Size budget, long-task and CLS checks, axe tests, in the package's check script. Design pass with `design-variants`.

## Acceptance criteria

- All fixture configs work on the fixture sites in Playwright: nothing non-necessary loads before consent, everything accepted loads after.
- Loader under 6 KB gzipped, enforced by a check that fails the build.
- axe reports no WCAG 2.2 AA violations; the banner works by keyboard alone.
- Screenshots of every layout in light and dark at 360 and 1280 px.

## Evidence and handoff

Report and screenshots in `evidence/m03-runtime.md` and `evidence/m03/`. Consumed by 04, 06, 07.
