/**
 * The cookie information for a privacy policy page. Loaded by the loader only on pages with a `data-crumb-cookies`
 * element: it renders the project's categories, services, vendors, cookies and storage keys into that element, in the
 * visitor's language and the project's theme, with the visitor's consent ID and a button for the settings layer.
 */
import type { CookiesFactory, CrumbGlobals } from "../types.ts";
import { h, important, tokenStyle } from "../ui/theme.ts";

const createCookies: CookiesFactory = ({ config, texts, chosen }) => {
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

  /** The consent ID and the date of the choice, redrawn after every change. */
  const consent = (): HTMLElement => {
    const choice = chosen();
    if (!choice) return h("p", {}, labels.consentNone ?? "You have not made a choice yet.");
    const at = new Date(choice.at * 1000);
    return h(
      "dl",
      {},
      h("dt", {}, labels.consentId ?? "Your consent ID"),
      h("dd", {}, choice.id),
      h("dt", {}, labels.consentDate ?? "Chosen on"),
      h("dd", {}, h("time", { datetime: at.toISOString() }, at.toLocaleString(texts.locale, { dateStyle: "long", timeStyle: "short" }))),
    );
  };

  const render = (target: Element, index: number): void => {
    if (target.shadowRoot) return;
    // The project's colours fix the palette unless it also sets dark ones, as on the banner.
    if (!dark && (["background", "text", "primary", "secondary", "border"] as const).some((name) => tokens[name])) {
      target.setAttribute("data-palette", "fixed");
    }
    if (buttons) target.setAttribute("data-buttons", buttons);

    const settings = h("button", { type: "button" }, labels.settings);
    settings.onclick = () => (self as CrumbGlobals).crumb?.open();
    const status = h("div", { class: "consent" }, consent(), settings);
    addEventListener("crumb:change", () => status.firstChild?.replaceWith(consent()));

    const root = h("div", { class: "cookies", lang: texts.locale }, status);
    for (const { key } of config.categories) {
      const text = texts.categories[key];
      const section = h("section", {}, h("h3", {}, text?.name ?? key), h("p", {}, text?.description ?? ""));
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
            h(
              "tbody",
              {},
              ...service.cookies.map((cookie) => row(cookie.name, "Cookie", retention(cookie.retentionDays))),
              ...service.storage.map(({ type, key }) =>
                row(key, `${type}Storage`, type === "local" ? (labels.cookiePersistent ?? "Until deleted") : retention(null)),
              ),
            ),
          ),
        );
      }
      root.append(section);
    }
    target.attachShadow({ mode: "open" }).append(h("style", {}, style), root);
  };

  document.querySelectorAll("[data-crumb-cookies]").forEach(render);
};

(self as CrumbGlobals).__crumbCookies = createCookies;
