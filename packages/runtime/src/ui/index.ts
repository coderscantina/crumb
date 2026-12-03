/**
 * The banner UI chunk. Loaded by the loader only when there is something to show: the banner for a visitor
 * without a valid choice, the settings layer, click-to-load placeholders for blocked iframes, or the settings button.
 */
import type { LocaleFile } from "../contract.ts";
import type { CrumbGlobals, Ui, UiFactory } from "../types.ts";
import { description, fixedPalette, h, themeStyle } from "./theme.ts";

// The loader put the site's CSP nonce on this chunk; the banner's styles need it under a nonce-based style-src.
const nonce = (document.currentScript as HTMLScriptElement | null)?.nonce ?? "";

/** Opens a modal dialog with focus on the dialog itself, so no link or choice starts out focused. */
function open(dialog: HTMLDialogElement): void {
  dialog.tabIndex = -1;
  dialog.showModal();
  dialog.focus();
}

const createUi: UiFactory = (host) => {
  const { config } = host;
  // The language switcher replaces it and draws the open layers again.
  let { texts } = host;
  const { layout, position, tokens, css } = config.theme;
  const optional = config.categories.filter((category) => category.key !== "necessary");
  // Whether the visitor chooses per service as well as per category. A TCF visitor chooses per vendor and purpose.
  const perService = !host.tcf && config.theme.serviceSwitches !== false;
  const attributes = { ...(fixedPalette(tokens) && { "data-palette": "fixed" }), ...(tokens.buttons && { "data-buttons": tokens.buttons }) };
  // The project's tokens go in a layer before the default tokens and the guardrail, so custom CSS cannot change them either.
  const themed = `@layer{${themeStyle(tokens, ":host")}}${__TOKENS_CSS__}`;

  const root = h("div", { "data-crumb-banner": "", ...attributes });
  const shadow = root.attachShadow({ mode: "open" });
  const style = themed + __BANNER_CSS__ + css;
  let first: HTMLElement | undefined;
  let reopen: HTMLElement | undefined;

  /** Before the first layer shows. On TCF projects the TCF layers' own guardrail comes before everything else. */
  const mount = (): void => {
    if (!shadow.firstChild) shadow.append(h("style", { nonce }, (host.tcf?.css() ?? "") + style));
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

  const keep = (): void => host.accept(host.accepted());

  /** "2 services · " in the locale's plural form, from `one:{count} service|other:{count} services`. Empty without the text. */
  const counted = (count: number): string => {
    const form = texts.banner.serviceCount?.match(`(^|\\|)(${new Intl.PluralRules(texts.locale).select(count)}|other):([^|]*)`);
    return form ? `${form[3]?.replace("{count}", `${count}`)} · ` : "";
  };

  const toggle = (name: string, checked: boolean, describedby = ""): HTMLInputElement => {
    const input = h("input", { type: "checkbox", role: "switch", name, ...(describedby && { "aria-describedby": describedby }) });
    input.checked = checked;
    return input;
  };

  /**
   * The categories with their switches, and under each its services with a switch of their own. A category's switch
   * sets its services, and stands in the middle while only some of them are on. With `theme.serviceSwitches` off the
   * services' switches are there but hidden, so a service allowed on its own before still shows and saving keeps it.
   * On TCF projects the services carry no switch, since the visitor chooses per vendor there.
   */
  const categories = (prefix: string): HTMLElement => {
    const accepted = host.accepted();
    const list = h("ul", { class: "categories" });
    for (const { key } of config.categories) {
      const text = texts.categories[key];
      const services = config.services.filter((service) => service.category === key);
      const input = toggle(key, accepted.includes(key), `${prefix}${key}`);
      const switches = key === "necessary" || host.tcf ? [] : services.map((service) => toggle(`@${service.key}`, input.checked || accepted.includes(`@${service.key}`)));
      const sync = (): void => {
        const on = switches.filter((one) => one.checked).length;
        input.checked = on === switches.length;
        input.indeterminate = !!on && !input.checked;
      };
      if (switches[0]) {
        sync();
        for (const one of switches) one.onchange = sync;
        input.onchange = () => switches.forEach((one) => (one.checked = input.checked));
      }
      const details = h(
        "details",
        {},
        h(
          "summary",
          {},
          counted(services.length),
          h("span", {}, services.map((service) => texts.services[service.key]?.name ?? service.key).join(", ")),
        ),
        h(
          "ul",
          { class: "services" },
          ...services.map((service, index) => {
            const about = texts.services[service.key];
            const own = switches[index];
            const name = h("span", {}, h("strong", {}, about?.name ?? service.key), ` · ${about?.vendor ?? ""}`);
            if (own) own.hidden = !perService;
            return h(
              "li",
              {},
              ...(own ? (perService ? [h("label", {}, name, own)] : [name, own]) : [name]),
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
          // Necessary carries no switch: it says that it is always on.
          h("label", {}, text?.name ?? key, key === "necessary" ? h("span", { class: "always" }, texts.banner.alwaysOn ?? "Always on") : input),
          h("p", { id: `${prefix}${key}` }, text?.description ?? ""),
          ...(services.length ? [details] : []),
        ),
      );
    }
    return list;
  };

  /**
   * The language switcher, when the theme offers it and the project has more than one language: a globe with the
   * native list of languages over it, each in its own name. Picking one loads its locale file and draws the open
   * layers again in it, for this page view.
   */
  const languages = (): HTMLElement[] => {
    const { available, base } = config.locales;
    if (!config.theme.languageSwitcher || !available[1]) return [];
    const select = h(
      "select",
      { "aria-label": texts.banner.language ?? "Language" },
      ...available.map((code) => h("option", { value: code }, new Intl.DisplayNames(code, { type: "language" }).of(code)!)),
    );
    select.value = texts.locale;
    select.onchange = () =>
      fetch(`${base}${select.value}.json`)
        .then((response) => response.json() as Promise<LocaleFile>)
        .then((next) => {
          const settings = !!shadow.querySelector(".settings");
          const shown = !!first;
          texts = next;
          close();
          if (shown) showFirst();
          if (settings) showSettings();
          // Focus stays on the switcher of the layer on top.
          [...shadow.querySelectorAll("select")].pop()?.focus();
        }, console.error);
    const globe = h("span", { class: "language" });
    globe.innerHTML =
      '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">' +
      '<circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15 15 0 0 1 0 20 15 15 0 0 1 0-20"/></svg>';
    globe.append(select);
    return [globe];
  };

  /** The layer's title, with the language switcher beside it when there is one. */
  const heading = (id: string, text: string, ...after: HTMLElement[]): HTMLElement => {
    const title = h("h2", { class: "title", id }, text);
    const switcher = languages();
    return switcher[0] || after[0] ? h("div", { class: "head" }, title, ...switcher, ...after) : title;
  };

  const showFirst = (): void => {
    if (first) return;
    // The settings layer may be open on a page without a first layer, when a client-side route change leaves that page.
    if (root.isConnected) close();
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
    // On TCF projects the TCF notice is the introduction and the banner text with its links follows it. The third
    // choice is a row between the text and the pair, so it never reads as a third button beside them.
    const content = [
      heading("crumb-title", texts.banner.title),
      ...(host.tcf ? [host.tcf.first(texts, () => showSettings()), description(texts)] : [description(texts)]),
      list ?? button(texts.banner.settings, "choose", () => showSettings()),
    ];
    // A dialog scrolls its content in .body above the choices, which stay in view as its footer (guard.css).
    panel.append(...(modal ? [h("div", { class: "body" }, ...content)] : content), actions);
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
        { class: "body" },
        heading("crumb-settings-title", texts.banner.settings, button("×", "close", () => dialog.close())),
        list,
        ...(host.tcf ? [host.tcf.settings(texts)] : []),
      ),
      h(
        "div",
        { class: "actions" },
        button(texts.banner.rejectAll, "button", none),
        button(texts.banner.acceptAll, "button", all),
        button(texts.banner.save, "quiet", checked(list)),
      ),
    );
    dialog.querySelector(".close")?.setAttribute("aria-label", texts.banner.close);
    // The close event comes a task later. By then close() may have removed this dialog and another may have opened.
    dialog.onclose = () => {
      if (dialog.isConnected) first ? dialog.remove() : close();
    };
    shadow.append(dialog);
    open(dialog);
  };

  /**
   * The provider's initial as its mark, one sentence, then the buttons at the bottom, so a thumbnail could fill the
   * space above. "Always allow" accepts the service on top of the current choice, as saving it on in the settings
   * layer does. Projects without choices per service leave it out, TCF projects among them: there only a click in a TCF
   * layer may change the TC string. A frame marked for a service the project does not have gets no buttons, since
   * nothing could load it.
   */
  const placeholder = (frame: HTMLIFrameElement): void => {
    const key = frame.dataset.crumb ?? "";
    const name = texts.services[key]?.name ?? key;
    const allow = perService && texts.banner.placeholderAllow;
    frame.srcdoc =
      `<!doctype html><html lang="${texts.locale}"` +
      Object.entries(attributes).map(([name, value]) => ` ${name}="${value}"`).join("") +
      `><meta charset="utf-8"><style nonce="${escape(nonce)}">${themed.replace(/:host(\((.*?\))\))?/g, ":root$2")}}${__PLACEHOLDER_CSS__}</style>` +
      `<b><i>${escape(name.charAt(0))}</i>${escape(name)}</b><p>${escape(texts.banner.placeholder.replace("{service}", name))}</p>` +
      (config.services.some((service) => service.key === key)
        ? `<div><button type="button">${escape(texts.banner.placeholderLoad)}</button>` +
          (allow ? `<button type="button">${escape(allow.replace("{service}", name))}</button>` : "") +
          "</div>"
        : "");
    frame.addEventListener(
      "load",
      () => {
        const [load, always] = frame.contentDocument?.querySelectorAll("button") ?? [];
        load?.addEventListener("click", () => host.load(frame));
        always?.addEventListener("click", () => host.accept([...host.accepted(), `@${key}`]));
      },
      { once: true },
    );
  };

  /** The settings button: a root of its own beside the banner's, so closing the banner keeps it. */
  const showButton = (): void => {
    const { settingsButton: corner, settingsButtonMargin: margin, settingsButtonIcon: icon } = config.theme;
    if (reopen || !corner) return;
    const label = texts.banner.consentChange ?? "Change cookie choices";
    const control = h("button", { type: "button", class: "reopen", "data-position": corner, "aria-label": label, title: label });
    // Distance from the side and the bottom (banner.css). An edge button ignores the first.
    if (margin) control.style.cssText = `--crumb-x:${margin[0]}px;--crumb-y:${margin[1]}px`;
    // Through the loader, which on TCF projects fetches the TCF layers first.
    control.onclick = () => (self as CrumbGlobals).crumb?.open();
    // A cookie with a bite out of it, or the crumb mark: brand/mark-on-light.svg drawn as one line with two eyes.
    control.innerHTML =
      '<svg viewBox="0 0 64 64" width="24" height="24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-width="' +
      (icon === "cookie"
        ? '6" d="M54 22A24 24 0 1 1 42 10a8 8 0 0 0 12 12zM20 26h6m2 16h6m6-8h6'
        : '4.5" stroke-linecap="round" d="M19 47C10 44 6 37 6 29A20 18 0 0 1 59 29C59 41 50 48 43 48S30 43 30 38C30 33 35 32 35 32C45 32 48 48 36 58M23 17v7M39 17v7') +
      '"/></svg>';
    reopen = h("div", { "data-crumb-button": "", ...attributes });
    reopen.attachShadow({ mode: "open" }).append(h("style", { nonce }, style), control);
    document.body.append(reopen);
  };

  /** Once, on the page view that turned the signal into a reject. Without the text, as from an older publish, there is none. */
  const notice = (): void => {
    if (!texts.banner.gpc) return;
    mount();
    shadow.append(
      h(
        "section",
        { class: "layer", role: "status", "data-layout": "box", "data-position": "bottom-right", lang: texts.locale },
        h("p", { class: "text" }, texts.banner.gpc),
        h("div", { class: "actions" }, button(texts.banner.close, "quiet", close)),
      ),
    );
  };

  return {
    show: (settings) => (settings ? showSettings() : showFirst()),
    close,
    placeholder,
    button: showButton,
    notice,
  } satisfies Ui;
};

(self as CrumbGlobals).__crumbUi = createUi;

function escape(text: string): string {
  return text.replace(/[&<>"]/g, (char) => `&#${char.charCodeAt(0)};`);
}
