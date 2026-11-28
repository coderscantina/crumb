# Milestone 03 evidence: banner runtime

Run on 2026-11-28 on branch `m03-runtime`, based on `99e542c` (milestone 01). The commit that holds this report contains the code it describes; the numbers below were taken at `fa678bc`, which differs from it only by this report.

Machine: Apple Silicon (arm64), macOS 27.2.1. Versions: bun 1.4.5, git 2.56.1, TypeScript 7.0.2, Playwright 1.65.1 with Chrome Headless Shell 159.0.8154.6, axe-core 4.14.1 through @axe-core/playwright 4.14.1.

## What exists

- [packages/runtime](../packages/runtime/README.md): `@crumb-consent/runtime`, MIT. The loader (`src/loader.ts` with `blocking.ts`, `consent-mode.ts`, `policy.ts`, `state.ts`, `erase.ts`), the UI chunk (`src/ui/`), the build, the budget report, the screenshot script, unit tests and Chromium tests against the fixture sites.
- The published project file is `self.crumbConfig=<config>;` followed by `dist/loader.js`, the same shape the fixture stub used. `dist/crumb-ui.<hash>.js` is published beside it and loaded only when there is something to show.
- Additive fixture server options in `packages/fixtures/src/server.ts`: `assets`, `region` (plays an edge function), `lookupRegion`, CORS on locale files and immutable caching of versioned files.
- Schema addition: optional `banner.privacyPolicy` and `banner.imprint` link labels in `LocaleFile`, schema major still 1. Fixture locale files carry the privacy policy label.

## Acceptance criteria

### All fixture configs work on the fixture sites: nothing non-necessary before consent, everything accepted after

The fixture server publishes the real runtime instead of the stub, then `referenceScan` runs every deployment's job and `compareScans` checks it against `expected/`:

```
$ cd packages/runtime && bun test --timeout 60000 test/browser/fixtures.test.ts
(pass) shop.localhost scans as expected
(pass) blog.localhost scans as expected
(pass) blog-tcf.localhost scans as expected
(pass) every accept-all beacon the scans sent is valid
```

No differences, the same as the stub. Negative check: with the insertion patches switched off, the shop scan reports `_fbp` and `pixel.localhost` in the no-consent pass, so the test catches a runtime that lets the late-injected pixel through.

`test/browser/consent.test.ts` (15 tests) covers what the scans don't:

- Accept all, Reject all and the settings layer, each with the beacon the fixture server received: valid against `$defs/Beacon`, consent ID equal to the stored one.
- Consent Mode: the first `dataLayer` entry is `consent default` with every signal denied, then `consent update` grants `analytics_storage` after accepting analytics.
- Opt-out with an edge region signal `US-CA` on the blog: functional and analytics run before a choice, the YouTube iframe stays blocked, the notice offers Reject all and Close.
- Opt-out plus GPC: no `_ga`, no banner, one beacon equal to `beacons/opt-out-us-ca-gpc.json` except the consent ID.
- The region lookup decides when there is no edge signal; a region without an override (`AT`) uses the default mode; GPC in an opt-in region changes nothing.
- Re-ask with Playwright's clock: no banner 181 days after a reject, the banner at 182 days. A stored state with an older scope version asks again with everything off.
- Click-to-load loads the iframe and its cookies without storing a choice or sending a beacon; an iframe added later without markup is blocked by host; a revoke deletes `_ga` and `_ga_FIXTURE` and reloads.
- `crumb.open()` for a returning visitor and the `crumb:change` event.

### Loader under 6 KB gzipped, enforced by a check that fails the build

```
$ cd packages/runtime && bun run budget
Sizes, gzipped (level 9)
  loader          3151 B of 6144 B budget (agreed)  ok
  UI chunk        3793 B of 10240 B target (proposed)  ok
  project file    3510 B with configs/opt-in-eu.json
  project file    3665 B with configs/tcf.json
  project file    3554 B with configs/opt-out-us-ca.json
```

`bun run budget` exits 1 when the loader is over budget. Checked by lowering the budget to 3000 B: the line reads `OVER` and the exit code is 1. `bun run check` includes it.

### axe reports no WCAG 2.2 AA violations; the banner works by keyboard alone

`test/browser/a11y.test.ts` (18 tests), axe tags `wcag2a`, `wcag2aa`, `wcag21a`, `wcag21aa`, `wcag22aa`, after the entrance animation has finished:

