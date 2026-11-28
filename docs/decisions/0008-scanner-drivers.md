# 0008: Driver-based scanner: Playwright worker and Cloudflare

Status: Adopted by Mike on 2026-11-28

## Problem

Scanning needs a headless browser, which shared hosts can't run.

## Constraints

- Same results whatever runs the browser.
- Shared hosts can't accept inbound connections to a worker reliably.

## Choice

Two drivers behind one result format. The Playwright worker pulls jobs and posts signed results; it runs as a container, an ECS scheduled task (hosted) or a scheduled GitHub Action. The Cloudflare Browser Rendering driver runs inside an app job for shared hosts without a worker.

## Rejected alternatives

- GitHub Actions only: binds self-hosters to GitHub and its limits.
- An external browser API only: a paid third party sees every client site.
- Browserless or a generic CDP endpoint as the second driver: Cloudflare has the cheaper entry.

## Consequences

- Hosted crumb uses the worker so no third-party browser vendor sees client sites.
- Using the Cloudflare driver adds Cloudflare as a sub-processor for that installation.

## Affected contracts

[Scanner protocol](../contracts/scanner-protocol.md)
