# Scanning

How an install scans its projects' sites ([0008](decisions/0008-scanner-drivers.md)). The wire formats are the [scanner protocol](contracts/scanner-protocol.md); the worker is [packages/scanner](../packages/scanner/README.md); the app side is `app/Actions/Scanning`.

## What a scan does

A scan of a project loads each of its pages in a fresh browser context twice: once without consent, and once after accepting everything and reloading. Accepting is a call to `window.crumb.acceptAll()`, except on a TCF project: there only a click in the banner grants consent, so the scanner clicks the first layer's real Accept all button ([0023](decisions/0023-tcf-certification-choices.md)). If that banner does not show within 15 seconds, the page's accept-all pass is an error. Both drivers run the same page scan. It records every cookie (never a value), the page origin's storage keys and every third-party host. Requests to the config's consent endpoint are aborted, so a scan never becomes a consent record; the `/region` lookup stays allowed.

The pages are fixed when a driver claims the scan: the pages of the sitemaps the start URLs' `robots.txt` names (or `/sitemap.xml`, one level of sitemap index), then the start URLs, at most 50 (`CRUMB_SCANNER_MAX_PAGES`), always keeping the start URLs. A project's start URLs default to `https://<domain>/` for each domain; the Scans tab sets others, which must be on the project's domains.

Every published project with weekly scanning on (the default) is scanned once a week: `scans:schedule` runs hourly from the scheduler and queues the ones that are due. "Scan now" in the title row of a project's Scans queues one at once. A project has at most one queued or running scan.

## Findings

The app keeps one finding per cookie (name and domain), storage key or third-party host, across pages and passes. crumb's own `crumb` cookie and storage key, and requests to crumb's own hosts or the project's own domains, are never findings. Each finding is matched when it is read, so adding a service updates it at once:

1. the project's services, with the runtime's rules (exact name or `prefix*`, exact host or `*.suffix`, a cookie also by its domain);
2. the pinned Open Cookie Database, `resources/data/open-cookie-database.json` (cookies and storage keys only; its domain column is too irregular for hosts);
3. an AI suggestion (`scans.suggest`), asked for by a person, stored as a suggestion and never applied on its own.

A finding no service covers is also compared with the service catalogue (`resources/catalog/services.json`) in the browser, by the same rules. One that belongs to an entry the project lacks names it and offers to add it in one click. The catalogue lists the common cloud content management systems (Storyblok, b10cks, Contentful, Sanity, Prismic, DatoCMS, Hygraph, Contentstack, Strapi Cloud, Kontent.ai, Builder.io) as necessary services, because they deliver the site's own content. YouTube's entry includes its thumbnail hosts (`img.youtube.com`, `*.ytimg.com`): a thumbnail loaded before consent is a request to Google and stays a violation. Three entries cover cookies a site sets itself, matched by name: `i18n_redirected` (Nuxt i18n), `PHPSESSID` and `laravel_session`. They are necessary and name no vendor; adding one fills in the project's client and privacy policy, and asks for the policy in the service dialog when the project has none.

A **violation** is a finding from the no-consent pass that is not a necessary service's. On a project with advanced Consent Mode that includes what Google tags contact before a choice ([Consent Mode](google-certification.md#consent-mode-basic-and-advanced)). A scan with violations notifies the team's own people who manage projects (`scans.violations`, mail by default); the client's people see them on the project. "Add as service" opens the service dialog prefilled from the finding. "Explain" (`scans.explain`) streams a plain-language summary for clients. Both AI features hide without `OPENROUTER_API_KEY`; OpenRouter then sees scan findings, never consent records ([0012](decisions/0012-ai-usage.md)).

## Reports

A finished scan has a report a client can read without an account: the project, when the scan ran, the pages it covered, its findings matched against the services as they are now, and what appeared or went away since the project's finished scan before it. It names none of the agency's people.

- **Share report** above a scan's findings (for whoever may change the project) makes a link to `/reports/scans/<scan>?expires=…&signature=…`. The page passes the expiry and signature on to `GET /api/scan-reports/<scan>`, which Laravel's `signed` middleware checks against `APP_KEY`. The signature covers the scan id and the expiry, so a link opens that one report for 30 days (`App\Actions\Scanning\ScanReportLink::DAYS`) and nothing else; a changed or expired link answers 403. There is no way to revoke a single link before it expires short of rotating `APP_KEY`.
- **Weekly report by email** in a project's Schedule panel is a per-person opt-in: off, this project, or every project of its client (`scan_report_subscriptions`). Every role that sees the project may opt in, a client's person included. `scans:reports` runs Monday at 07:00 from the scheduler and sends each subscriber one `scans.report` notification with the latest finished scan of every project they follow and may still see, clean ones included, each with a fresh 30-day link. A project not scanned yet is listed as such.
- The violation alert (`scans.violations`) is unchanged.

