# Technical briefing

Revision 1, agreed with Mike on 2026-11-28.

Nothing described here is built or measured yet.

## Product contract

**Audience.** Agencies that build and run websites for clients, starting with Coder's Cantina and its clients, and any agency or company that self-hosts. Visitors of those sites are the second audience: they get a fast, fair banner.

**Runtime shape.**

- A control plane: a Laravel 13 and Vue 3 app built on a clean copy of kit. Teams manage clients, projects, services, texts, themes and policies, and publish them.
- A banner runtime: vanilla TypeScript, built by each installation ([0017](decisions/0017-no-npm-runtime.md)) and served to visitors as one static, versioned file per project with the config inlined.
- A scanner: a Playwright worker package, plus a driver for Cloudflare Browser Rendering.
- A consent endpoint: a lean, stateless route in the control plane that receives consent beacons.

**First release includes:**

- Tenancy: team, client, project. A project has one or more domains. Client access is set per client: read-only, approve before publish, or edit ([0003](decisions/0003-tenancy.md)).
- Services and categories per project, with cookies, purposes and vendor data.
- Banner layouts bar, box, modal and inline; design tokens for colours, font, radius, spacing and position; a scoped custom CSS field; guardrails that keep reject as prominent as accept ([design](design.md)).
- Script and iframe blocking through crumb's markup, with host matching as a safety net for tags injected after load; click-to-load placeholders for embeds.
- Google Consent Mode v2 on every project.
- IAB TCF 2.3 as a lazy per-project module ([0007](decisions/0007-tcf-in-v1.md)).
- Consent modes opt-in and opt-out with per-region overrides, geo from a CDN header or a lookup endpoint, GPC honoured in opt-out regions ([0006](decisions/0006-consent-modes-and-geo.md)).
- Asking again when the config version changes the consent scope, and a re-ask wait after a reject (policy setting, default 6 months).
- 27 locales: the 24 EU languages, Norwegian, Turkish and Ukrainian. DE and EN legally reviewed, the other 25 AI drafted, human checked and labelled unreviewed ([0009](decisions/0009-locales-and-review.md)).
- Consent records with exports per client ([consent model](contracts/consent-model.md#consent-records)).
- Cookie scanning: sitemap pages, up to 50 per project, weekly and on demand, a no-consent pass and an accept-all pass, matched against the Open Cookie Database ([scanner protocol](contracts/scanner-protocol.md)).
- AI through kit's OpenRouter layer for three jobs: drafting the 25 translations, classifying unknown cookies, explaining scan findings to clients ([0012](decisions/0012-ai-usage.md)).
- Two deployment modes: shared host (PHP-FPM, MySQL or MariaDB, cron) and full kit mode (Docker, Redis, Horizon, Reverb).
- The free hosted instance on AWS, invite only ([0010](decisions/0010-hosted-on-aws-ecs.md), [0013](decisions/0013-hosted-signup-and-dpa.md)).

**Out of scope for the first release:**

- Billing, plans and self-serve signup.
- Self-serve IAB registration for self-hosters. They bring their own CMP ID or leave TCF off.
- Google-certified CMP status and the actual IAB registration of hosted crumb, which happen when a client needs TCF.
- Full banner template overrides.
- Consent sharing across domains.
- A marketing website. The GitHub README is the front page until then.
- Postgres support.
- Native app SDKs.

## Architecture

**Stack.** PHP 8.5, Laravel 13, Vue 3, TypeScript, Tailwind 4, reka-ui, vue-i18n, bun, MariaDB 11 or MySQL 8, SQLite for dev and tests, Redis 7 in full mode. Playwright for the scanner. All inherited from kit at the pinned revision except the runtime and scanner packages.

**Repository.** One monorepo ([0011](decisions/0011-repo-and-ci.md)):

```
app/, resources/, database/, ...   the control plane (kit layout)
packages/runtime/                  the banner runtime, built and served by each installation
packages/scanner/                  the Playwright worker and driver contract
packages/fixtures/                 shared configs, sites and expected results
locales/                           legal text sources per locale
```

**Process model.**

| Process | Shared-host mode | Full mode |
| --- | --- | --- |
| Web | PHP-FPM, no Octane | FrankenPHP and Octane |
| Queue | database queue, drained by cron (`schedule:run`) | Horizon on Redis |
| Cache and reactive registry | database | Redis |
| Live updates | polling every 30 s (kit fallback) | Reverb |
| Scanner | GitHub Action or Cloudflare driver, results by signed webhook | Worker container or ECS scheduled task |
| Banner delivery | files written to `public/`, optional CDN | S3 and CloudFront on hosted |

**Kit patterns and how crumb applies them.**

| Kit pattern | In crumb |
| --- | --- |
| REST for forms, uploads, downloads | Publishing, consent exports, scan triggers, the consent endpoint |
| Reactive queries and mutations | Project editors, scan results, consent stats, so a team sees each other's edits |
| Versioned mutations | Editing services, texts and themes, so two editors don't overwrite each other |
| Roles and policies | Extended with a team scope and client rights ([0003](decisions/0003-tenancy.md)) |
| AI actions | Translation drafts, cookie classification, finding explanations |
| `bin/gate`, `bin/release`, CalVer | Kept, extended with runtime and scanner checks |
| Generators | Used for every new query, mutation, endpoint and AI action |

## Data and compatibility

- **Storage.** MySQL or MariaDB in production, SQLite for dev and tests, plain Eloquent with no vendor features ([0002](decisions/0002-kit-clean-copy-with-shared-host-mode.md)).
- **Published configs** are build artifacts, regenerated from the database on publish. They are never edited or stored in Git.
- **Consent records** live in the database, are append-only, and expire after the team's retention period.
- **Compatibility promises** once released: a published project URL keeps working across versions, and a runtime version keeps reading configs of the same schema major. The [consent model](contracts/consent-model.md) owns the schema version.
- **Imports.** None in the first release.

## Security and privacy

- Identity comes from kit: sessions, TOTP, invites, roles. Team scope isolates every query, mutation and endpoint by team. Tests prove cross-team access fails.
- The consent endpoint is stateless: no session, no cookies, no auth. It is rate-limited per project and per visitor network ([0016](decisions/0016-consent-record-lifecycle.md)) and validates the project key and config version.
- Consent records hold no raw IP. IPv4 is truncated to /24, IPv6 to /48 before storage. They store the browser family, not the user agent string.
- Hosted crumb is a data processor for each team. Signup includes a clickwrap DPA ([0013](decisions/0013-hosted-signup-and-dpa.md)).
- The runtime never sets a cookie or storage item before a choice except its own consent state after the choice. It never loads third-party code itself.
- Custom CSS is scoped to the banner root and sanitized so it cannot load remote resources.
- Scanner results reach the app only through signed webhooks with a per-installation secret.
- Secrets live in environment variables. No secrets, real consent records or client site data in Git, fixtures or evidence.

## Targets

| Target | Number | How it is measured | Status |
| --- | --- | --- | --- |
| Runtime loader | under 4 KB gzipped, config excluded; under 4.5 KB for projects with an opt-out region | Size budget check in CI on every runtime change | Agreed, back from 5 KB on 2026-12-03 ([0015](decisions/0015-performance-targets.md)) |
| Banner UI chunk | under 6.5 KB gzipped (raised from 5 KB to 5.5 KB by Mike on 2026-12-01 for the 2027 banner design, then to 6 KB the same day for the crumb mark on the settings button and the language switcher; to 8 KB "for now" on 2026-12-02 for choices per service, [0028](decisions/0028-choices-per-service.md); back to 6.5 KB on 2026-12-03), only loaded without stored consent | Same check | Agreed |
| Returning visitor | one request, about 2 KB | Playwright network log against the fixture site | Agreed |
| Layout shift | CLS 0 from the banner | Playwright with the Layout Instability API | Agreed |
| Main thread | no task over 50 ms from the runtime | Playwright long task observer, mid-range mobile throttling | Agreed |
| TCF module | loaded only on TCF projects, under 5 KB gzipped | Network log on a non-TCF fixture, size budget check | Agreed |
| Accessibility | WCAG 2.2 AA | axe in Playwright plus a keyboard-only walkthrough | Agreed |
| Consent endpoint on shared host | p95 under 100 ms | Load test against the shared-host reference setup | Agreed |

The reference machine for runtime numbers is Playwright Chromium with 4x CPU throttling and a fast 4G profile. The shared-host reference is an all-inkl account with config and route caches on. Mike adopted every target on 2026-11-28 ([0015](decisions/0015-performance-targets.md)).

## Release

- MIT for the whole monorepo ([0001](decisions/0001-mit-and-free-hosted.md)).
- Public repo `coderscantina/crumb` on GitHub. CI and deploys in GitHub Actions ([0011](decisions/0011-repo-and-ci.md)).
- CalVer releases with kit's `bin/release`. The runtime is not published to npm; each installation serves it ([0017](decisions/0017-no-npm-runtime.md)).
- Self-host distribution: a Docker image. For shared hosts, a pre-built zip with a web installer ([0014](decisions/0014-shared-host-package.md)).
- Hosted crumb deploys to the coderscantina AWS account ([0010](decisions/0010-hosted-on-aws-ecs.md)).
