/**
 * The settings button chunk. The loader loads it for a visitor who chose, on projects with the button, so those page
 * views do without the UI chunk. The button has a root of its own beside the banner's, so closing the banner keeps it.
 */
import type { CrumbGlobals } from "./types.ts";
import { fixedPalette, h, themeStyle } from "./ui/theme.ts";

const globals = self as CrumbGlobals;
// The loader put the site's CSP nonce on this chunk; the button's styles need it under a nonce-based style-src.
const nonce = (document.currentScript as HTMLScriptElement | null)?.nonce ?? "";

globals.__crumbButton = ({ theme }, { banner }) => {
  const { settingsButton: corner, settingsButtonMargin: margin, settingsButtonIcon: icon, tokens } = theme;
  if (!corner || document.querySelector("[data-crumb-button]")) return;
  const label = banner.consentChange ?? "Change cookie choices";
  const control = h("button", { type: "button", class: "reopen", "data-position": corner, "aria-label": label, title: label });
  // Distance from the side and the bottom (button.css). An edge button ignores the first.
  if (margin) control.style.cssText = `--crumb-x:${margin[0]}px;--crumb-y:${margin[1]}px`;
  // Through the loader, which loads the UI chunk, and on TCF projects the TCF layers first.
  control.onclick = () => globals.crumb?.open();
  // A cookie with a bite out of it, or the crumb mark: brand/mark-on-light.svg drawn as one line with two eyes.
  control.innerHTML =
    '<svg viewBox="0 0 64 64" width="24" height="24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-width="' +
    (icon === "cookie"
      ? '6" d="M54 22A24 24 0 1 1 42 10a8 8 0 0 0 12 12zM20 26h6m2 16h6m6-8h6'
      : '4.5" stroke-linecap="round" d="M19 47C10 44 6 37 6 29A20 18 0 0 1 59 29C59 41 50 48 43 48S30 43 30 38C30 33 35 32 35 32C45 32 48 48 36 58M23 17v7M39 17v7') +
    '"/></svg>';
  const root = h("div", { "data-crumb-button": "", ...(fixedPalette(tokens) && { "data-palette": "fixed" }) });
  root.attachShadow({ mode: "open" }).append(h("style", { nonce }, `@layer{${themeStyle(tokens, ":host")}${__BUTTON_CSS__}${theme.css}`), control);
  document.body.append(root);
};
