# Scanner protocol

Owns how scans are requested, run and reported. The app owns jobs and matching, `packages/scanner` owns crawling. The payloads are `$defs/ScanJob` and `$defs/ScanResult` in [schema.v1.json](schema.v1.json), with fixtures in [packages/fixtures](../../packages/fixtures/README.md). Milestone 06 builds both sides.

## Drivers

A driver turns a scan job into a scan result. All drivers produce the same result format.

| Driver | Runs | Used by |
| --- | --- | --- |
| `playwright-worker` | `packages/scanner` as a container, an ECS scheduled task or a scheduled GitHub Action | Hosted crumb (ECS), Docker self-hosts, shared hosts via GitHub Actions |
| `cloudflare` | Called from the app against Cloudflare Browser Rendering | Shared hosts that don't want to run a worker |

The worker pulls jobs from the app (`GET /api/scanner/jobs`, authenticated with an installation token) and posts results back. The Cloudflare driver runs inside a queued app job. Pull keeps shared hosts reachable without inbound connections to the worker.

## Job

```json
{ "job": "<ulid>", "project": "abc123", "configUrl": "https://cdn.example/p_abc123.js", "pages": ["https://example.com/", "https://example.com/contact"], "maxPages": 50, "passes": ["no-consent", "accept-all"] }
```

Pages come from the project's sitemaps, then the start URLs, capped at 50 per project by default. Scans run weekly and on demand.

A test environment's site often sits behind basic auth ([0026](../decisions/0026-environments.md)). Its job then carries `basicAuth`: the user name, the password and the environment's domains. A driver gives the credentials only to a page on one of those domains or a subdomain of one, and only for that page's own origin, so the browser never answers another host's challenge with them. The app sends them the same way when it reads robots.txt and sitemaps. They are stored encrypted and never shown again in the admin.

## Passes

Every page gets a fresh browser context per pass, so each finding belongs to exactly one page and results don't depend on page order.

1. **no-consent**: load the page, no interaction. Everything set here except crumb's own state and `necessary` services is a **violation**.
2. **accept-all**: load the page, accept everything, then load the page again. Accepting is a call to `window.crumb.acceptAll()`. On a TCF project, where the public API cannot grant consent, it is a click on the real Accept all button on the banner's first layer ([0023](../decisions/0023-tcf-certification-choices.md)). A page where crumb is not running, or a TCF page whose banner does not show, is an error for that page and pass.

A load means the `load` event, then 2 seconds to settle, so tags injected after load are caught. Then record:

- every cookie in the context, first and third party: name, domain, path, lifetime in seconds from that moment (null for session cookies), HttpOnly, Secure, SameSite. Never the value.
- localStorage and sessionStorage keys of the page origin. Never the value.
- each host other than the page host that received a request, with the initiating script's URL where the browser reports it.

crumb's own state is the cookie and the storage key `crumb`, and on TCF projects `crumb-tcf`, which holds the TC string: a storage key, or a cookie when consent is shared across subdomains. It is never a finding.

## Comparing results

Two results are equal when they have the same pages per pass, and per page the same cookies (by name, domain and path, with equal flags and lifetimes within 60 seconds), storage keys and request hosts. Timestamps, job, driver, initiators, ports and order don't count, nor does crumb's own state. `compareScans` in `packages/fixtures` implements this; browsers cap cookie lifetimes (Chromium at 400 days), so expected results list what the browser stores.

## Result

Posted to `POST /api/scanner/results`, signed with HMAC-SHA256 over the body using the installation secret, header `X-Crumb-Signature`.

```json
{ "job": "<ulid>", "driver": "playwright-worker", "startedAt": "...", "finishedAt": "...", "pages": [{ "url": "...", "pass": "no-consent", "cookies": [], "storage": [], "requests": [] }], "errors": [] }
```

## Matching

The app matches each finding against the project's services first, then the pinned Open Cookie Database, then asks the AI classifier. Every match keeps its source (`service`, `ocd`, `ai`). AI suggestions are never applied without a person confirming them. Findings that match no service become suggestions on the project; violations raise an alert to the team.
