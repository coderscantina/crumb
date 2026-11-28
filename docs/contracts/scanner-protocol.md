# Scanner protocol

Owns how scans are requested, run and reported. The app owns jobs and matching, `packages/scanner` owns crawling. Milestone 01 turns the payloads into JSON Schemas with fixtures; milestone 06 builds both sides.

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

1. **no-consent**: a fresh browser context, no interaction. Everything set here except crumb's own state and `necessary` services is a **violation**.
2. **accept-all**: a fresh context, the banner's accept-all is triggered through the runtime's public API, then the pages load again.

For each pass and page, record cookies (name, domain, path, expiry, flags), localStorage and sessionStorage keys, and third-party request hosts with the initiating script where known.

## Result

Posted to `POST /api/scanner/results`, signed with HMAC-SHA256 over the body using the installation secret, header `X-Crumb-Signature`.

```json
{ "job": "<ulid>", "driver": "playwright-worker", "startedAt": "...", "finishedAt": "...", "pages": [{ "url": "...", "pass": "no-consent", "cookies": [], "storage": [], "requests": [] }], "errors": [] }
```

## Matching

The app matches each finding against the project's services first, then the pinned Open Cookie Database, then asks the AI classifier. Every match keeps its source (`service`, `ocd`, `ai`). AI suggestions are never applied without a person confirming them. Findings that match no service become suggestions on the project; violations raise an alert to the team.
