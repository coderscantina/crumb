// Stand-in for the banner runtime, so fixture sites can be scanned before milestone 03 lands.
// It implements only what the expected scan results depend on: markup blocking, blocking of
// scripts injected later by service host, managed scripts, the crumb cookie, window.crumb.acceptAll() and, on TCF
// projects, an Accept all button in place of it.
(() => {
  const config = self.crumbConfig;
  const stored = document.cookie.match(/(?:^|; )crumb=([^;]*)/);
  let choices = stored ? JSON.parse(decodeURIComponent(stored[1])) : {};

  const serviceByKey = (key) => config.services.find((service) => service.key === key);
  const allowed = (service) => !!service && (service.category === "necessary" || choices[service.category] === true);
  const serviceByUrl = (url) => {
    const host = new URL(url, location.href).hostname;
    return config.services.find((service) =>
      service.hosts.some((pattern) => (pattern.startsWith("*.") ? host.endsWith(pattern.slice(1)) : host === pattern)),
    );
  };

  for (const method of ["appendChild", "insertBefore"]) {
    const original = Node.prototype[method];
    Node.prototype[method] = function (node, ...rest) {
      if (node instanceof HTMLScriptElement && node.src && !node.dataset.crumb) {
        const service = serviceByUrl(node.src);
        if (service && !allowed(service)) {
          node.type = "text/plain";
          node.dataset.crumb = service.key;
        }
      }
      return original.call(this, node, ...rest);
    };
  }

  let managed = config.scripts ?? [];

  const unblock = () => {
    managed = managed.filter((entry) => {
      if (!allowed(serviceByKey(entry.service))) return true;
      const script = document.createElement("script");
      for (const [name, value] of Object.entries(entry.attributes ?? {})) script.setAttribute(name, value);
      if (entry.src) script.src = entry.src;
      else script.text = entry.inline;
      document.head.appendChild(script);
      return false;
    });
    for (const blocked of document.querySelectorAll('script[type="text/plain"][data-crumb]')) {
      if (!allowed(serviceByKey(blocked.dataset.crumb))) continue;
      const script = document.createElement("script");
      for (const attribute of blocked.attributes) if (attribute.name !== "type") script.setAttribute(attribute.name, attribute.value);
      script.text = blocked.text;
      blocked.replaceWith(script);
    }
    for (const frame of document.querySelectorAll("iframe[data-crumb][data-src]")) {
      if (!allowed(serviceByKey(frame.dataset.crumb))) continue;
      frame.src = frame.dataset.src;
      frame.removeAttribute("data-src");
    }
  };

  const acceptAll = () => {
    choices = Object.fromEntries(config.categories.filter((c) => c.key !== "necessary").map((c) => [c.key, true]));
    document.cookie = `crumb=${encodeURIComponent(JSON.stringify(choices))}; path=/; max-age=31536000; samesite=lax`;
    unblock();
  };

  // On a TCF project only a click in the banner grants consent, so the API accepts nothing there and the stand-in
  // shows the first layer's two main choices where the runtime does: Reject all, then Accept all.
  self.crumb = { acceptAll: () => config.tcf || acceptAll() };
  const banner = () => {
    if (!config.tcf || stored) return;
    const root = document.createElement("div");
    root.setAttribute("data-crumb-banner", "");
    root.attachShadow({ mode: "open" }).innerHTML =
      '<section class="layer"><div class="actions"><button class="button">Reject all</button><button class="button">Accept all</button></div></section>';
    root.shadowRoot.querySelectorAll("button")[1].onclick = () => {
      acceptAll();
      root.remove();
    };
    document.body.prepend(root);
  };

  const ready = () => {
    unblock();
    banner();
  };
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", ready);
  else ready();
})();
