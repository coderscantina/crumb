# Milestone 05: Consent endpoint, records and exports

## Outcome

Every visitor choice becomes a consent record a client can export as proof, and records expire after the team's retention period.

## Dependencies and ownership

Requires 04. Control plane owns the consent controller, record model and exports.

## Work

1. Stateless consent route with rate limit per project, schema validation, IP truncation, browser family.
2. Record storage, append-only, with retention per team and a scheduled purge.
3. Lookup by consent ID, CSV and PDF exports per client and project.
4. Consent stats per project (accept and reject rates per category).
5. Geo lookup endpoint with DB-IP Lite for projects with region overrides.
6. Load test against the shared-host reference.

## Acceptance criteria

- A beacon from the fixture site appears as a record with a truncated IP and no session cookie set.
- Records past retention are purged by the scheduled job, using a controlled clock in tests.
- Exports open and match the stored records.

## Evidence and handoff

Report in `evidence/m05-consent-records.md`. Consumed by 09, 10.
