<div align="center">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="brand/mark-on-dark.svg">
  <img src="brand/mark-on-light.svg" alt="crumb" width="112">
</picture>

# crumb

**Cookie consent that respects visitors and page speed.** A self-hostable consent platform for agencies: one place to run banners, cookie scans and consent records for every client and every site. A 6 KB banner, every EU language, honest defaults.

[![License: MIT](https://img.shields.io/badge/license-MIT-0b0b0d.svg)](LICENSE)
[![Status: in development](https://img.shields.io/badge/status-in%20development-fbfaf6.svg?labelColor=0b0b0d)](docs/milestones/README.md)
[![Consent Mode v2](https://img.shields.io/badge/Google%20Consent%20Mode-v2-0b0b0d.svg)](docs/contracts/consent-model.md)
[![IAB TCF 2.3](https://img.shields.io/badge/IAB%20TCF-2.3-0b0b0d.svg)](docs/decisions/0007-tcf-in-v1.md)

[Roadmap](docs/milestones/README.md) · [How it works](docs/technical-briefing.md) · [Contributing](CONTRIBUTING.md) · [Security](SECURITY.md)

</div>

> [!NOTE]
> crumb is in active development and has no release yet. This README describes what the first release ships. The [milestone index](docs/milestones/README.md) shows where things stand.

## Why another consent banner

Most cookie banners are slow, pushy and guess at the law. They load a framework on every page view, hide "Reject" behind a second screen, and leave the agency to find out which cookies the site really sets. Hosted CMPs charge per domain, which hurts once you run fifty client sites.

crumb takes the opposite position on each of these:

- **Fast by construction.** The banner is plain TypeScript with no framework, under 6 KB gzipped. Returning visitors load about 2 KB and never see a layout shift. The config is compiled into one static, versioned file per site, so the server is never in the visitor's request path.
- **Fair by default.** "Reject all" sits next to "Accept all" with the same weight, on the first screen. Pre-ticked boxes only appear where the law allows opt-out, and the GPC signal is honoured there.
- **Built for agencies.** Teams, clients and projects in one install. Each client gets the access you choose: read-only, approve before publish, or full edit.
- **Yours to run.** MIT licensed, no gated enterprise edition. Run it on a cheap PHP host, on Docker, or use the free hosted instance.

## What you get

**The banner**
- Bar, box, modal and inline layouts, themed with design tokens: colours, font, radius, spacing, position. A scoped custom CSS field covers the rest, and guardrails keep it compliant.
- Script and iframe blocking that also catches tags injected after page load, plus click-to-load placeholders for YouTube, Maps and other embeds.
- Google Consent Mode v2 out of the box. IAB TCF 2.3 as a lazy module that only sites selling programmatic ads pay for.
- WCAG 2.2 AA: a real dialog, full keyboard support, focus management, reduced motion.

**Languages**
- All 24 official EU languages from day one. German and English texts are reviewed by a lawyer; the other 22 are reviewed translations of them, clearly labelled until a review lands.
- The banner follows the page language and falls back cleanly.

**Consent modes**
- Opt-in for the EU, the UK and Switzerland. Opt-out with preselected categories where the law allows it. Per-region overrides on every project, with geo from your CDN or a built-in lookup.
- Visitors are asked again when the consent scope actually changes, not on every edit.

**Cookie scanner**
- Crawls each site twice: once without consent to catch anything set too early, once after "Accept all" to find everything else.
- Matches findings against the [Open Cookie Database](https://github.com/jkwakman/Open-Cookie-Database) and suggests a category, vendor and description for the rest.
- Runs as a Playwright worker (a container or a scheduled GitHub Action) or through Cloudflare Browser Rendering, so it also works when the control plane sits on shared hosting.

**Consent records**
- Proof of consent per visitor choice: a random ID, the config version, the choices and a timestamp. IPs are truncated before they are stored.
- Retention you can configure per team, and exports per client for audits.

## Run it where you like

| Setup | What it needs | Good for |
| --- | --- | --- |
| Shared PHP host | PHP, MySQL or MariaDB, cron | Agencies on all-inkl and similar hosts |
| Docker | One image, MariaDB, Redis | A VPS, Coolify, ECS |
| Hosted | An invite | Trying crumb without running anything |

The control plane is a Laravel 13 and Vue 3 app. The banner runtime is published to npm as `@crumb-consent/runtime`, so you can also embed it without the platform. Install guides arrive with the first release.

## Roadmap

The work is planned in ten milestones, from the contracts through the runtime, the control plane, the scanner and TCF to the hosted launch. The [milestone index](docs/milestones/README.md) has the order and status, and the [technical briefing](docs/technical-briefing.md) has the full scope.

## Contributing

Issues and pull requests are welcome. Read [CONTRIBUTING.md](CONTRIBUTING.md) first: commits use gitmoji, and AI-assisted contributions are welcome when they are disclosed. Report vulnerabilities privately as described in [SECURITY.md](SECURITY.md).

## License

crumb is licensed under the [MIT License](LICENSE). The cookie catalogue it builds on, the Open Cookie Database, is licensed under Apache-2.0.

---

<div align="center">
  <p>Made by <a href="https://github.com/coderscantina">Coder's Cantina</a> · Maintained by <a href="https://github.com/badmike">Michael Wallner</a></p>
</div>
