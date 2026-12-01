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

## Passes

Every page gets a fresh browser context per pass, so each finding belongs to exactly one page and results don't depend on page order.

1. **no-consent**: load the page, no interaction. Everything set here except crumb's own state and `necessary` services is a **violation**.
2. **accept-all**: load the page, accept everything, let the page settle, then load the page again. The reload would abort whatever accepting had just unblocked, so that finishes first. Accepting is a call to `window.crumb.acceptAll()`. On a TCF project, where the public API cannot grant consent, it is a click on the real Accept all button on the banner's first layer ([0023](../decisions/0023-tcf-certification-choices.md)). A page where crumb is not running, runs it for another project than the job's, or a TCF page whose banner does not show, is an error for that page and pass. So is a page where, after the reload, `window.crumb.state()` does not report a stored choice (a consent ID) with every category accepted: the second load was then not a page after consent. So is a page that answers with an error status. One that answers 401 asks for a login, and its error says so: crumb does not scan pages behind a login, so a test environment behind one is not scanned ([0026](../decisions/0026-environments.md)).

A load means the `load` event, then settling, so tags injected after load are caught. The page settles the same way after accepting. It has settled when both are true:

- at least 2 seconds have passed since the `load` event, or since accepting, and
- the network is idle: no request of the page or its frames has been in flight for 500 ms. WebSocket traffic doesn't count.

A page that never gets there, such as one with long polling, an open event stream or a steady stream of analytics requests, stops settling after 10 seconds, and the scan goes on. That is not an error. 10 seconds leaves a slow machine 8 seconds beyond the floor. An accept-all pass settles three times, so even a page that is never idle and takes the full 30 seconds for both loads stays within the 120 seconds one Cloudflare `/script` call gets. A load and pass that takes longer than 120 seconds in all is stopped and is an error.

Then record:

- every cookie in the context, first and third party: name, domain, path, lifetime in seconds from that moment (null for session cookies), HttpOnly, Secure, SameSite. Never the value.
- localStorage and sessionStorage keys of the page origin. Never the value.
- each host other than the page host that received a request, with the initiating script's URL where the browser reports it.

Each list holds at most 1,000 entries per page and pass, and entries longer than the result allows (names and domains 255 characters, paths 1,024, initiators 2,048, which then become null) are left out, so one hostile page cannot make the result invalid.

crumb's own state is the cookie and the storage key `crumb`, or `crumb-<project key>` on a test environment (`state` in the config), and on TCF projects `crumb-tcf` (`crumb-<project key>-tcf` on a test environment), which holds the TC string: a storage key, or a cookie when consent is shared across subdomains. It is never a finding.

## Comparing results

Two results are equal when they have the same pages per pass, and per page the same cookies (by name, domain and path, with equal flags and lifetimes within 60 seconds), storage keys and request hosts. Timestamps, job, driver, initiators, ports and order don't count, nor does crumb's own state. `compareScans` in `packages/fixtures` implements this; browsers cap cookie lifetimes (Chromium at 400 days), so expected results list what the browser stores.

## Result

Posted to `POST /api/scanner/results`, signed with HMAC-SHA256 over the body using the installation secret, header `X-Crumb-Signature`.

```json
{ "job": "<ulid>", "driver": "playwright-worker", "startedAt": "...", "finishedAt": "...", "pages": [{ "url": "...", "pass": "no-consent", "cookies": [], "storage": [], "requests": [] }], "errors": [] }
```

A result the app refuses (a bad signature aside) fails its scan with the reason, so it is not handed out again, and the worker goes on with its next job. A claim that times out is handed out again once; the second time out fails the scan.

## Matching

The app matches each finding against the project's services first, then the pinned Open Cookie Database, then asks the AI classifier. Every match keeps its source (`service`, `ocd`, `ai`). AI suggestions are never applied without a person confirming them. Findings that match no service become suggestions on the project; violations raise an alert to the team.
