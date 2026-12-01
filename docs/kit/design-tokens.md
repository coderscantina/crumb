# Design tokens

The app has one stylesheet that decides what is in front of what:
`resources/js/assets/css/app.css`. Every colour a component uses is a token
from it. A component never names a palette shade, so the whole look can be
retuned in that one file, per mode, per accent, without touching a `.vue`.

## The gray ramp

The grays are custom oklch, hue ~278, low chroma. The shell's surfaces live in
the two ends of the ramp, so those ends sit on a fine, perceptually even grid
and the middle, which only carries text, stays coarse.

| Region | Steps                                  | Grid            |
| ------ | -------------------------------------- | --------------- |
| light  | 25, 50, 75, 100, 125, 150, 175, 200    | 1.7 points of L |
| text   | 250, 300, 400, 500, 600, 700           | 6 points and up |
| dark   | 750, 800, 825, 850, 875, 900, 925, 950 | 2.75 points     |

| Step | L    | Hex     |     | Step | L     | Hex     |
| ---- | ---- | ------- | --- | ---- | ----- | ------- |
| 25   | 98.3 | #f9f9fb |     | 700  | 39.21 | #424553 |
| 50   | 96.6 | #f3f3f6 |     | 750  | 34.38 | #363846 |
| 75   | 94.9 | #edeef2 |     | 800  | 31.63 | #2f313c |
| 100  | 93.2 | #e7e8ee |     | 825  | 28.88 | #292a34 |
| 125  | 91.5 | #e1e2e9 |     | 850  | 26.13 | #23242b |
| 150  | 89.8 | #dcdde4 |     | 875  | 23.38 | #1c1d23 |
| 175  | 88.1 | #d6d7df |     | 900  | 20.63 | #16171b |
| 200  | 86.4 | #d0d2da |     | 925  | 17.89 | #111114 |
| 250  | 80.3 | #bcbecb |     | 950  | 15.15 | #0b0b0d |

The rule the ramp exists to serve: a rung and the fill or hairline that sits on
it are one grid step apart, so nothing in the shell jumps.

## The paper

Since the 2027 direction (docs/design.md, 2026-12-01) the shell is one sheet
of paper. The sidebar, the top bar, main, a card and a light-mode popover are
all `paper`; parts are told apart by hairlines at 8% ink, and only what floats
casts a shadow. Every grey the shell uses is ink mixed into paper in oklab
(`--ink-4` to `--ink-64`), so the two modes keep one set of proportions:

| Token     | Light     | Dark      |
| --------- | --------- | --------- |
| `--ink`   | `#0b0b0d` | `#ececee` |
| `--paper` | `#ffffff` | `#121214` |

| Rung | Role                                                   | Class                                             | Light | Dark   |
| ---- | ------------------------------------------------------ | ------------------------------------------------- | ----- | ------ |
| L0   | the sidebar, top bar, tab bar, drawer, auth brand half | `bg-sidebar`                                      | paper | paper  |
| L1   | main                                                   | `bg-surface`                                      | paper | paper  |
| L2   | a boxed block: Card, a boxed Table, Dialog, Sheet      | `bg-card border-border`                           | paper | paper  |
| L3   | floating: menu, select, tooltip, palette, toast        | `bg-popover border-popover-border shadow-soft-lg` | paper | 6% ink |
|      | the scrim under a dialog                               | `bg-overlay`                                      |       |        |

The sidebar has a hairline down its edge and the top bar one under it. The
phone's tab bar is solid paper with a hairline, no blur. Pick the rung by
nesting, not by taste: a menu that opens from a dialog is still `bg-popover`,
so in dark mode it reads as floating above the dialog.

