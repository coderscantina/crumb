import type { Config, Service } from "./contract.ts";

export interface Blocker {
  /** Adds managed scripts, runs blocked scripts and loads blocked iframes whose service is allowed now, and blocks again loaded iframes whose service is not. */
  release(): void;
  /** Loads the iframes of one service for this page view, without a stored choice. */
  load(frame: HTMLIFrameElement): void;
  /** Services whose scripts ran on this page view. */
  ran: Set<string>;
}

/**
 * Blocks scripts and iframes of services that may not run yet. Only markup marked with data-crumb is blocked
 * reliably. Matching tags without markup by the services' hosts is a safety net: insertions through the DOM
 * methods tag managers use, with src already set, are checked before the browser fetches anything. A
 * MutationObserver sees other insertions, the parser's included, after the browser may have sent the request,
 * and it does not see a src set later (README, what host matching misses).
 * Managed scripts of the config are not in the page at all until their service is allowed.
 */
export function createBlocker(
  config: Config,
  allows: (service: Service) => boolean,
  blockedFrame: (frame: HTMLIFrameElement) => void,
  nonce: string,
): Blocker {
  const services = new Map(config.services.map((service) => [service.key, service]));
  const once = new Set<string>();
  const ran = new Set<string>();
  const unknown = new Set<string>();
  const seen = new WeakSet<Element>();
  let queue = Promise.resolve();
  let managed = config.scripts ?? [];

  const permitted = (key: string | undefined, frame?: boolean): boolean => {
    const service = key ? services.get(key) : undefined;
    return !!service && (allows(service) || (!!frame && once.has(service.key)));
  };

  const byHost = (url: string): string | undefined => {
    const host = new URL(url, location.href).hostname;
    return config.services.find((service) =>
      service.hosts.some((pattern) => (pattern.startsWith("*.") ? host.endsWith(pattern.slice(1)) : host === pattern)),
    )?.key;
  };

  /**
   * The service an element belongs to: the one its markup names, else the one whose host it loads from. A key the
   * project does not list is renamed to the host's service, so a wrong name does not block a tag for good. Not to a
   * necessary one: the markup asks for blocking, and those always run.
   */
  const keyOf = (element: HTMLElement, url: string | null | undefined): string | undefined => {
    const named = element.dataset.crumb;
    const key = named && services.has(named) ? named : url ? byHost(url) : undefined;
    if (!named || named === key) return named ?? key;
    if (!unknown.has(named)) console.warn(`crumb: no service "${named}"`);
    unknown.add(named);
    return key && services.get(key)!.category !== "necessary" ? (element.dataset.crumb = key) : named;
  };

  const guard = (element: Element): void => {
    if (element instanceof HTMLScriptElement) {
      const key = keyOf(element, element.src);
      if (element.type === "text/plain") return;
      if (!key) return;
      if (permitted(key)) ran.add(key);
      else {
        element.type = "text/plain";
        element.dataset.crumb = key;
      }
    } else if (element instanceof HTMLIFrameElement) {
      const src = element.getAttribute("src");
      const key = keyOf(element, src ?? element.dataset.src);
      if (!key) return;
      element.dataset.crumb = key;
      if (src && !permitted(key, true)) {
        element.dataset.src = src;
        element.removeAttribute("src");
      }
      if (element.dataset.src && !permitted(key, true) && !seen.has(element)) {
        seen.add(element);
        blockedFrame(element);
      } else show(element);
    }
  };

  /**
   * Loads a blocked iframe in a timer task. For a frame the parser just added, the MutationObserver's microtask runs
   * before Chromium has finished the frame's initial about:blank, and a src set then sends no request. Microtasks all
   * run that early; a task does not. data-src stays until src is set, so a later pass can still load the frame.
   */
  const show = (frame: HTMLIFrameElement): void => {
    setTimeout(() => {
      const src = frame.dataset.src;
      if (!src || !permitted(frame.dataset.crumb, true)) return;
      frame.removeAttribute("srcdoc");
      frame.removeAttribute("data-src");
      frame.src = src;
    });
  };

  /** Replaces a blocked script with a live copy, in document order, waiting for external scripts that were not async. */
  const run = (blocked: HTMLScriptElement): void => {
    seen.add(blocked);
    queue = queue.then(
      () =>
        new Promise<void>((done) => {
          const script = document.createElement("script");
          for (const { name, value } of blocked.attributes) if (name !== "type") script.setAttribute(name, value);
          script.text = blocked.text;
          // Its own CSP nonce, which browsers hide from the attributes. Never crumb's: markup someone else injected
          // into the page must not pass the site's policy this way.
          script.nonce = blocked.nonce;
          if (script.src && !blocked.async) {
            script.async = false;
            script.onload = script.onerror = () => done();
          } else done();
          ran.add(blocked.dataset.crumb!);
          blocked.replaceWith(script);
        }),
    );
  };

  const release = (): void => {
    // Managed scripts go into <head> once, in config order. The guard below sees them as allowed and records that they ran.
    managed = managed.filter(({ service, src, inline, attributes }) => {
      if (!permitted(service)) return true;
      const script = document.createElement("script");
      for (const name in attributes) script.setAttribute(name, attributes[name]!);
      script.nonce = nonce;
      script.text = inline ?? "";
      if (src) script.src = src;
      script.dataset.crumb = service;
      document.head.append(script);
      return false;
    });
    // A loaded iframe whose service may no longer run is swapped for a copy, which the guard blocks: removing src
    // alone would leave the frame's page running.
    document
      .querySelectorAll<HTMLIFrameElement>("iframe[data-crumb]")
      .forEach((frame) => (frame.dataset.src ? show(frame) : permitted(frame.dataset.crumb, true) || frame.replaceWith(frame.cloneNode())));
    // Before DOMContentLoaded an inline script may not be fully parsed yet.
    if (document.readyState === "loading") return;
    for (const script of document.querySelectorAll<HTMLScriptElement>('script[type="text/plain"][data-crumb]')) {
      if (!seen.has(script) && permitted(script.dataset.crumb)) run(script);
    }
  };

  const check = (node: unknown): void => {
    if (node instanceof Element) guard(node);
    if (node instanceof Element || node instanceof DocumentFragment) node.querySelectorAll("script,iframe").forEach(guard);
  };

  wrap(Node.prototype, ["appendChild", "insertBefore", "replaceChild"], check);
  wrap(Element.prototype, ["append", "prepend", "before", "after", "replaceWith", "insertAdjacentElement"], check);
  new MutationObserver((records) => records.forEach((record) => record.addedNodes.forEach(check))).observe(document, {
    childList: true,
    subtree: true,
  });
  document.addEventListener("DOMContentLoaded", release);
  // A returning visitor's managed scripts load right away, not at DOMContentLoaded.
  release();

  return {
    release,
    load(frame) {
      once.add(frame.dataset.crumb!);
      release();
    },
    ran,
  };
}

/** Wraps DOM insertion methods so every argument is checked before the browser sees it. */
function wrap<T extends object>(proto: T, names: (keyof T & string)[], check: (node: unknown) => void): void {
  for (const name of names) {
    const original = proto[name] as (...nodes: unknown[]) => unknown;
    proto[name] = function (this: unknown, ...nodes: unknown[]): unknown {
      nodes.forEach(check);
      return original.apply(this, nodes);
    } as T[typeof name];
  }
}
