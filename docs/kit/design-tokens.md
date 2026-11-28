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

## The ladder

Depth is a ladder with one rung per level of nesting. The frame sits furthest
back and the canvas is one rounded panel inset into it, 10px from the frame's
right and bottom edges, under the top bar. In light mode each rung is lighter
than the one it sits on, so a card is the lightest thing on the page; only
what floats casts a shadow.

| Rung | Role                                                              | Class                                             | Light    | Dark     |
| ---- | ----------------------------------------------------------------- | ------------------------------------------------- | -------- | -------- |
| L0   | the frame: sidebar, top bar, tab bar, drawer, the auth brand half | `bg-sidebar`                                      | gray-100 | gray-950 |
| L1   | the canvas: main                                                  | `bg-surface`                                      | gray-50  | gray-925 |
| L2   | a boxed block on the canvas: Card, Table, Dialog, Sheet           | `bg-card border-border`                           | white    | gray-925 |
| L3   | floating: menu, select, tooltip, palette, toast                   | `bg-popover border-popover-border shadow-soft-lg` | white    | gray-875 |
|      | the scrim under a dialog                                          | `bg-overlay`                                      |          |          |

Light climbs toward white: a gray-100 frame, a gray-50 canvas, white cards
with a hairline. Dark keeps the card at the canvas tone and leans on the
hairline alone.

The rule when building a screen: pick the rung by nesting, not by taste. A
table on the page is `bg-card`. A menu that opens from it is `bg-popover`. A
dialog is `bg-card` over the scrim, and the select inside it is `bg-popover`,
so the select still reads as floating above the dialog.

### The top bar is the frame

The top bar is a row of the frame above the canvas, with no edge and no blur
of its own: the canvas's rounded top edge is what separates them. The phone's
tab bar keeps a hairline, because there the canvas runs to the screen edge.
The tab bar's active pill is `bg-sidebar-accent`, the same tone the sidebar's
active row uses.

## Shell geometry

The shell's sizes are tokens too, mapped to Tailwind utilities, so a
component never hard-codes one. `density: 'compact'` moves the geometry and
nothing else.

| Token                    | Utility             | Comfortable | Used for                                     |
| ------------------------ | ------------------- | ----------- | -------------------------------------------- |
| `--radius-control`       | `rounded-control`   | 10px        | buttons, fields, nav rows, the jump field    |
| `--radius-panel`         | `rounded-panel`     | 14px        | cards, tables, the banner, list boxes        |
| `--radius-canvas`        | `rounded-canvas`    | 18px        | the canvas                                   |
| `--shell-canvas-inset`   | `*-shell-inset`     | 10px        | the gap between canvas and frame edge        |
| `--shell-control-height` | `h-shell-control`   | 38px        | the jump field                               |
| `--shell-row-height`     | `h-shell-row`       | 36px        | a sidebar row                                |
| `--shell-title-height`   | `min-h-shell-title` | 64px        | the page title row                           |
| `--shell-gutter-x`       | `px-shell-gutter-x` | 32px        | the canvas's horizontal padding (16px phone) |
| `--table-head-height`    | `h-table-head`      | 42px        | a table's header row                         |
| `--table-row-height`     | `h-table-row`       | 48px        | a table's body row (a minimum, not a cap)    |

`--radius` stays 8px for small controls (`rounded-lg`), so a badge, a `kbd`
and a small button keep their scale.

## Navigation

The current page in a navigation list, the sidebar and the account nav alike,
is `bg-nav-active text-nav-active-foreground`: a gray-175 tint with gray-900 text
in light mode, a gray-850 tint with white text in dark. Hover only tints the
row (`sidebar-accent` in the frame, `fill` on the canvas) and leaves the text
alone, so the active row is the only one with the strongest text.

Cards and tables are `bg-panel border-panel-border`: the card tone and the
`border` hairline, in both modes.

## Fills

Controls are filled, not outlined. A button, a field, a select, the jump
field and a segmented track are all `fill`. A fill is not a rung; it sits on
one and tints it. In light mode `fill` matches the frame's tone, so the top
bar swaps `fill` and `secondary` for `sidebar-accent` and its ghost buttons
still show a hover.