A page of statistics (the dashboard, a project's statistics) goes one step
further and holds no cards at all: it calls `provideStatSheet()`
(`resources/js/composables/useStatSheet.ts`) and every `StatPanel` below it
becomes a section with a hairline above and a 13px muted heading.

## Shell geometry

The shell's sizes are tokens too, mapped to Tailwind utilities, so a
component never hard-codes one. `density: 'compact'` moves the geometry and
nothing else.

| Token                    | Utility             | Comfortable | Used for                                    |
| ------------------------ | ------------------- | ----------- | ------------------------------------------- |
| `--radius-control`       | `rounded-control`   | 8px         | buttons, fields, nav rows, the jump field   |
| `--radius-panel`         | `rounded-panel`     | 12px        | cards, boxed tables, the banner, list boxes |
| `--shell-control-height` | `h-shell-control`   | 38px        | the jump field                              |
| `--shell-row-height`     | `h-shell-row`       | 36px        | a sidebar row                               |
| `--shell-title-height`   | `min-h-shell-title` | 64px        | the page title row                          |
| `--shell-gutter-x`       | `px-shell-gutter-x` | 32px        | main's horizontal padding (16px phone)      |
| `--table-head-height`    | `h-table-head`      | 36px        | a table's header row                        |
| `--table-row-height`     | `h-table-row`       | 36px        | a table's body row (a minimum, not a cap)   |

`--radius` is 6px for small controls (`rounded-lg`), so a badge, a `kbd`
and a small button keep their scale inside an 8px control.

Type adds two tokens to Tailwind's scale: `text-list` (14px on 20px) for table
cells and the rows of a sheet, and `tracking-title` (-0.02em) for page and
dialog titles, which are 20px and 17px. The admin's font is Geist, self-hosted
from `public/fonts/geist/` with its OFL licence beside it; the banner keeps
the system stack.

## Navigation

The current page in a navigation list, the sidebar and the account nav alike,
is `bg-nav-active text-nav-active-foreground`: full ink on a 6% ink tint.
Hover only tints the row (`sidebar-accent` in the sidebar, `fill` in main)
and leaves the text alone, so the active row is the only one with the
strongest text. A highlighted item in a menu, a list box, the command palette
or the scope selector is `bg-secondary text-primary`, a neutral tint: the
accent is kept for what reaches visitors.

Cards and tables are `bg-panel border-panel-border`: the card tone and the
`border` hairline, in both modes.

## Fills

Controls are filled, not outlined. A button, a field, a select, the jump
field and a segmented track are all `fill`. A fill is not a rung; it sits on
the paper and tints it.

| Token         | Use                                                     | Light  | Dark    |
| ------------- | ------------------------------------------------------- | ------ | ------- |
| `fill`        | a control at rest, a field, a segmented track           | 4% ink | 4% ink  |
| `fill-strong` | one step up: hover, `kbd`, a badge on a chip            | 8% ink | 8% ink  |
| `secondary`   | a highlighted item in a menu, a list box or the palette | 6% ink | 12% ink |
| `input`       | a field's fill, the same as `fill`                      | 4% ink | 4% ink  |
| `elevated`    | the raised segment on a track, the switch thumb         | paper  | paper   |

`secondary` is 12% in dark mode because it has to show on the popover, which
is already 6%. The active segment sits above its track with `shadow-soft-sm`,
whose own hairline does the work now that `--raise` is transparent.

The one outlined control is `Button variant="outline"`: an inset hairline and
no fill, for a control that adds something (a filter, a segment) rather than
showing state.

## Hairlines

Four weights, weakest first. A component picks the weight by what the line has
to do.

| Token            | Use                                                    | Ink |
| ---------------- | ------------------------------------------------------ | --- |
| `border`         | a panel's edge, a row divider, the default             | 8%  |
| `popover-border` | the edge of something floating                         | 10% |
| `input-border`   | the edge a checkbox, radio or switch needs             | 14% |
| `border-strong`  | a line that carries alone: the rule under a table head | 14% |
| `sidebar-border` | the drawer and tab bar against main                    | 8%  |

A field has no edge: its fill is the edge, and the focus ring is the state.
Every field (input, textarea, select, combobox, tags, date, the OTP slot, an
`InputGroup`) takes the same focus: `ring-1 ring-ring`, flush on its own edge,
no offset. Buttons, checkboxes, switches and tabs keep the app's 2px offset
outline, because they have no fill edge to draw a ring on.
`input-border` is for the small controls that have no fill to speak of.

A page table sits on the paper: a quiet 13px header row over a
`border-strong` rule, rows divided by `border`, one hairline closing it, and
no column lines. A boxed table (inside a panel or a field editor) draws its
own hairline box. Below `sm` a page table stacks into records.

## Shadows

Nothing on the paper casts a shadow. `shadow-soft-sm` is the raised
segment's: an inset hairline (its drop is `--raise`, transparent), so the
selected segment of a track reads as lifted in both modes. `shadow-soft-lg`
is what makes a menu float: four layers reaching 24px. `shadow-soft` is kept
for a block raised on purpose.

## The scrim

Every modal surface dims the page with the same tone. `overlayClass` in
`resources/js/components/ui/overlay.ts` is that one string: `bg-overlay`, a
`backdrop-blur-xs`, and the fade. Dialog, alert dialog, scroll dialog and sheet
all import it, so opening a confirm from a dialog does not step the background
through two different greys. A surface that needs a different stacking order
merges over it (`cn(overlayClass, 'z-40')`) rather than writing its own.

## Utilities

Four things `app.css` adds that Tailwind does not ship, all of them for content
that scrolls or is still being written.

| Utility                             | What it does                                                                   |
| ----------------------------------- | ------------------------------------------------------------------------------ |
| `scroll-fade-x` / `scroll-fade-y`   | Fades an edge only while there is content past it, driven by a scroll timeline |
| `scrollbar-none` / `scrollbar-thin` | Hides the scrollbar, or keeps it out of the way                                |
| `scrollbar-gutter-stable`           | Reserves the track, so content does not shift when the bar appears             |
| `shimmer`                           | A highlight travelling across text whose value is still arriving               |

`shimmer` reads off `currentColor`, so it needs no colour of its own; it is
what an attachment mid-upload and a title a model is writing both use. Under
`prefers-reduced-motion` it stops, like everything else that moves.

## Text

Ink in three tones, and every tone clears 4.5:1 on paper and the fills it
can land on, in both modes. 44% ink was tried for `muted` and fell to 3.1:1.

| Token        | Use                          | Ink  |
| ------------ | ---------------------------- | ---- |
| `primary`    | a heading, a value, a name   | 100% |
| `foreground` | body                         | 64%  |
| `muted`      | a label, a hint, a timestamp | 56%  |

`muted` is a text colour. The fill it pairs with is `fill`.
`primary` is also the fill of the filled button, with `primary-foreground` as
its label. It is the loudest thing that does not reach visitors: a primary
action, an avatar, the team's initial, an unread count.

The sidebar carries the same two steps: `sidebar-foreground` is `foreground`
and `sidebar-muted` is `muted`.

## Accent

The accent is the one saturated colour, and it marks only what reaches
visitors: publish, approve, live. Teal `#0f6b5c` by default, `#63c7b2` in dark
mode with a near-black label. A user's preset (`data-accent`) or a team's
brand accent (`useBrand`) moves it; both keep working. It moves three tokens,
`accent`, `accent-hover` and `ring`.

Its label is `accent-foreground`, which is whichever of white and near-black
clears 4.5:1 on the fill. In light mode a preset's fill is the lightest step
of the hue that carries white (violet and rose at 600, blue, emerald and cyan
at 700), so the label is white. In dark mode the fill stays at 500 and the
label flips to near-black. Amber is the one hue white never sits on, so its
label is dark in both modes.

Hover goes darker in light mode and lighter in dark mode, because contrast
against the paper is what a hover has to keep.

## Charts

Charts take their colours from the series tokens, in fixed order: assign `series-1` to the first series, `series-2` to the second, and never pick one by rank or value. Accepted all is `series-1`, rejected all `series-2`, a choice per category `series-3`, everywhere. What is left over ("Other") is `series-other`, and grid lines are `series-grid`.

| Token          | Light     | Dark      |
| -------------- | --------- | --------- |
| `series-1`     | ink       | ink       |
| `series-2`     | `#a26a3c` | `#c8956a` |
| `series-3`     | 40% ink   | 46% ink   |
| `series-4`     | 64% ink   | 64% ink   |
| `series-other` | 14% ink   | 14% ink   |
| `series-grid`  | 6% ink    | 6% ink    |

Each of the first three keeps 3:1 against paper (`series-3` is 46% in dark mode because 40% falls to 2.6:1). A chart still names its series in words: the legend carries the name and the value, and the same numbers are in a table for screen readers. Text never takes a series colour. Sparklines are a plain 1.5px `series-1` line with no fill, and a change against the period before is never green or red (`ChangeIndicator`): ink, or muted when it is within a twentieth of the old value.

The stat components are in `resources/js/components/stats/`: `StatPanel`, `StatTile`, `ChangeIndicator`, `Sparkline`, `StackedBarChart`, `TrendChart` (both on `ChartFrame`), `DistributionList`, `MeterList` and `CalendarHeatmap`.

## Customising the real app

Everything above lives in three blocks of `app.css`:

- `@theme { ... }` is light mode and the defaults.
- `.dark { ... }` is dark mode.
- `html[data-accent='...']` is one block per accent, light and dark.

The paper and ink are two variables at the top of the `:root` and `.dark`
blocks that follow `@theme`; every surface, fill, hairline and text tone is a
mix of them, so changing either retunes the whole shell. The gray ramp stays
for the few places that still name it (`.inverse`). To add an accent, add its
two blocks, add the name to `accentColors` in
`resources/js/composables/useAccentColor.ts`, and give it a swatch there. The
inline script in `resources/views/app.blade.php` reads the same storage key
before first paint, so nothing else changes.

Two things are worth rechecking after any change: the `theme-color` meta tags
in `app.blade.php` and the manifest colours in `vite.config.ts` are the paper
in each mode (`#ffffff` light, `#121214` dark), and the contrast of
`foreground` and `muted` on paper and each fill, and of `accent-foreground` on
`accent` for every accent.
