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
> crumb has no release yet. Everything below is built and tested on the development branch, in Chromium; [what is not done yet](#not-done-yet) is listed at the end.

## Why another consent banner

Most cookie banners are slow, pushy and guess at the law. They load a framework on every page view, hide "Reject" behind a second screen, and leave the agency to find out which cookies the site really sets. Hosted CMPs charge per domain, which hurts once you run fifty client sites.

crumb takes the opposite position on each of these:

- **Fast by construction.** The banner is plain TypeScript with no framework. Its loader is about 4 KB gzipped, and the 6 KB banner UI only loads when there is something to ask. A returning visitor makes no request at all for five minutes after a page view, and one small revalidation after that. The config is compiled into one static, versioned file per site, so the control plane is never in the visitor's request path.
- **Fair by default.** "Reject all" sits next to "Accept all" with the same size and weight, on the first screen. Categories are only preselected where a project allows opt-out for a region, and the GPC signal is honoured there.
- **Built for agencies.** Teams, clients and projects in one install. Each client gets the access you choose: read-only, approve before publish, or edit their own projects.
- **Yours to run.** MIT licensed, no gated enterprise edition. Run it on a cheap PHP host or with Docker.

## What you get

**The banner**
- Bar, box, modal and inline layouts, themed with design tokens: colours, font, radius, spacing, position. A scoped custom CSS field covers the rest; it cannot load anything from another host, and contrast below 4.5:1 is refused.
- Script and iframe blocking through crumb's markup (`data-crumb`, with `type="text/plain"` or `data-src`), plus click-to-load placeholders for YouTube, Maps and other embeds. Host matching stops unmarked tags added later from running, but the browser may already have contacted their host, so tags in the page's HTML need the markup ([what host matching misses](packages/runtime/README.md)).
- Google Consent Mode v2 on every project. IAB TCF 2.3 as a lazy module that only TCF projects load; it needs your own IAB CMP ID. Publishers in the EEA who use Google AdSense, Ad Manager or AdMob need a Google-certified CMP, and crumb is not certified yet. A [Tag Manager template](packages/gtm-template/README.md) sets Consent Mode inside the container.
- Accessibility: axe finds no WCAG 2.2 AA violation in any layout, light or dark, and the banner works by keyboard alone, with focus kept inside the modal and reduced motion respected.

**Languages**
- All 24 official EU languages, plus Norwegian, Turkish and Ukrainian. The German and English texts are drafts waiting for legal review; the other 25 are AI-drafted translations of them, labelled unreviewed until a person checks them. A translation editor marks texts that went stale when the source changed.
- The banner follows the page language and falls back to the project's default.

**Consent modes**
- Opt-in by default. Opt-out with preselected categories per region where the law allows it. Region from your CDN's country header or a built-in lookup on the free DB-IP database.
- Visitors are asked again when the consent scope changes (a service or category added or moved), not on every text edit. After a reject they are left alone for six months by default.

**Cookie scanner**
- Loads each page twice: once without consent to catch anything set too early, once after "Accept all" to find everything else. Findings that run before consent alert the agency.
- Matches findings against your services and the [Open Cookie Database](https://github.com/jkwakman/Open-Cookie-Database), and can ask an AI model to suggest a category, vendor and description for the rest. "Add as service" turns a finding into a service in one step.
- Runs as a Playwright worker (a container, or a scheduled GitHub Action) or through Cloudflare Browser Rendering, so it also works when the control plane sits on shared hosting. Results come back signed with a per-installation secret.

**Consent records**
- Proof of each visitor choice: a random consent ID, the config version, the choices, the mode and region, and a timestamp. IP addresses are cut to their network (/24 or /48) before storage, and only the browser family is kept.
- Retention per team (36 months by default), lookup by consent ID, accept rates per category, and CSV and PDF exports per client or project.

## Run it where you like

| Setup | What it needs | Guide |
| --- | --- | --- |
| Shared PHP host | PHP 8.5, MySQL or MariaDB, one cron line, SSH for setup | [Install on shared PHP hosting](docs/install-shared-host.md) |
| Docker | One server with Docker Compose | [Install with Docker](docs/install-docker.md) |

On a laptop stand-in for a shared host (Apache, PHP-FPM and MySQL), the consent endpoint answers at a p95 of 7 ms at 50 choices per second. The control plane is a Laravel 13 and Vue 3 app. The banner runtime is built and served by each installation; it is not on npm.

## Not done yet

- No release yet: no version tag, no Docker image, and the pre-built zip for shared hosts ([0014](docs/decisions/0014-shared-host-package.md)) is being built.
- The free hosted instance is being prepared and is not live.
- Legal review of the German and English texts, and a person's check of the 22 translations.
- Tested in Chromium only. Firefox and Safari, a real shared host such as all-inkl, a screen reader walkthrough and IAB's CMP Validator have not been tried.
- The Docker image, the scanner's container and GitHub Action, and the Cloudflare scan driver have not run for real yet.

The [milestone index](docs/milestones/README.md) has the full status and the known gaps, and the [technical briefing](docs/technical-briefing.md) the scope.

## Contributing

Issues and pull requests are welcome. Read [CONTRIBUTING.md](CONTRIBUTING.md) first: commits use gitmoji, and AI-assisted contributions are welcome when they are disclosed. Report vulnerabilities privately as described in [SECURITY.md](SECURITY.md).

## License

crumb is licensed under the [MIT License](LICENSE). The cookie catalogue it builds on, the Open Cookie Database, is licensed under Apache-2.0.

---

<div align="center">
  <p>Made by <a href="https://github.com/coderscantina">Coder's Cantina</a> · Maintained by <a href="https://github.com/badmike">Michael Wallner</a></p>
</div>
