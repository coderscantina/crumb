# crumb development handoff

crumb is an open source, multi-tenant cookie consent platform. This set of docs is what agents build it from: a Laravel control plane on kit, a vanilla TypeScript banner runtime, and a Playwright cookie scanner, for agencies that host on anything from all-inkl to AWS.

## Read in this order

1. [Technical briefing](technical-briefing.md): scope, architecture, compatibility, release requirements.
2. [Consent model](contracts/consent-model.md): categories, services, modes, regions, versioning, the published config and the consent beacon.
3. [Scanner protocol](contracts/scanner-protocol.md): scan jobs, drivers, results and how the app matches them.
4. [Milestone index](milestones/README.md): dependency order, parallel work, briefs.
5. [Development workflow](development-workflow.md): ownership, shared interfaces, completion evidence.
6. [Design](design.md): visual rules for the banner and the admin.
7. [Kit conventions](kit/conventions.md): layers, generators, data paths, migrations and team tenancy in the app.
8. [Decisions](decisions/): the records behind the briefing. Read the ones your milestone links.

[Platform integrations](integrations.md) has the Shopify consent bridge and the notes behind the install guide's platform tabs.

## Requirements that drive the design

| Constraint | Consequence |
| --- | --- |
| Must run on shared PHP hosting (PHP-FPM, MySQL, cron, no Redis or daemons) | Kit gains a shared-host mode ([0002](decisions/0002-kit-clean-copy-with-shared-host-mode.md)); scanning runs outside the host ([0008](decisions/0008-scanner-drivers.md)) |
| The banner runs on every page view of every client site | Static, versioned config files, no PHP in the visitor path ([0004](decisions/0004-static-config-delivery.md)); a 6 KB gzipped loader budget ([0005](decisions/0005-own-vanilla-runtime.md)) |
| EU law: no pre-ticked consent (CJEU Planet49), reject as easy as accept | Opt-in by default, opt-out only per region ([0006](decisions/0006-consent-modes-and-geo.md)); layout guardrails in [design](design.md) |
| Agencies with many clients | Team, client and project tenancy with per-client rights ([0003](decisions/0003-tenancy.md)) |
| Sites that sell programmatic ads | TCF 2.3 in v1, as a lazy module ([0007](decisions/0007-tcf-in-v1.md)) |
| 24 EU languages, legally sound texts | DE and EN reviewed, 22 labelled translations ([0009](decisions/0009-locales-and-review.md)) |
| Open source and a free hosted instance | MIT everywhere, invite-only hosting ([0001](decisions/0001-mit-and-free-hosted.md)) |

## References

Pinned in [sources/manifest.json](../sources/manifest.json):

- kit at `b144d0c` (MIT): the app base, copied without history in milestone 02.
- Open Cookie Database at `7786335` (Apache-2.0): cookie catalogue for scan matching.
- IAB TCF specification at `703fc29`: TCF 2.3 policy and formats, reference only.
- iabtcf-es at `9530951` (Apache-2.0): reference TC string encoder and test vectors.

## Evidence and status

Reports go under `evidence/` as `mNN-<slug>.md`, with screenshots in `evidence/mNN/`. A report states the source revision, command, fixture, machine, versions, result and what was not verified. Real consent records, client site data, secrets and large workloads stay outside Git.
