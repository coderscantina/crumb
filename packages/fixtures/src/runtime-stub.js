// Stand-in for the banner runtime, so fixture sites can be scanned before milestone 03 lands.
// It implements only what the expected scan results depend on: markup blocking, blocking of
// scripts injected later by service host, managed scripts, the crumb cookie and window.crumb.acceptAll().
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

  self.crumb = {
    acceptAll() {
      choices = Object.fromEntries(config.categories.filter((c) => c.key !== "necessary").map((c) => [c.key, true]));
      document.cookie = `crumb=${encodeURIComponent(JSON.stringify(choices))}; path=/; max-age=31536000; samesite=lax`;
      unblock();
    },
  };

  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", unblock);
  else unblock();
})();
