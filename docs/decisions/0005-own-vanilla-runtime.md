# 0005: Write our own vanilla TypeScript runtime

Status: Adopted by Mike on 2026-11-28

## Problem

The runtime is the part that decides speed, UX and compliance. Existing libraries like CookieConsent v3 are good but bring their own config model and size.

## Constraints

- Loader under 6 KB gzipped, config excluded.
- Config-driven from the published config.
- Consent Mode v2, GPC, TCF hook, WCAG 2.2 AA.

## Choice

A runtime written from scratch in `packages/runtime`, no framework. The banner UI is a separate chunk loaded only without stored consent.

## Rejected alternatives

- Fork CookieConsent v3: faster start, but a fork to maintain and its size to inherit.
- Wrap it as a dependency: fastest, quality capped by upstream.

## Consequences

- More work in milestone 03.
- Full control over the size budget, enforced in CI.

## Affected contracts

[Consent model](../contracts/consent-model.md)

## Amendment, 2026-11-28

Not published to npm: each installation builds and serves the runtime ([0017](0017-no-npm-runtime.md)).
