# Milestone 06: Cookie scanner with two drivers

## Outcome

A team schedules or triggers scans, sees what each site sets before and after consent, gets alerts for violations, and turns findings into services in a click.

## Dependencies and ownership

Requires 01, 03 and 04. Scanner owns `packages/scanner/` and the scanning actions in the app.

## Work

1. Worker package: pull jobs, crawl sitemap pages, two passes, post signed results ([scanner protocol](../contracts/scanner-protocol.md)).
2. Container image and a GitHub Action template for running the worker.
3. Cloudflare Browser Rendering driver as an app job.
4. Job scheduling, installation tokens and secrets, result verification.
5. Matching: project services, Open Cookie Database, AI suggestions ([0012](../decisions/0012-ai-usage.md)).
6. Findings UI with violations, suggestions and AI explanations for clients.

## Acceptance criteria

- Both drivers produce results for the fixture sites that equal the expected results.
- A tampered result is rejected.
- The late-injected tag on the fixture site is found and flagged when it fires before consent.

## Evidence and handoff

Report in `evidence/m06-scanner.md`. Consumed by 09, 10.
