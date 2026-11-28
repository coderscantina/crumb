# 0004: Deliver banners as static, versioned files

Status: Adopted by Mike on 2026-11-28

## Problem

The banner loads on every page view of every client site. A PHP request per page view would be slow and would not survive shared hosting.

## Constraints

- Shared hosts serve static files well and PHP poorly under load.
- Returning visitors should pay as little as possible.

## Choice

Publishing compiles each project into a versioned file with the runtime and config inlined, cached forever, plus a short-lived pointer file. Texts are separate static files per locale. Shared hosts write to `public/`; hosted writes to S3 behind CloudFront. Consent beacons go to a lean, stateless Laravel route: no session, no cookies, no auth middleware, rate-limited per project and per visitor network ([0016](0016-consent-record-lifecycle.md)).

## Rejected alternatives

- Serving config from a PHP endpoint: a request to PHP on every page view.
- A standalone PHP ingest script: faster, but a second code path with its own validation.
- Log files imported by cron: cheapest, records appear late.

## Consequences

- Config changes reach visitors after the pointer's cache time.
- The consent endpoint must stay fast on PHP-FPM: config and route caches on, minimal middleware.

## Affected contracts

[Consent model: published config](../contracts/consent-model.md#published-config)
