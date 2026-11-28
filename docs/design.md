# Design

Owns the visual rules for the banner and the admin.

## Brand

- The mark is in `brand/`: `favicon.svg` (light mark on a black tile), `mark-on-light.svg`, `mark-on-dark.svg`, and the source `logo.ai`.
- Brand colours: ink `#0b0b0d` and paper `#fbfaf6`. Accent colours are picked in the first design pass.

## Admin

- Kit's design tokens and component library (Tailwind 4, reka-ui) and the `app-design` skill. Colour is a token, never a palette shade.
- Light and dark mode, following the system by default.
- Widths checked at 360, 768 and 1280 px.
- Screenshots for evidence in both modes.
- Statistics: every block is a `StatPanel` with the same header. A tile puts the quiet label above the figure. A chart's legend is also its readout, so nothing floats over the marks. Accepted all is `series-1`, rejected all `series-2`, a choice per category `series-3`, everywhere. A change against the period before is green or red by what it means (a rising reject rate is red), and muted when it is within a twentieth of the old value or says nothing about good or bad (volume, GPC). The period is one choice for the whole app, in the title row. Chart text is 13 px like b10cks, not the 15 px body.
- Project workspace, as built in the polish pass of 2026-11-28 and not yet rated by Mike: every block is a `StatPanel` or the same card (hairline, 52 px header), 12 px apart, as on the dashboard. A section's main action sits in the page title row in the strongest ink, and the publish review in the accent to its right, so the accent stays the one way to visitors. Editors save through one bar (`EditorBar`): the last row of the form at rest, held at the bottom of the canvas once something is edited, with Cmd or Ctrl and S. What waits to go live is written as sentences, never as a diff of fields. A healthy state is a check and its words; amber and red are for a request that waits, a blocked publish and scan violations. Tabs that swap text of different length reserve the tallest (install steps), so switching moves nothing.

## Banner

- Layouts: bar, box, modal, inline. Positions per layout: top or bottom for bar, the four corners or centre for box.
- Themeable through tokens only: colours (background, text, primary, secondary, border) with optional dark mode colours, button style (filled or outline), font stack (system fonts by default), radius, spacing, shadow, position. A scoped custom CSS field covers the rest.
- Guardrails the editor enforces and the runtime keeps: "Reject all" and "Accept all" on the first layer with the same size, weight and contrast; text contrast at least 4.5:1; focus rings stay visible; no animation with `prefers-reduced-motion`.
- The banner never shifts page layout. It overlays and reserves no space.
- Click-to-load placeholders follow the banner theme. So does the cookie information a privacy policy page embeds: the same tokens, dark colours and button style, as one bordered block in the page's flow.
- The default look gets a design pass with the `design-variants` skill before milestone 03 closes. It avoids the generic defaults: cream backgrounds, pill buttons, monospace labels.

## Settled rules

The `design-variants` skill adds rules here: the rule, the date, and the rejected variants with the reason each lost.

- 2026-11-28: Ink is the default banner look: both main choices filled in the text colour. Outline (both main choices outlined) and Accent (both filled in teal `#0f6b5c`, `#63c7b2` in dark mode) ship as presets in the theme editor. Mike rated all three 9 of 10, so none was rejected. Screenshots: [evidence/release/presets/](../evidence/release/presets/).
- 2026-11-28: The admin shell has three places, and the sidebar shows the navigation of the one the user is in: the team, a project (`/projects/:id/<section>`), settings (`/settings/*`). A place other than the team starts with one row that leads out of it. Not built: a tab strip inside the project page (no deep links, no room for more sections) and a second navigation column inside the canvas for settings (two navigations at 360 px).
- 2026-11-28: Scope is one control at the left end of the top bar: the team's initial on the accent, then team, client and project as a trail, the last part in the strongest ink. Narrow bars drop the trail from the front, so the deepest part always shows. Its list, the command palette and every menu highlight with the accent, as kit's floating lists do.
- 2026-11-28: The project's own settings are labelled "Project settings", never "Settings": that word belongs to the settings area.
- 2026-11-28: A page title row inside a project is the section's name, with the project's domains as its one line of context. The project's name is in the scope selector and in the browser tab title.
