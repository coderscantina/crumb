# Milestone 07: IAB TCF 2.3 module

## Outcome

A project can enable TCF: the banner shows purposes and vendors from the GVL, produces valid TC strings, and answers `__tcfapi`, without any cost for non-TCF projects.

## Dependencies and ownership

Requires 01, 03 and 04. Compliance owns `packages/runtime/src/tcf/` and the TCF actions in the app.

## Work

1. Scheduled GVL sync and vendor selection per project.
2. Inline `__tcfapi` stub and the lazy TCF module with purposes, special features, legitimate interest and vendor UI.
3. TC string encoding and storage, validated against iabtcf-es test vectors.
4. CMP ID setting per installation; TCF off when unset ([0007](../decisions/0007-tcf-in-v1.md)).
5. Consent Mode v2 alongside TCF for Google.

## Acceptance criteria

- TC strings for fixture choices decode to the same choices with the reference decoder.
- A non-TCF fixture site loads no TCF code.
- The module passes IAB's CMP validation tooling where it is available without registration.

## Evidence and handoff

Report in `evidence/m07-tcf.md`. Consumed by 10.
