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

## Banner

- Layouts: bar, box, modal, inline. Positions per layout: top or bottom for bar, the four corners or centre for box.
- Themeable through tokens only: colours (background, text, primary, secondary, border), font stack (system fonts by default), radius, spacing, shadow, position. A scoped custom CSS field covers the rest.
- Guardrails the editor enforces and the runtime keeps: "Reject all" and "Accept all" on the first layer with the same size, weight and contrast; text contrast at least 4.5:1; focus rings stay visible; no animation with `prefers-reduced-motion`.
- The banner never shifts page layout. It overlays and reserves no space.
- A banner experiment's variant b passes the same guardrails and checks as the main banner and uses its custom CSS ([0017](decisions/0017-banner-experiments.md)).
- Click-to-load placeholders follow the banner theme.
- The default look gets a design pass with the `design-variants` skill before milestone 03 closes. It avoids the generic defaults: cream backgrounds, pill buttons, monospace labels.

## Settled rules

The `design-variants` skill adds rules here: the rule, the date, and the rejected variants with the reason each lost.

- Page content runs the full width of the canvas; there is no centred max width (Mike, 2026-11-29).
- The top bar holds the scope as steps, team / client / project, each a searchable switcher. It replaced the breadcrumb trail; the page title row names the page (Mike, 2026-11-29).
- A team's brand (Branding page) replaces crumb's name and logo in the admin and in mails. Its logo sits on a white tile like service logos, so one upload works in both modes. Its accent overrides the user's accent preset, which is hidden while a brand accent is set. The accent must carry text at 4.5:1; where it stands out less than 3:1 from a mode's canvas, that mode gets the nearest lighter (dark mode) or darker (light mode) step of it instead of a refusal, so a navy brand still works in dark mode (2026-11-29).
- A catalogue service shows its brand logo from `resources/js/assets/services/<catalog key>.svg` on a white tile, so dark marks stay legible in dark mode. A service outside the catalogue shows its initial (2026-11-29).
