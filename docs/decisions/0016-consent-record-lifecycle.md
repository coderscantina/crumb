# 0016: Consent records outlive their project and are rate limited per network

Status: Adopted by Mike on 2026-11-28

## Problem

Consent records are a client's proof. Milestone 05 deleted them with their project or team, and its only rate limit was per project, which anyone can use up because the project key is public.

## Constraints

- Records hold no raw IP: the network is truncated to /24 or /48 before storage.
- Retention is set per team and enforced by a nightly purge.

## Choice

- Deleting a project or team keeps its consent records until their retention runs out; the nightly purge then removes them. Records of a deleted team are exported only by the operator, through an artisan command.
- The consent endpoint limits each visitor network (/24 or /48) per project, 60 beacons a minute by default and configurable, next to the per-project limit. The truncated network is held in the cache for one minute.
- Retention stays settable from 1 to 120 months, default 36.
- Every role sees the consent records of the projects it can see, client people included.

## Rejected alternatives

- Delete records with the project: the proof is gone before retention ends.
- Ask at deletion: a choice most people make wrong under time pressure.
- A per-network limit on the region lookup too: it costs more cache writes than the lookup.

## Consequences

- The record tables keep their team and project ids without cascading deletes; the purge handles orphaned records.
- One cache write per beacon.

## Affected contracts

[Consent model: consent records](../contracts/consent-model.md#consent-records)
