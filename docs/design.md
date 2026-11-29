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
- Variant b of a banner experiment passes the same guardrails as the main banner: the same server check and editor preview check on its tokens, and always the main banner's custom CSS, so it has no path of its own around the equal Reject all and Accept all. It keeps the main banner's settings button ([0024](decisions/0024-banner-experiments.md)).
- The banner never shifts page layout. It overlays and reserves no space.
- Click-to-load placeholders follow the banner theme. So does the cookie information a privacy policy page embeds: the same tokens, dark colours and button style, as one bordered block in the page's flow.
- One layer shows at a time: the settings layer hides the first layer while it is open. On a page with the cookie information the first layer does not show at all; the embed asks above the declaration with the same choices in the same order, Reject all and Accept all equal (council round 1, 2026-11-29).
- Switches differ in shape, not only in colour: off is an outlined track with a small thumb, on a filled track with a large one. The always-on Necessary switch is drawn on, never faded. The off track keeps 3:1 against the background in every preset, light and dark (WCAG 1.4.11).
- The optional settings button is a 44 px square with a cookie icon in the primary colour on the background, in a bottom corner, below the banner's layers. It shows only after a choice and never on a page with the cookie information.
- The default look gets a design pass with the `design-variants` skill before milestone 03 closes. It avoids the generic defaults: cream backgrounds, pill buttons, monospace labels.

## Settled rules

The `design-variants` skill adds rules here: the rule, the date, and the rejected variants with the reason each lost.

- 2026-11-28: Ink is the default banner look: both main choices filled in the text colour. Outline (both main choices outlined) and Accent (both filled in teal `#0f6b5c`, `#63c7b2` in dark mode) ship as presets in the theme editor. Mike rated all three 9 of 10, so none was rejected. Screenshots: [evidence/release/presets/](../evidence/release/presets/).
- 2026-11-28: The admin shell has three places, and the sidebar shows the navigation of the one the user is in: the team, a project (`/projects/:id/<section>`), settings (`/settings/*`). A place other than the team starts with one row that leads out of it. Not built: a tab strip inside the project page (no deep links, no room for more sections) and a second navigation column inside the canvas for settings (two navigations at 360 px).
- 2026-11-29: Scope is three steps at the left end of the top bar, Team / Client / Project, each its own searchable list (Mike). The team step shows the team's initial on the accent; a step with nothing chosen reads as a prompt in the muted ink. Narrow bars show only the deepest step. Replaces the one control with a trail (2026-11-28), which Mike asked to split. Its lists, the command palette and every menu highlight with the accent, as kit's floating lists do.
- 2026-11-28: The project's own settings are labelled "Project settings", never "Settings": that word belongs to the settings area.
- 2026-11-28: A page title row inside a project is the section's name, with the project's domains as its one line of context. The project's name is in the scope selector and in the browser tab title.
- 2026-11-28: The page title row is one row from 640 px up: the title, one short line, the page's actions. The line gives way first and truncates, so it never pushes the actions onto a second row; on a phone it takes up to two lines of its own. Actions that do not fit beside the title take rows of their own, right aligned, and wrap among themselves; the shell does this for every page (2026-11-29). Rejected: an overflow menu (it hides the publish and export actions a tap away and needs every page to rank its actions). Settings pages put their line there like every other page. No page opens with a paragraph of its own.
- 2026-11-28: An action has one place. A page's action sits in the title row, and an empty state explains what is missing and names that action instead of repeating the button. A list that is empty because of a search or a filter offers "show all". Rejected: the same button in the title row and in the empty state (two controls with one name on one screen).
- 2026-11-28: In a list, the subject column takes the width the others leave and truncates with an ellipsis; every other column keeps to one line. Columns follow the table's own width, not the window's, because the sidebar and its resizer change the first without the second; the least important column goes first (the date a person joined, the choices of a project). A table never cuts a column off inside its own box: `bun tests/e2e/screens.ts` fails on one. Rejected: a full-width subject column while its neighbours may wrap (it squeezed the role and the date onto three lines), and hiding a column by window width (at 1024 px the sidebar leaves the table as narrow as at 768 px).
- 2026-11-28: Healthy is quiet in lists. Where a banner stands and what the last scan says are written in words; only what needs someone gets a coloured icon, and the words stay in the text colour. A row listed under "Needs attention" shows every reason it is there.
- 2026-11-28: An alert is a flat tint of its tone with a hairline of it. The variant with a coloured bar down one side is removed from `Alert`. The installer's alert is drawn the same way.
- 2026-11-28: A toast is a receipt on the popover rung: its type is the colour of its icon. Only an error carries a tint. It is one sentence with a period, and one action gives one toast: a reactive mutation's comes from `mutations.<name>.success`, so a component adds none of its own.
- 2026-11-28: A choice between roles or rights is made on cards that each say in one sentence what the choice allows (`RoleField`, `ClientRightsField`). A client's people are invited and removed in the client's panel; the users list shows them with their client's name, which leads to that panel.
- 2026-11-28: A first-run block is the lead of the dashboard, with the accent-fade edge, and there is one at most: the guided start for a team without a recorded choice, in place of statistics that would all read zero, or the welcome for a client's person. The steps tick themselves off from what the team holds; the open one carries the one action.
- 2026-11-28: The sign-in pages' brand half says what crumb is in three lines and shows the default banner with both choices the same size. It names no terms of service, because there are none. Below 1024 px the form carries the mark and the name. Kit's two blurred colour blobs behind the copy are gone. With an install brand (`CRUMB_BRAND_*`) the half shows the agency's name and logo and keeps crumb's three lines (Mike, 2026-11-29).
- 2026-11-28: The scope selector draws at most 60 rows of clients and projects and says how many clients it leaves out; the command palette shows the five projects opened last and up to 20 that a term finds. Search reaches everything. Rejected: a virtual list (the grouped list with its headings needs more machinery than the cap, and nobody arrows through a thousand rows).
- Page content runs the full width of the canvas; there is no centred max width (Mike, 2026-11-29).
- A team's brand (Branding page) replaces crumb's name and logo in the admin and in mails. Its logo sits on a white tile like service logos, so one upload works in both modes. Its accent overrides the user's accent preset, which is hidden while a brand accent is set. The accent must carry text at 4.5:1; where it stands out less than 3:1 from a mode's canvas, that mode gets the nearest lighter (dark mode) or darker (light mode) step of it instead of a refusal, so a navy brand still works in dark mode (2026-11-29).
- A catalogue service shows its brand logo from `resources/js/assets/services/<catalog key>.svg` on a white tile, so dark marks stay legible in dark mode. A service outside the catalogue shows its initial (2026-11-29).

