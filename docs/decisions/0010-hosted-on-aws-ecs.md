# 0010: Hosted crumb on the coderscantina AWS account

Status: Adopted by Mike on 2026-11-28

## Problem

The free hosted instance needs a home.

## Constraints

- The coderscantina account (eu-west-1) already runs ECS cluster `nb-clients01`, Aurora MySQL `nb`, Valkey `b10cks` and CloudFront (barkeep inventory).

## Choice

Run hosted crumb as an ECS service on `nb-clients01` in full kit mode with Aurora and Valkey. Banner files go to S3 behind CloudFront, and `CloudFront-Viewer-Country` is the geo source. The scanner worker runs as an ECS scheduled task.

## Rejected alternatives

- Shared-host mode in production: proves the mode, but a slower admin and no reason to on AWS.
- Lambda with Bref: a new deploy path to build.
- all-inkl with Bunny CDN: Mike chose AWS.

## Consequences

- Shared-host mode is proven by CI and a reference all-inkl setup instead.
- Infra changes go through barkeep and need Mike's yes.

## Affected contracts

None directly.

## Amendment, 2026-11-30

- Hosted crumb's Valkey is a new ElastiCache Valkey with cluster mode off, TLS and AUTH, shared by three apps. The Valkey the constraints name has cluster mode on, which Horizon does not run on, and has database 0 only. The new one is not built yet ([hosted](../hosted.md#valkey)).
