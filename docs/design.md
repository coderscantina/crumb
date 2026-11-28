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
- Click-to-load placeholders follow the banner theme.
- The default look gets a design pass with the `design-variants` skill before milestone 03 closes. It avoids the generic defaults: cream backgrounds, pill buttons, monospace labels.

## Settled rules

None yet. The `design-variants` skill adds rules here: the rule, the date, and the rejected variants with the reason each lost.
