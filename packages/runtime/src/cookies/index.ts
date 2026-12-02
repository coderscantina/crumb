/**
 * The cookie information for a privacy policy page. Loaded by the loader only on pages with a `data-crumb-cookies`
 * element: it renders the project's categories, services, vendors, cookies and storage keys into that element, in the
 * visitor's language and the project's theme. Above them it asks with the first layer's choices while the visitor has
 * to choose, so the banner does not cover the declaration, and afterwards shows the choice with a button to change it.
 */
import type { CookiesFactory, CrumbGlobals } from "../types.ts";
import { keepDays, NAME, stateName } from "../state.ts";
import { description, h, important, tokenStyle } from "../ui/theme.ts";

// The site's CSP nonce, which the loader put on this chunk.
const nonce = (document.currentScript as HTMLScriptElement | null)?.nonce ?? "";

const createCookies: CookiesFactory = ({ config, texts, asking, chosen }) => {
  const { dark, buttons, ...tokens } = config.theme.tokens;
  const labels = texts.banner;
  const style =
    `${__COOKIES_CSS__}:host{${important(tokenStyle(tokens))}}` +
    (dark ? `@media(prefers-color-scheme:dark){:host{${important(tokenStyle(dark))}}}` : "");
  const unit = (value: number, unit: string): string =>
    new Intl.NumberFormat(texts.locale, { style: "unit", unit, unitDisplay: "long" }).format(value);
  /** Whole years as years, everything else as days; null is a session cookie. */
  const retention = (days: number | null): string =>
    days === null ? (labels.cookieSession ?? "Session") : days % 365 ? unit(days, "day") : unit(days / 365, "year");

  const row = (name: string, type: string, kept: string): HTMLElement =>
    h("tr", {}, h("th", { scope: "row" }, name), h("td", {}, type), h("td", {}, kept));

  /** A service's cookies and storage keys: name, type and retention. */
  const table = (id: string, rows: HTMLElement[]): HTMLElement =>
    h(
      "table",
      { "aria-labelledby": id },
      h(
        "thead",
        {},
        h(
          "tr",
          {},
          h("th", { scope: "col" }, labels.cookieName ?? "Name"),
          h("th", { scope: "col" }, labels.cookieType ?? "Type"),
          h("th", { scope: "col" }, labels.cookieRetention ?? "Retention"),
        ),
      ),
      h("tbody", {}, ...rows),
    );

  /**
   * crumb's own storage, as src/state.ts and src/tcf/index.ts write it: the choice in the cookie crumb (or the config's
   * `state` on a test environment), mirrored to localStorage unless consent is shared across subdomains, and on TCF
   * projects the TC string under the same name with `-tcf`, a cookie when shared and localStorage otherwise. The
   * cookies last as long as a choice is kept.
   */
  const own = (index: number): HTMLElement[] => {
    const id = `crumb-${index}-${NAME}`;
    const name = stateName(config);
    const days = retention(keepDays(config.policy));
    const stored = (key: string) => (config.cookieDomain ? row(key, "Cookie", days) : row(key, "localStorage", labels.cookiePersistent ?? "Until deleted"));
    return [
      h("h4", { id }, labels.cookieChoices ?? "Your cookie choices"),
      h("p", {}, labels.cookieChoicesDescription ?? "Remembers your choices in the cookie banner, so the website does not ask again on every page and loads only what you allowed."),
      table(id, [row(name, "Cookie", days), ...(config.cookieDomain ? [] : [stored(name)]), ...(config.tcf ? [stored(`${name}-tcf`)] : [])]),
    ];
  };

  const action = (label: string, className: string, act: () => void): HTMLButtonElement => {
    const element = h("button", { type: "button", class: className }, label);
    element.onclick = act;
    return element;
  };

  /**
   * Before a choice the first layer's choices in its order: Reject all, then Accept all or, in opt-out, Close, which
   * keeps what runs, then Settings. After it the consent ID, the date and the allowed categories, and a button to
   * change them. Redrawn after every change.
   */
  const consent = (): Node[] => {
    const crumb = (self as CrumbGlobals).crumb;
    const choice = chosen();
    if (asking() || !choice) {
      const state = crumb?.state();
      const keep = (): void => crumb?.accept(Object.keys(state?.choices ?? {}).filter((key) => state?.choices[key]));
      return [
        h(
          "div",
          { class: "ask" },
          h("p", { class: "title" }, labels.consentNone ?? "You have not made a choice yet."),
          description(texts),
          h(
            "div",
            { class: "actions" },
            action(labels.rejectAll, "button", () => crumb?.rejectAll()),
            state?.mode === "opt-out" ? action(labels.close, "button", keep) : action(labels.acceptAll, "button", () => crumb?.acceptAll()),
            action(labels.settings, "link", () => crumb?.open()),
          ),
        ),
      ];
    }
    const at = new Date(choice.at * 1000);
    // A category with only some of its services allowed names them: "Functional (YouTube)".
    const allowed = config.categories.flatMap(({ key }) => {
      const name = texts.categories[key]?.name ?? key;
      if (key === "necessary" || choice.accepted.includes(key)) return name;
      const some = config.services.filter((service) => service.category === key && choice.accepted.includes(`@${service.key}`));
      return some[0] ? `${name} (${some.map((service) => texts.services[service.key]?.name ?? service.key).join(", ")})` : [];
    });
    return [
      h(
        "dl",
        {},
        h("dt", {}, labels.consentId ?? "Your consent ID"),
        h("dd", {}, choice.id),
        h("dt", {}, labels.consentDate ?? "Chosen on"),
        h("dd", {}, h("time", { datetime: at.toISOString() }, at.toLocaleString(texts.locale, { dateStyle: "long", timeStyle: "short" }))),
        h("dt", {}, labels.consentAllowed ?? "Allowed categories"),
        h("dd", {}, allowed.join(", ")),
      ),
      action(labels.consentChange ?? "Change cookie choices", "button", () => crumb?.open()),
    ];
  };

  const render = (target: Element, index: number): void => {
    if (target.shadowRoot) return;
    // The project's colours fix the palette unless it also sets dark ones, as on the banner.
    if (!dark && (["background", "text", "primary", "secondary", "border"] as const).some((name) => tokens[name])) {
      target.setAttribute("data-palette", "fixed");
    }
    if (buttons) target.setAttribute("data-buttons", buttons);

    const status = h("div", { class: "consent" }, ...consent());
    addEventListener("crumb:change", () => status.replaceChildren(...consent()));

    const root = h("div", { class: "cookies", lang: texts.locale }, status);
    for (const { key } of config.categories) {
      const text = texts.categories[key];
      const section = h("section", {}, h("h3", {}, text?.name ?? key), h("p", {}, text?.description ?? ""), ...(key === "necessary" ? own(index) : []));
      for (const service of config.services.filter((service) => service.category === key)) {
        const about = texts.services[service.key];
        const id = `crumb-${index}-${service.key}`;
        const name = about?.name ?? service.key;
        const policy = labels.privacyPolicy ?? "Privacy policy";
        section.append(h("h4", { id }, name), h("p", {}, about?.description ?? ""));
        if (about) {
          section.append(
            h(
              "p",
              { class: "provider" },
              `${labels.cookieProvider ?? "Provider"}: ${about.vendor} · `,
              h("a", { href: about.privacyPolicyUrl, "aria-label": `${policy}: ${name}` }, policy),
            ),
          );
        }
        if (!service.cookies.length && !service.storage.length) continue;
        section.append(
          table(id, [
            ...service.cookies.map((cookie) => row(cookie.name, "Cookie", retention(cookie.retentionDays))),
            ...service.storage.map(({ type, key }) =>
              row(key, `${type}Storage`, type === "local" ? (labels.cookiePersistent ?? "Until deleted") : retention(null)),
            ),
          ]),
        );
      }
      root.append(section);
    }
    target.attachShadow({ mode: "open" }).append(h("style", { nonce }, style), root);
  };

  document.querySelectorAll("[data-crumb-cookies]").forEach(render);
};

(self as CrumbGlobals).__crumbCookies = createCookies;
