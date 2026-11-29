/**
 * The banner UI chunk. Loaded by the loader only when there is something to show: the banner for a visitor
 * without a valid choice, the settings layer, click-to-load placeholders for blocked iframes, or the floating button.
 */
import type { ThemeTokens } from "../contract.ts";
import type { CrumbGlobals, Ui, UiFactory } from "../types.ts";

/** A cookie outline, drawn in the button's text colour. */
const ICON =
  '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' +
  '<path d="M21 12.5A9 9 0 1 1 11.5 3a3 3 0 0 0 4 3.5 3 3 0 0 0 5.5 6z"/><path d="M8 9.5h.01M15.5 15h.01M9.5 15.5h.01M12.5 11.5h.01"/></svg>';

/** Opens a modal dialog with focus on the dialog itself, so no link or choice starts out focused. */
function open(dialog: HTMLDialogElement): void {
  dialog.tabIndex = -1;
  dialog.showModal();
  dialog.focus();
}

const createUi: UiFactory = (host) => {
  const { config, texts } = host;
  const { layout, position, tokens, css } = config.theme;
  const optional = config.categories.filter((category) => category.key !== "necessary");
  const fixed = (["background", "text", "primary", "secondary", "border"] as const).some((name) => tokens[name]);
  const variables = tokenStyle(tokens);

  const root = h("div", { "data-crumb-banner": "", style: variables, ...(fixed && { "data-palette": "fixed" }) });
  const shadow = root.attachShadow({ mode: "open" });
  shadow.append(h("style", {}, __BANNER_CSS__ + css));
  let first: HTMLElement | undefined;
  let floating: HTMLButtonElement | undefined;

  const mount = (): void => {
    if (!root.isConnected) document.body.prepend(root);
  };

  const close = (): void => {
    for (const dialog of shadow.querySelectorAll("dialog")) dialog.close();
    // Everything after the style goes, except the floating button, which keeps focus when a dialog hands it back.
    for (const element of Array.from(shadow.children).slice(1)) if (element !== floating) element.remove();
    first = undefined;
    if (!floating) root.remove();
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
      `<!doctype html><html lang="${texts.locale}" style="${escape(variables)}"${fixed ? ' data-palette="fixed"' : ""}>` +
      `<meta charset="utf-8"><style>${__PLACEHOLDER_CSS__}</style>` +
      `<p>${escape(texts.banner.placeholder.replace("{service}", name))}</p><button type="button">${escape(texts.banner.placeholderLoad)}</button>`;
    frame.addEventListener(
      "load",
      () => frame.contentDocument?.querySelector("button")?.addEventListener("click", () => host.load(frame)),
      { once: true },
    );
  };

  /** Fixed in a corner, so it never moves the page. Named by its label, since it shows only an icon. */
  const showButton = (): void => {
    const position = config.theme.floatingButton;
    if (floating || !position) return;
    const label = texts.banner.cookieSettings ?? texts.banner.settings;
    floating = button("", "floating", showSettings);
    floating.innerHTML = ICON;
    for (const [name, value] of Object.entries({ "aria-label": label, title: label, lang: texts.locale, "data-position": position })) {
      floating.setAttribute(name, value);
    }
    mount();
    shadow.append(floating);
  };

  return {
    show: (settings) => (settings ? showSettings() : showFirst()),
    close,
    button: showButton,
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

/** Project tokens as custom properties, plus a readable text colour on the primary colour. */
function tokenStyle(tokens: ThemeTokens): string {
  const style = Object.entries(tokens).map(([name, value]) => `--crumb-${name}:${value}`);
  if (tokens.primary) style.push(`--crumb-on-primary:${luminance(tokens.primary) > 0.18 ? "#0b0b0d" : "#ffffff"}`);
  return style.join(";");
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

function escape(text: string): string {
  return text.replace(/[&<>"]/g, (char) => `&#${char.charCodeAt(0)};`);
}