## Driver: the worker (default)

`CRUMB_SCANNER_DRIVER=worker`. Scans wait until a worker pulls them, so the install needs no inbound connection to the worker.

1. On the install, as root: **Scanners** in the admin, **Connect a worker**, and a name for what runs it, such as `github`. The page shows `CRUMB_URL`, `CRUMB_SCANNER_TOKEN` and `CRUMB_SCANNER_SECRET` once; only the token's hash is stored. It lists every worker with when it last polled, and **Revoke** stops one. A shared host without a shell does it there; with a shell, `php artisan scanner:install <name>` prints the same three values and `php artisan scanner:revoke <name>` stops it. A worker pulls the scans of every team, so the page needs `scanners.manage`, which no role grants and only root holds.
2. Run the worker with those three variables, one of:
   - **Container** (Docker self-hosts, hosted ECS): `docker build -t crumb-scanner packages/scanner`, then `docker run --rm -e CRUMB_URL -e CRUMB_SCANNER_TOKEN -e CRUMB_SCANNER_SECRET crumb-scanner` keeps polling every minute; add `--once` for a scheduled task that drains the waiting jobs and exits.
   - **GitHub Actions** (shared hosts): copy `packages/scanner/deploy/github-action.yml` to `.github/workflows/` of any repository and set the variable and two secrets it names. It runs every 30 minutes and on demand.
   - **Bun**: `bun install` in `packages/scanner`, `bunx playwright install chromium-headless-shell`, then `bun src/cli.ts [--once]`.

A worker that scans domains other teams choose from inside your network runs with `CRUMB_SCANNER_PUBLIC_ONLY=1` (or `--public-only`): its browser then loads public addresses only, never the VPC, the LAN or a metadata endpoint, checked after DNS resolution ([packages/scanner](../packages/scanner/README.md#public-sites-only)). Hosted crumb sets it, and its network rules allow the scanner task nothing but public addresses on port 443 ([hosted](hosted.md)), so a site that only answers on plain `http://` cannot be scanned there.

A claim without a result after `CRUMB_SCANNER_CLAIM_TIMEOUT` minutes (60) is handed out again. The worker signs each result with HMAC-SHA256 of the exact body using the secret, as lowercase hex in `X-Crumb-Signature`; the app refuses a result whose signature does not match, that answers a job another installation claimed, that arrives twice, or that carries anything `$defs/ScanResult` does not allow, cookie values included.

## Driver: Cloudflare Browser Run

`CRUMB_SCANNER_DRIVER=cloudflare` with `CLOUDFLARE_ACCOUNT_ID` and `CLOUDFLARE_BROWSER_TOKEN` (a token with the "Browser Run - Edit" permission). For shared hosts that do not want to run a worker; Cloudflare becomes a sub-processor of the install.

Each scan runs in the queued `RunCloudflareScan` job. Every page and pass is one call to Cloudflare's `/script` endpoint, which runs the worker's own page scan (`packages/scanner/src/page-scan.js`) next to a browser; `CLOUDFLARE_BROWSER_CONCURRENCY` (3, the free plan's browser limit) sessions run at once and are closed at the end. A 50-page scan is 100 calls: it fits the paid plan easily, while the free plan's 10 browser minutes a day cover only a few small sites.

On a shared host the queue is drained by the scheduler's cron line. The job may run for minutes, so set `DB_QUEUE_RETRY_AFTER` above that (for example 1900), or a second worker picks it up while it still runs; the job then sees the scan is claimed and stops.

Cloudflare's browsers load pages from the internet, so they cannot reach `*.localhost`, a LAN address or a site behind a login. Point the start URLs at public addresses; a staging site needs to be reachable from Cloudflare. The driver was built against Cloudflare's documentation and tested against a stand-in (`packages/scanner/test/fake-cloudflare.ts`), never against Cloudflare itself.

## Checks

- `tests/Feature/ScannerInstallation` runs in `bin/gate`: root lists, connects and revokes workers; an owner without root can do neither; a revoked token is refused.
- `tests/Feature/Scan` runs in `bin/gate`: claims, signatures, tampering and replays, matching, sitemaps, the Cloudflare driver against faked responses, scheduling with a moved clock, the AI actions with the fake model, report links (another scan, a moved expiry, a changed signature, an expired link), the weekly report, and cross-team and cross-client cases for every query, mutation and AI action.
- `bun run check` in `packages/scanner` runs the worker against every fixture deployment with the real runtime.
- `bun tests/e2e/scan.ts` (after `bun run build`) runs both drivers through the app against the fixture sites, then shares a report, opens it signed out, refuses a changed link and follows the link in the weekly email.
