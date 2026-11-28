# 0014: Ship a pre-built archive for shared hosting

Status: Adopted by Mike on 2026-11-28

## Problem

Self-hosters on shared PHP hosts often have no shell, Composer or bun. The release format for them is not decided.

## Constraints

- Shared-host mode exists ([0002](0002-kit-clean-copy-with-shared-host-mode.md)).
- b10cks already ships a "webhost package" for the same audience.

## Choice

Each release also publishes a zip with `vendor/` and built assets included, a web installer that writes `.env` and runs migrations, and a documented cron line. Upgrades replace the code and run migrations on the next admin login.

## Rejected alternatives

- Docker only: excludes the shared-host audience in practice.
- Git clone and build: needs a shell and toolchain most shared hosts don't give.

## Consequences

- The release workflow builds and tests the archive on PHP-FPM without Redis.
- The installer is a security surface: it locks itself after the first run.

## Affected contracts

None directly.
