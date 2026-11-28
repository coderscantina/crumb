# Milestone 10: Integrated release gate

## Outcome

The first CalVer release is cut: app, Docker image and the shared-host zip with its web installer, with every target measured. The runtime is not published to npm ([0017](../decisions/0017-no-npm-runtime.md)).

## Dependencies and ownership

Requires 02 to 09. Platform owns the release workflow; every role signs off its module.

## Work

1. End-to-end run on both modes: create, publish, visit, consent, scan, export.
2. Measure every target in the [technical briefing](../technical-briefing.md#targets) and record the numbers.
3. Security pass over tenant isolation, the consent endpoint, custom CSS and the scanner webhook.
4. Install guides for Docker and shared hosting, README updated from plans to facts.
5. Release with `bin/release` and GitHub release notes.

## Acceptance criteria

- Every acceptance criterion of 02 to 09 still passes on the release commit.
- All agreed targets met; any missed proposed target is reported to Mike before release.
- A self-hoster can install from the guides alone, checked on a clean machine and on the shared-host reference.

## Evidence and handoff

Report in `evidence/m10-release-gate.md`.
