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

/** The colour tokens: setting any of them without dark colours fixes the palette (tokens.css). */
export const COLORS = ["background", "text", "primary", "secondary", "border"] as const;

/** Project tokens as custom property declarations, plus a readable text colour on the primary colour. */
export function tokenStyle(tokens: Omit<ThemeTokens, "dark" | "buttons"> | ThemeColors): string[] {
  const style = Object.entries(tokens).map(([name, value]) => `--crumb-${name}:${value}`);
  if (tokens.primary) style.push(`--crumb-on-primary:${luminance(tokens.primary) > 0.18 ? "#0b0b0d" : "#ffffff"}`);
  return style;
}

/** Relative luminance of a #rgb, #rrggbb or #rrggbbaa colour, as WCAG defines it. */
function luminance(color: string): number {
  const hex = color.length < 6 ? color.replace(/\w/g, "$&$&") : color;
  const [r = 0, g = 0, b = 0] = [1, 3, 5].map((i) => {
    const channel = parseInt(hex.slice(i, i + 2), 16) / 255;
    return channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4;
  });
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

export function important(declarations: string[]): string {
  return declarations.map((declaration) => `${declaration}!important`).join(";");
}
