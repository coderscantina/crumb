import type { Config } from "./contract.ts";
import { NAME, newest, parse, serialize, type Stored, within, write } from "./state.ts";

/**
 * Link handoff between the project's separate domains (decision 0016), for projects that turn it on.
 * Takes a choice handed over in the `crumb` query parameter, strips the parameter from the address, and returns the
 * newer of the handed and the stored choice. A choice is adopted only from a referrer on another listed domain, so a
 * link from elsewhere cannot set a visitor's consent.
 */
export function receive(config: Config, stored: Stored | null, domains: string[]): Stored | null {
  const url = new URL(location.href);
  const handed = parse(url.searchParams.get(NAME));
  if (!url.searchParams.has(NAME)) return stored;
  url.searchParams.delete(NAME);
  history.replaceState(history.state, "", url);
  const from = document.referrer && new URL(document.referrer).hostname;
  if (!handed || !from || !elsewhere(from, domains)) return stored;
  const adopted = newest(stored, handed);
  if (adopted === handed) write(handed, config);
  return adopted;
}

/**
 * Adds the current choice to links that lead to another listed domain, when they are clicked or opened in a new tab.
 * Hosts that already share the consent cookie need no handoff.
 */
export function handOff(config: Config, current: () => Stored | null, domains: string[]): void {
  const shared = config.sharing?.cookieDomain;
  const decorate = (event: Event): void => {
    const link = event.target instanceof Element ? event.target.closest("a") : null;
    const stored = current();
    if (!stored || !(link instanceof HTMLAnchorElement) || !link.href) return;
    const url = new URL(link.href);
    const host = url.hostname;
    if (!elsewhere(host, domains)) return;
    if (shared && within(host, shared) && within(location.hostname, shared)) return;
    url.searchParams.set(NAME, serialize(stored));
    link.href = url.href;
  };
  // mousedown also covers the middle button and the context menu; click covers the keyboard.
  addEventListener("mousedown", decorate, true);
  addEventListener("click", decorate, true);
}

/** Another host than this one, on one of the listed domains. */
function elsewhere(host: string, domains: string[]): boolean {
  return host !== location.hostname && domains.some((domain) => within(host, domain));
}
