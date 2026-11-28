/**
 * The banner UI chunk. Loaded by the loader only when there is something to show: the banner for a visitor
 * without a valid choice, the settings layer, or click-to-load placeholders for blocked iframes.
 */
import type { ThemeColors, ThemeTokens } from "../contract.ts";
import type { CrumbGlobals, Ui, UiFactory } from "../types.ts";

/** Opens a modal dialog with focus on the dialog itself, so no link or choice starts out focused. */
function open(dialog: HTMLDialogElement): void {
  dialog.tabIndex = -1;
  dialog.showModal();
  dialog.focus();
}

const createUi: UiFactory = (host) => {
  const { config, texts } = host;
  const {
    layout,
    position,
    tokens: { dark, buttons, ...tokens },
    css,
  } = config.theme;
  const optional = config.categories.filter((category) => category.key !== "necessary");
  // Dark colours keep the dark defaults on; without them, any colour fixes the palette.
  const fixed = !dark && (["background", "text", "primary", "secondary", "border"] as const).some((name) => tokens[name]);
  const declarations = tokenStyle(tokens);
  /** The project's dark colours over its light ones, for the given root selector. */
  const darkRule = (root: string): string => (dark ? `@media(prefers-color-scheme:dark){${root}{${important(tokenStyle(dark))}}}` : "");
  const attributes = { ...(fixed && { "data-palette": "fixed" }), ...(buttons && { "data-buttons": buttons }) };

  const root = h("div", { "data-crumb-banner": "", ...attributes });
  const shadow = root.attachShadow({ mode: "open" });
  // The project's tokens go in a layer before the default tokens and the guardrail, so custom CSS cannot change them either.
  shadow.append(h("style", {}, `@layer{:host{${important(declarations)}}${darkRule(":host")}}${__BANNER_CSS__}${css}`));
  let first: HTMLElement | undefined;

  const mount = (): void => {
    if (!root.isConnected) document.body.prepend(root);
  };

  const close = (): void => {
    for (const dialog of shadow.querySelectorAll("dialog")) dialog.close();
    shadow.replaceChildren(shadow.firstChild ?? "");
    first = undefined;
    root.remove();
  };

  const button = (label: string, className: string, action: () => void): HTMLButtonElement => {
    const element = h("button", { type: "button", class: className }, label);
    element.onclick = action;
    return element;
  };

  const all = (): void => host.accept(optional.map(({ key }) => key));
  const none = (): void => host.accept([]);
  const checked = (container: Element) => (): void =>
    host.accept(Array.from(container.querySelectorAll<HTMLInputElement>("input:checked"), (input) => input.name), true);

  const keep = (): void => {
    const selected = host.choices();
    host.accept(optional.filter(({ key }) => selected[key]).map(({ key }) => key));
  };

  /** The banner text, with {privacyPolicy} and {imprint} as links. */
  const description = (): HTMLElement => {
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
  };

  const categories = (prefix: string): HTMLElement => {
    const selected = host.choices();
    const list = h("ul", { class: "categories" });
    for (const { key } of config.categories) {
      const text = texts.categories[key];
      const services = config.services.filter((service) => service.category === key);
      const input = h("input", { type: "checkbox", role: "switch", name: key, "aria-describedby": `${prefix}${key}` });
      input.checked = key === "necessary" || selected[key] === true;
      input.disabled = key === "necessary";
      const details = h(
        "details",
        {},
        h("summary", {}, services.map((service) => texts.services[service.key]?.name ?? service.key).join(", ")),
        h(
          "ul",
          { class: "services" },
          ...services.map((service) => {
            const about = texts.services[service.key];
            return h(
              "li",
              {},
              h("strong", {}, about?.name ?? service.key),
              ` · ${about?.vendor ?? ""}`,
              h("p", {}, about?.description ?? ""),
              ...(about ? [h("a", { href: about.privacyPolicyUrl }, texts.banner.privacyPolicy ?? new URL(about.privacyPolicyUrl).host)] : []),
            );
          }),
        ),
      );
      list.append(
        h(
          "li",
          { class: "category" },
          h("label", {}, text?.name ?? key, input),
          h("p", { id: `${prefix}${key}` }, text?.description ?? ""),
          ...(services.length ? [details] : []),
        ),
      );
    }
    return list;
  };

  const showFirst = (): void => {
    if (first) return;
    const modal = layout === "modal" || layout === "inline";
    const panel = h(modal ? "dialog" : "section", {
      class: "layer",
      "data-layout": layout,
      "data-position": position,
      "aria-labelledby": "crumb-title",
      lang: texts.locale,
    });
    const optOut = host.mode() === "opt-out";
    const list = layout === "inline" ? categories("first-") : undefined;
    const actions = h("div", { class: "actions" }, button(texts.banner.rejectAll, "button", none));
    if (list) actions.append(button(optOut ? texts.banner.save : texts.banner.acceptAll, "button", optOut ? checked(list) : all));
    else actions.append(optOut ? button(texts.banner.close, "button", keep) : button(texts.banner.acceptAll, "button", all));
    if (list && !optOut) actions.append(button(texts.banner.save, "quiet", checked(list)));
    if (!list) actions.append(button(texts.banner.settings, "link", () => showSettings()));
    panel.append(
      h("h2", { class: "title", id: "crumb-title" }, texts.banner.title),
      description(),
      ...(host.tcf ? [host.tcf.first(texts, () => showSettings())] : []),
      ...(list ? [list] : []),
      actions,
    );
    mount();
    shadow.append(panel);
    first = panel;
    if (panel instanceof HTMLDialogElement) {
      // The first layer of a modal layout closes only with a choice.
      panel.setAttribute("closedby", "none");
      panel.oncancel = (event) => event.preventDefault();
      open(panel);
    }
  };

  const showSettings = (): void => {
    mount();
    shadow.querySelector("dialog.settings")?.remove();
    const list = categories("settings-");
    const dialog = h(
      "dialog",
      { class: "layer settings", "aria-labelledby": "crumb-settings-title", lang: texts.locale },
      h(
        "div",
        { class: "head" },
        h("h2", { class: "title", id: "crumb-settings-title" }, texts.banner.title),
        button("×", "close", () => dialog.close()),
      ),
      list,
      ...(host.tcf ? [host.tcf.settings(texts)] : []),
      h(
        "div",
        { class: "actions" },
        button(texts.banner.rejectAll, "button", none),
        button(texts.banner.acceptAll, "button", all),
        button(texts.banner.save, "quiet", checked(list)),
      ),
    );
    dialog.querySelector(".close")?.setAttribute("aria-label", texts.banner.close);
    dialog.onclose = () => (first ? dialog.remove() : close());
    shadow.append(dialog);
    open(dialog);
  };

  const placeholder = (frame: HTMLIFrameElement): void => {
    const name = texts.services[frame.dataset.crumb ?? ""]?.name ?? frame.dataset.crumb ?? "";
    frame.srcdoc =
      `<!doctype html><html lang="${texts.locale}" style="${escape(declarations.join(";"))}"` +
      Object.entries(attributes).map(([name, value]) => ` ${name}="${value}"`).join("") +
      `><meta charset="utf-8"><style>${darkRule(":root")}${__PLACEHOLDER_CSS__}</style>` +
      `<p>${escape(texts.banner.placeholder.replace("{service}", name))}</p><button type="button">${escape(texts.banner.placeholderLoad)}</button>`;
    frame.addEventListener(
      "load",
      () => frame.contentDocument?.querySelector("button")?.addEventListener("click", () => host.load(frame)),
      { once: true },
    );
  };

  return {
    show: (settings) => (settings ? showSettings() : showFirst()),
    close,
    placeholder,
  } satisfies Ui;
};

(self as CrumbGlobals).__crumbUi = createUi;

function h<Tag extends keyof HTMLElementTagNameMap>(
  tag: Tag,
  attributes: Record<string, string> = {},
  ...children: (Node | string)[]
): HTMLElementTagNameMap[Tag] {
  const element = document.createElement(tag);
  for (const [name, value] of Object.entries(attributes)) element.setAttribute(name, value);
  element.append(...children);
  return element;
}

/** Project tokens as custom property declarations, plus a readable text colour on the primary colour. */
function tokenStyle(tokens: Omit<ThemeTokens, "dark" | "buttons"> | ThemeColors): string[] {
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

function important(declarations: string[]): string {
  return declarations.map((declaration) => `${declaration}!important`).join(";");
}

function escape(text: string): string {
  return text.replace(/[&<>"]/g, (char) => `&#${char.charCodeAt(0)};`);
}
