# 0025: Internal beta

Status: Adopted by Mike on 2026-11-30

## Problem

Milestones 01 to 10 are complete locally, but nothing has run on a real host, CI never ran on most of `main`, and the legal texts are unreviewed. crumb needs real sites before a public release, with a scope small enough that the open legal and TCF work does not block it.

## Constraints

- The DPA still has 19 `[MIKE: ...]` blanks, and there is no tool for closing a team or deleting single records, both promised in it.
- TCF needs a real IAB CMP ID; 4095 is the fixture ID.
- The runtime was only tested in Chromium.

## Choice

- **Audience:** Coder's Cantina's own sites and 3 to 5 friendly clients' sites. No outside agencies. One or two clients' people get logins (client role, approval before publish).
- **Hosting:** hosted crumb on AWS at `consent.coderscantina.com` ([0018](0018-hosted-domain.md)). An agent runs the [apply checklist](../../evidence/m09-hosted-deploy.md#apply-checklist) through barkeep; Mike approves in four batches: certificates and DNS, IAM and CI, the stacks, go-live.
- **DPA:** Mike accepts the draft for Coder's Cantina's own team. The blanks are filled before the first outside agency gets an invite.
- **TCF:** off. `CRUMB_TCF_CMP_ID` stays unset on hosted. Locking the TCF wording, the CMP version warning and `enableAdvertiserConsentMode` wait for TCF.
- **Locales:** all 24 may be published as they are, AI drafts labelled.
- **Browsers:** a manual spot check in Safari (including a real iPhone) and Firefox before the first client site. No WebKit or Firefox runs in CI.
- **Before beta:** the Shopware and React install tabs merged (the Shopify consent bridge is on hold: during a re-ask in an opt-out region it would send preselected categories to Shopify before the visitor answers; it stays parked on `t3/finish-shopify-install-guide`), `main` pushed and CI green; the scanner settles on network idle with 2 s as a floor; approval notifications by mail and inbox both ways (publish waits for the client, the client decided); environments ([0026](0026-environments.md)).
- **Not before beta:** per-service choices (moved forward by Mike on 2026-12-02, [0028](0028-choices-per-service.md)), council round 3, the installer setup code and URL cron trigger (no shared host in beta), tombstones for deleted projects (don't delete beta projects), the team closing and record deletion tools.
- **Adopted as built:** [0019](0019-consent-statistics-rollup.md), [0020](0020-managed-scripts-and-cookie-information.md), the proposed rules in [design](../design.md), the agency wave assumptions and its follow-ups, the new EN and DE texts (`cookieChoices`, `cookieChoicesDescription`, `vendorSearch`, the Google service descriptions), and decline reasons visible in the project history.
- **Rollout:** Coder's Cantina's own sites run for one week. Clients follow one at a time, each with their old CMP kept ready to switch back.
- **Cache:** one shared ElastiCache Valkey 9.1 with cluster mode off, TLS and one user per app limited to its own databases, for crumb (6, 7), roadie (2, 3) and b10cks (0, 1). One `cache.t4g.small`, no replica for now. CloudFormation stack `platform-valkey` owned by barkeep. Order: roadie before its 7 December cutover, then crumb, then b10cks in a quiet hour without a user notice; the old `b10cks` cluster is deleted 7 days after it carries no traffic, with its own yes.
- **Operations:** every push to `main` deploys through `deploy.yml`. No CalVer release, npm package or GHCR image during beta. Alarms go to SNS email, backups are Aurora `nb`'s own, logs are kept 30 days. Bugs go to GitHub issues without anything that identifies a client.
- **End:** Mike's call. No written exit criteria.

## Rejected alternatives

- Friendly outside agencies in beta: needs the DPA finished and the team closing and record deletion tools first.
- Docker on Mike's own server or the shared-host zip: faster, but leaves the hosted instance, the one agencies will use, unproven.
- Council round 3 first: real sites find more than another review round. It runs before the public release.

## Consequences

- Unchecked translations and an untested Safari runtime are the two things a client is most likely to notice. Mike accepted both.
- The beta waits for environments, a milestone-sized change.
