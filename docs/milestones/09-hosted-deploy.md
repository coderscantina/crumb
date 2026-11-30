# Milestone 09: Hosted crumb on AWS

## Outcome

crumb runs on the coderscantina AWS account, invite-only, with banners on CloudFront and the scanner as an ECS scheduled task.

## Dependencies and ownership

Requires 04, 05 and 06. Platform owns `docker/`, deploy workflows and the barkeep changes.

## Work

1. ECS service on `nb-clients01`, database on Aurora `nb`, the shared ElastiCache Valkey ([0010](../decisions/0010-hosted-on-aws-ecs.md) and its amendment).
2. S3 bucket and CloudFront distribution for banner files, with `CloudFront-Viewer-Country` forwarded.
3. Scanner worker as an ECS scheduled task.
4. GitHub Actions deploy through an OIDC role (IAM change needs Mike's yes).
5. Invite and waitlist flow, clickwrap DPA, fair-use limits ([0013](../decisions/0013-hosted-signup-and-dpa.md)).
6. Alarms and the barkeep inventory entry.

## Acceptance criteria

- A fresh invite leads to a published banner on a test site served from CloudFront.
- A scheduled scan runs on ECS and its results appear in the app.
- A deploy from `main` goes through GitHub Actions without static keys.

## Evidence and handoff

Report in `evidence/m09-hosted-deploy.md`. Consumed by 10.
