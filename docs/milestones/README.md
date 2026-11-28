# Implementation milestones

Mark a milestone complete only after its acceptance criteria pass and an evidence report is linked here.

## Sequence and gates

| ID | Milestone | Dependencies | Owner | Status |
| --- | --- | --- | --- | --- |
| 01 | [Contracts, fixtures and pinned sources](01-contracts-and-fixtures.md) | None | Compliance | Complete on branch, [evidence](../../evidence/m01-contracts-and-fixtures.md) |
| 02 | [Kit foundation, shared-host mode and team tenancy](02-kit-foundation.md) | 01 | Platform | Not started |
| 03 | [Banner runtime](03-runtime.md) | 01 | Runtime | Not started |
| 04 | [Control plane and publishing](04-control-plane.md) | 02, 03 | Control plane | Not started |
| 05 | [Consent endpoint, records and exports](05-consent-records.md) | 04 | Control plane | Not started |
| 06 | [Cookie scanner with two drivers](06-scanner.md) | 01, 03, 04 | Scanner | Not started |
| 07 | [IAB TCF 2.3 module](07-tcf.md) | 01, 03, 04 | Compliance | Not started |
| 08 | [24 locales and the translation pipeline](08-locales-and-ai.md) | 04 | Compliance | Not started |
| 09 | [Hosted crumb on AWS](09-hosted-deploy.md) | 04, 05, 06 | Platform | Not started |
| 10 | [Integrated release gate](10-release-gate.md) | 02 to 09 | Platform | Not started |

## Waves

Work runs in waves. A wave starts once every milestone of the previous wave is merged into `main`. Each milestone in a wave gets its own thread, worktree and integration branch `mNN-<slug>`.

| Wave | Milestones | Starts when |
| --- | --- | --- |
| 1 | 01 | Now |
| 2 | 02, 03 | 01 is merged |
| 3 | 04 | 02 and 03 are merged |
| 4 | 05, 06, 07, 08 | 04 is merged |
| 5 | 09 | 05 and 06 are merged |
| 6 | 10 | 02 to 09 are merged |

## Open decisions

Waiting for Mike.

- Shared-host distribution: ship a pre-built archive with a web installer. Recommended. [0014](../decisions/0014-shared-host-package.md)
- Performance targets beyond the 6 KB loader. Recommended as listed. [0015](../decisions/0015-performance-targets.md)
- Hosted fair-use limits. Recommended: 25 projects per team, 1 million retained records per team. [0013](../decisions/0013-hosted-signup-and-dpa.md)
- Legal review of the DE and EN texts and the DPA: who reviews and the budget. Recommended: one Austrian or German data protection lawyer for all three, before milestone 08 closes. [0009](../decisions/0009-locales-and-review.md)
- Domain for crumb. `crumb.dev` is parked for sale; `crumbconsent.eu` and `getcrumb.eu` need a proper availability check. Recommended: check and buy a `.eu` before milestone 09. No record.

## Known gaps

- 01: the fixture scan runs in Chromium only, and the Cloudflare driver cannot reach `*.localhost`. Milestone 06 needs a tunnel or a public fixture host for that driver.
- 01: `beacons/tcf-accept.json` carries a TC string with the right shape only. Milestone 07 replaces it with an encoded one.
- 01: the fixture server sends no region signal, so fixture scans exercise opt-in only. Milestone 03 adds the geo path and opt-out tests.
