# 0011: Public monorepo on GitHub with Actions and OIDC deploys

Status: Adopted by Mike on 2026-11-28

## Problem

crumb is open source and has three deliverables: app, runtime, scanner.

## Constraints

- One version across app and runtime.
- The existing TYPO3 and Laravel fleet deploys from GitLab CI.

## Choice

One public monorepo `coderscantina/crumb` on GitHub with the Coder's Cantina community file set. CI and the ECS deploy run in GitHub Actions through an OIDC role in the coderscantina account.

## Rejected alternatives

- Separate runtime repo: cleaner for npm, two repos to keep in sync.
- Deploy from GitLab: a mirror to maintain.
- GitLab first with a GitHub mirror: less visible.

## Consequences

- An OIDC role in coderscantina is needed before milestone 09 (IAM changes need Mike's yes).

## Affected contracts

None directly.
