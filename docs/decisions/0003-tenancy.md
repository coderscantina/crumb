# 0003: Team, client and project tenancy with per-client rights

Status: Adopted by Mike on 2026-11-28

## Problem

Agencies run many clients, each with one or more sites. Kit is single-tenant: ability strings carry no scope.

## Constraints

- Clients must only ever see their own projects.
- Kit's docs plan a scope argument on `can()`.

## Choice

Team scope goes into the kit layer in this repo: every model below a team carries `team_id`, `can()` gains a scope argument, and a global scope enforces it. Client and Project are crumb models. A team member has a team role; a client user belongs to one client. The agency sets each client's rights: read-only, approve before publish, or edit own projects.

## Rejected alternatives

- Team and project only: no way to give a client access to just their projects.
- One installation per agency: no tenancy code, many installs to run.
- Clients always view and approve: Mike chose rights configurable per client.

## Consequences

- Every query, mutation and endpoint needs a cross-team and cross-client test.
- Publishing gains an optional approval step.

## Affected contracts

None directly.

## Amendment, 2026-11-29

A publish whose change list shows nothing a visitor would notice (for example regenerated files after an upgrade) goes live without the client's approval, and the client's people are told in their inbox afterwards. Every publish a visitor would notice still waits for approval when the client has that right.
