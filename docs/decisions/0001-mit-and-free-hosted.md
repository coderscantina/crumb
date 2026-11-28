# 0001: MIT licence and a free hosted instance

Status: Adopted by Mike on 2026-11-28

## Problem

crumb is open source and also runs as a hosted instance. The licence decides whether others may resell it and how freely agencies embed the runtime.

## Constraints

- The runtime is embedded on client sites, so its licence must never worry a client's lawyer.
- Mike wants maximum adoption and no gated edition.

## Choice

MIT for the whole monorepo, copyright Coder's Cantina. Hosted crumb is free, funded by donations, with no billing in the first release.

## Rejected alternatives

- AGPL app with MIT runtime: protects the hosted offer from closed forks, but Mike prefers adoption over protection.
- FSL or BSL: source-available, not OSI open source, some agencies avoid it.
- Free tier plus paid plans: needs billing, quotas and plan logic before there is demand.

## Consequences

- Anyone may resell crumb as a service. Accepted.
- No billing code. Fair-use limits come from [0013](0013-hosted-signup-and-dpa.md).
- The Open Cookie Database (Apache-2.0) ships with attribution in a NOTICE file.

## Affected contracts

None directly.
