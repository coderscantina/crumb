# Milestone 01: Contracts, fixtures and pinned sources

## Outcome

The consent model and scanner protocol exist as JSON Schemas and TypeScript types, with fixtures every later milestone tests against. Pinned sources are checked out and verified.

## Dependencies and ownership

Requires nothing. Compliance owns `docs/contracts/`, `packages/runtime/src/contract.ts` (types only), `packages/fixtures/`, `sources/`.

## Work

1. Turn the [consent model](../contracts/consent-model.md) into a JSON Schema for the published config and the consent beacon, schema version 1.
2. Turn the [scanner protocol](../contracts/scanner-protocol.md) into JSON Schemas for job and result.
3. Generate or write matching TypeScript types in `packages/runtime/src/contract.ts`.
4. Build fixtures: three configs (opt-in EU, opt-out US-CA, TCF), two static fixture sites with known services (GA4, YouTube, Meta pixel, a late-injected tag), expected scan results.
5. Add a script that checks out `sources/manifest.json` into `.sources/` at the pinned revisions and verifies them.
6. Write the NOTICE entry for the Open Cookie Database.

## Acceptance criteria

- Every fixture validates against its schema in one command.
- The fixture sites load from a local static server and set exactly the cookies the expected results list.
- `.sources/` checkouts match the pinned revisions.

## Evidence and handoff

Report in `evidence/m01-contracts-and-fixtures.md`. Consumed by 03, 04, 05, 06, 07.
