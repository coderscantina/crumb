/** What the UI chunk and the cookie information chunk share: element building, the banner text and theme tokens as CSS. */
import type { LocaleFile, ThemeColors, ThemeTokens } from "../contract.ts";

export function h<Tag extends keyof HTMLElementTagNameMap>(
  tag: Tag,
  attributes: Record<string, string> = {},
  ...children: (Node | string)[]
): HTMLElementTagNameMap[Tag] {
  const element = document.createElement(tag);
  for (const [name, value] of Object.entries(attributes)) element.setAttribute(name, value);
  element.append(...children);
  return element;
}

/** The banner text, with {privacyPolicy} and {imprint} as links. */
export function description(texts: LocaleFile): HTMLElement {
  const text = h("p", { class: "text" });
  for (const part of texts.banner.description.split(/\{(privacyPolicy|imprint)\}/)) {
    if (part !== "privacyPolicy" && part !== "imprint") {
      text.append(part);
      continue;
    }
    const link = texts.links?.[part];
    if (link) text.append(h("a", { href: link }, texts.banner[part] ?? new URL(link).host));
  }
  return text;
}

/** Whether a project's colours are the whole palette: any of them without dark colours, so the dark defaults stay off (tokens.css). */
export const fixedPalette = ({ dark, ...tokens }: ThemeTokens): boolean =>
  !dark && (["background", "text", "primary", "secondary", "border"] as const).some((name) => tokens[name]);

/**
 * Project tokens as important custom properties on `root`, plus a readable text colour on the primary colour, and the
 * dark colours over them.
 */
export function themeStyle({ dark, buttons: _, ...tokens }: ThemeTokens, root: string): string {
  const rule = (tokens: Omit<ThemeTokens, "dark" | "buttons"> | ThemeColors): string =>
    `${root}{${Object.entries(tokens).map(([name, value]) => `--crumb-${name}:${value}!important;`).join("")}${
      tokens.primary ? `--crumb-on-primary:${luminance(tokens.primary) > 0.18 ? "#0b0b0d" : "#fff"}!important` : ""
    }}`;
  return rule(tokens) + (dark ? `@media(prefers-color-scheme:dark){${rule(dark)}}` : "");
}

/** Relative luminance of a #rgb, #rrggbb or #rrggbbaa colour, as WCAG defines it. */
function luminance(color: string): number {
  const hex = color.length < 6 ? color.replace(/\w/g, "$&$&") : color;
  return [0.2126, 0.7152, 0.0722].reduce((sum, weight, i) => {
    const channel = parseInt(hex.slice(i * 2 + 1, i * 2 + 3), 16) / 255;
    return sum + weight * (channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4);
  }, 0);
}
