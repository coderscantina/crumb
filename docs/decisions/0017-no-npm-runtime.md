# 0017: The runtime is served by each installation, not published to npm

Status: Adopted by Mike on 2026-11-28

## Problem

The briefing planned to publish the runtime to npm as `@crumb-consent/runtime`. Sites only need a script tag.

## Constraints

- Every installation already builds the runtime into the files it publishes ([0004](0004-static-config-delivery.md)).

## Choice

The runtime stays a private package in the monorepo. Each installation, self-hosted or hosted, builds and serves it; a site embeds the script tag of its installation's pointer file. Nothing goes to npm.

## Rejected alternatives

- npm as an extra path for developers who bundle the runtime: a second way in to keep compatible across versions, with no one asking for it yet.

## Consequences

- The release has no npm step and no npm org or token is needed.
- A bundled build can come back as a new decision when a developer asks.

## Affected contracts

None directly.