- Bar, box, modal and inline, light and dark, each on the first layer and then with the settings layer open and a service list expanded: no violations. The blog-tcf theme (fixed dark palette) and the blog theme (custom primary): no violations.
- Guardrails: Reject all and Accept all have the same size, font size, weight, text, background and border colours in all four layouts. With `prefers-reduced-motion: reduce` there is no animation.
- Keyboard only: the box is the first Tab stop on the page; Settings, Space on a switch and Save choices work by keys; Escape in the settings layer returns to the first layer with focus on Settings; the modal keeps focus inside (Tab leaves only to the browser's own controls) and Escape makes no choice; the placeholder button works with Enter.

### Screenshots of every layout in light and dark at 360 and 1280 px

[evidence/m03/](m03/): `bar`, `bar-top`, `box`, `modal`, `inline`, `settings`, `opt-out-notice` and `placeholder`, each `-360-` and `-1280-`, `light` and `dark`, 32 files, made by `bun run screenshots`. Looked at all of them. The opt-out notice stays light in dark mode because the blog config sets a primary colour, which fixes the palette. The blog's 560 px iframe is wider than a 360 px viewport; that is the fixture's markup.

## Proposed targets (decision 0015), measured, not enforced

| Target | Result |
| --- | --- |
| UI chunk under 10 KB gzipped | 3,793 B |
| Returning visitor, one request of about 2 KB | 1 request: the 105 B pointer redirect. The versioned project file (3.5 KB gzipped) comes from the browser cache. With an edge region signal the pointer answers with the whole project file instead, so about 3.5 KB |
| CLS 0 from the banner | 0.0000 for box, bar, modal and inline at 360 px, and for the bar with a click-to-load placeholder |
| No task over 50 ms at 4x CPU throttling | 0 long tasks. Longest main-thread task on the page, runtime included: box 31 ms, bar 32 ms, modal 31 ms, inline 48 ms, blog post with placeholder 21 ms. Inline is close to the line; it renders the category list on the first layer |

Request count on a first visit to the shop (opt-in, Chromium cache on): pointer, project file, locale file, UI chunk, all on the crumb host. Before this milestone the stub made two (pointer and project file, 1,138 B gzipped stub). What each addition is for:

- Loader, 3,151 B gzipped: reading the config and the stored choice, Consent Mode defaults before any Google tag, blocking by markup and by host (insertion patches and a MutationObserver), mode and region resolution including the 30 EEA countries (60 bytes), GPC, re-ask, cookie cleanup on revoke, the API and the beacon.
- Locale file: texts are not inlined by contract. Loaded only with the UI.
- UI chunk: loaded only without a valid stored choice, on `crumb.open()`, or when a blocked iframe needs a placeholder.
- Region lookup: one more request, only on projects with region overrides, without an edge signal, and only when the banner must ask.
- Beacon: one per choice.

## Design pass

The `design-variants` skill produced three default looks, built on the real runtime with fixture texts, rated on a private page: [rating page](https://claude.ai/artifact/8NfLASyBFniH5M5vdHZfAd). Contact sheets in [evidence/m03/variants/](m03/variants/), shot list in `variants/shots.json`.

| Variant | Axis | Status |
| --- | --- | --- |
| Ink | Both choices filled in the text colour (ink on white, light on near-black in dark mode); settings as an underlined text button; 6 px radius, squared switch tracks | Recommended and built as the default. Awaiting Mike's rating |
| Outline | Both choices outlined | Awaiting Mike's rating |
| Accent | Both choices filled in teal `#0f6b5c` (`#63c7b2` in dark) | Awaiting Mike's rating |

Why Ink: it carries no colour of its own, so it sits on any client site until the agency sets the client's primary colour; it has the strongest contrast for the two equal choices; and in the settings layer Save choices stays visibly quieter than the two main choices, which Outline loses. Accent adds a brand colour that competes with the client's. Nothing is written into the design document's settled rules until Mike rates.

Defaults avoided: white rather than cream, 6 px radius rather than pills, system font, no monospace labels, no italic accents, no numbered labels.

## Not verified

- Chromium only. Firefox and WebKit don't resolve `*.localhost` by themselves, and `closedby="none"` on the modal first layer is not in every browser: where it is missing, repeated Escape may close the modal without a choice, and the banner returns on the next page view.
- No real Google tag read the Consent Mode signals; the tests read the `dataLayer` entries.
- No real CDN edge function and no control-plane lookup endpoint exist yet; both were played by the fixture server.
- No screen reader walkthrough; axe and keyboard only.
- The fast 4G network profile was not applied; only 4x CPU throttling. The longest-task numbers are page-wide, not attributed to the runtime.
- Blocking of unmarked scripts the parser inserts, and of iframes inserted through `innerHTML`, is best effort and has no test.
- The ITP limits on script-set cookies and storage in Safari.
- TCF: no `__tcfapi` stub yet; beacons carry `tcString: null`.