| Token         | Use                                                           | Light    | Dark     |
| ------------- | ------------------------------------------------------------- | -------- | -------- |
| `fill`        | a control at rest, a field, a table header, a segmented track | gray-100 | gray-900 |
| `fill-strong` | one step up: hover, `kbd`, a badge on a chip                  | gray-150 | gray-850 |
| `secondary`   | the hover of a flat item inside a menu                        | gray-100 | gray-800 |
| `input`       | a field's fill, the same as `fill`                            | gray-100 | gray-900 |
| `elevated`    | the raised segment on a track, the switch thumb               | white    | gray-925 |

In dark mode `fill` is the step between frame and canvas, so a control reads
as sunk into the canvas and lifted off the frame. `elevated` is the canvas
tone again: the active segment sits above its track with `shadow-soft-sm`,
which carries its own hairline, so it reads as raised without a lighter grey.
`secondary` stays at 800 because a hover inside a menu has to show on the
popover rung.

The one outlined control is `Button variant="outline"`: an inset hairline and
no fill, for a control that adds something (a filter, a segment) rather than
showing state.

## Hairlines

Four weights, weakest first. A component picks the weight by what the line has
to do.

| Token            | Use                                                   | Light    | Dark     |
| ---------------- | ----------------------------------------------------- | -------- | -------- |
| `popover-border` | the edge of something floating                        | gray-100 | gray-800 |
| `border`         | a panel's edge, a row and column divider, the default | gray-100 | gray-875 |
| `input-border`   | the edge a checkbox, radio or switch needs            | gray-200 | gray-750 |
| `border-strong`  | a line that carries alone: switch track               | gray-200 | gray-750 |
| `sidebar-border` | the drawer and tab bar against the canvas             | gray-150 | gray-900 |

A field has no edge: its fill is the edge, and the focus ring is the state.
Every field (input, textarea, select, combobox, tags, date, the OTP slot, an
`InputGroup`) takes the same focus: `ring-1 ring-ring`, flush on its own edge,
no offset. Buttons, checkboxes, switches and tabs keep the app's 2px offset
outline, because they have no fill edge to draw a ring on.
`input-border` is for the small controls that have no fill to speak of.

A table draws one hairline around itself, one between rows and one between
columns, and its header row is filled rather than ruled. Below `sm` a page
table stacks into records and drops the column lines.

## Shadows

Nothing on the canvas casts a shadow. `shadow-soft-sm` is the raised
segment's: a 2px drop plus an inset hairline, so the selected segment of a
track reads as lifted in both modes. `shadow-soft-lg` is what makes a menu
float: four layers reaching 24px. `shadow-soft` is kept for a block raised on
purpose.

## The banner edge

`border-accent-fade` is the lead banner's edge: the accent fading into the
hairline at 100°, one hue only. Put it on an element with
`border border-transparent`; the fill is the card rung, so the gradient shows
in the border box alone. The dashboard's first step uses it. One banner per
page, at most: it is the page's lead, and two leads is none.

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

Three steps, and every step clears 4.5:1 on every rung and fill it can land on.

| Token        | Use                          | Light    | Dark     |
| ------------ | ---------------------------- | -------- | -------- |
| `primary`    | a heading, a value, a name   | gray-900 | gray-50  |
| `foreground` | body                         | gray-700 | gray-300 |
| `muted`      | a label, a hint, a timestamp | gray-600 | gray-400 |

`muted` is a text colour. The fill it pairs with is `fill`.
`primary` is also the fill of the filled button, with `primary-foreground` as
its label. The filled button is deliberately the loudest thing on a light page:
it is the primary action, and the accent button is there for the case where the
app's colour should carry it instead.

The frame carries the same two steps: `sidebar-foreground` is `foreground` and
`sidebar-muted` is `muted`. Dark `sidebar-muted` used to be gray-500, which is
4.2:1 on the frame, and a 10px section label cannot afford that.

The tightest pairs, checked with WCAG on the oklch values:

| Pair                                          | Ratio |
| --------------------------------------------- | ----- |
| light `muted` on `fill`                       | 5.71  |
| light `muted` on `fill-strong`                | 5.43  |
| light `sidebar-muted` on `sidebar-accent`     | 5.15  |
| dark `muted` on `fill`                        | 5.55  |
| dark `muted` on `fill-strong`                 | 4.82  |
| dark `muted` on `popover`                     | 5.20  |
| dark `sidebar-muted` on `sidebar`             | 6.10  |
| dark `sidebar-muted` on `sidebar-accent`      | 5.55  |
| light `nav-active-foreground` on `nav-active` | 14.46 |
| dark `nav-active-foreground` on `nav-active`  | 15.50 |

## Accent

The accent is the one saturated colour: the primary action, the focus ring,
selection, the checked state. It moves three tokens, `accent`,
`accent-hover` and `ring`, and everything that is "the app's colour" reads
one of those.

Its label is `accent-foreground`, which is whichever of white and near-black
clears 4.5:1 on the fill. In light mode the fill is the lightest step of the
hue that carries white (violet and rose at 600, blue, emerald and cyan at
700), so the label is white. In dark mode the fill stays at 500 and the label
flips to gray-950: white on any 500 is about 3:1, and dulling the fill to fix
that is worse than flipping the label. Amber is the one hue white never sits
on, so its label is dark in both modes.

Hover goes darker in light mode and lighter in dark mode, because contrast
against the surface is what a hover has to keep. The dark ring is the 400,
because the 500 on gray-900 is a 3:1 ring and a ring that faint is the reason
focus is hard to see.

## Charts

Charts take their colours from the series tokens, in fixed order: assign `series-1` to the first series, `series-2` to the second, and never pick one by rank or value. A chart of one thing uses `series-1` alone. What is left over ("Other", a comparison line) is `series-other`, and grid lines are `series-grid`.

| Token          | Light    | Dark     |
| -------------- | -------- | -------- |
| `series-1`     | #257de0  | #338ced  |
| `series-2`     | #f47230  | #e76624  |
| `series-3`     | #00b894  | #00a888  |
| `series-4`     | #f2a600  | #d28e05  |
| `series-other` | gray-250 | gray-600 |
| `series-grid`  | gray-100 | gray-875 |

The four pass the colour-blind separation check on the card rung in both modes (worst neighbouring pair ΔE 11.8 light, 11.1 dark under protanopia, target 8), and the first three pass it for every pair. In light mode `series-2` to `series-4` are below 3:1 against white, so a chart always names its series in words: the legend carries the name and the value, and the same numbers are in a table for screen readers. Text never takes a series colour.

The stat components are in `resources/js/components/stats/`: `StatPanel`, `StatTile`, `ChangeIndicator`, `Sparkline`, `StackedBarChart`, `TrendChart` (both on `ChartFrame`), `DistributionList`, `MeterList` and `CalendarHeatmap`.

## Customising the real app

Everything above lives in three blocks of `app.css`:

- `@theme { ... }` is light mode and the defaults.
- `.dark { ... }` is dark mode.
- `html[data-accent='...']` is one block per accent, light and dark.

To retheme, change the palette rows at the top of `@theme` (the `--color-gray-*`
and `--color-blue-*` ramps) and leave the ladder alone: the rungs name palette
steps, so a new gray ramp moves every surface at once. To add an accent, add
its two blocks, add the name to `accentColors` in
`resources/js/composables/useAccentColor.ts`, and give it a swatch there. The
inline script in `resources/views/app.blade.php` reads the same storage key
before first paint, so nothing else changes.

Two things are worth rechecking after any change: the `theme-color` meta tags
in `app.blade.php` and the manifest colours in `vite.config.ts` are the hex of
the frame rung in each mode (`#f3f3f6` light, `#0b0b0d` dark), because the
top bar and the status bar above it are the frame, and the
contrast pairs in the tables above. A quick check is the WCAG ratio of
`foreground` and `muted` on each rung and fill, and of `accent-foreground` on
`accent` for all six accents.
