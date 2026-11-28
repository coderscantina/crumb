# Hosted crumb

How the free hosted instance runs on the coderscantina AWS account ([0010](decisions/0010-hosted-on-aws-ecs.md)), how it deploys ([0011](decisions/0011-repo-and-ci.md)), how teams get in ([0013](decisions/0013-hosted-signup-and-dpa.md)) and what to do when an alarm fires. The infrastructure is CloudFormation in `deploy/aws/`; nothing in it is applied until Mike says yes. The apply order is in [evidence/m09-hosted-deploy.md](../evidence/m09-hosted-deploy.md#apply-checklist).

## What runs where

| Piece | Where | Defined in |
| --- | --- | --- |
| Admin, API, consent endpoint | ECS service `crumb-web` on `nb-clients01`, Octane on FrankenPHP, behind the cluster's shared load balancer | `deploy/aws/app.yaml` |
| Queue worker | ECS service `crumb-horizon`, Horizon on Valkey `b10cks` | `deploy/aws/app.yaml` |
| Scheduler | ECS service `crumb-scheduler`, `schedule:work`, exactly one task | `deploy/aws/app.yaml` |
| Migrations | ECS task `crumb-setup` (`kit:setup --force`), run by the deploy workflow before the services move | `deploy/aws/app.yaml`, `.github/workflows/deploy.yml` |
| Scanner | ECS task `crumb-scanner` (`packages/scanner --once --public-only`), started by EventBridge Scheduler every 30 minutes | `deploy/aws/app.yaml` |
| Database | Aurora MySQL `nb`, database and user `crumb` | created by hand, see the checklist |
| Cache, sessions, queues | Valkey `b10cks`, databases 6 and 7 (b10cks is shared) | `deploy/aws/app.yaml` parameters |
| Banner files | S3 bucket from `crumb-edge`, private, read by CloudFront through origin access control | `deploy/aws/edge.yaml` |
| Pointer with region | CloudFront Function `pointer-region` and Lambda `PointerFunction` behind a function URL | `deploy/aws/edge.yaml` |
| Avatars, attachments | S3 bucket `FilesBucket`, private | `deploy/aws/app.yaml` |
| Images | ECR `crumb` and `crumb-scanner` | `deploy/aws/ci.yaml` |
| Deploys | GitHub Actions on `main`, OIDC role `crumb-deploy` | `deploy/aws/ci.yaml`, `.github/workflows/deploy.yml` |

Reverb is not run: the admin polls every 30 seconds, as in shared-host mode. Presence is off.

## Banner delivery and regions

Published files go to the bucket through the `crumb-s3` disk ([publishing](publishing.md#s3-and-cloudfront-hosted)). CloudFront serves them with three path rules, first match wins:

1. `p_*.v*.js`: the versioned project files, from the bucket, cached for a year.
2. `p_*.js`: the pointer sites embed. A CloudFront Function on viewer request reads `CloudFront-Viewer-Country` (and `CloudFront-Viewer-Country-Region` in the US), drops any `x-crumb-region` the visitor sent, and sets `x-crumb-region` to the ISO country or `US-<state>`. That header is the pointer's cache key, so the pointer is cached once per region. On a miss the Lambda reads `p_<key>.js` from the bucket and answers it with `self.crumbRegion="<region>";` in front, with the object's own `Cache-Control` (`CRUMB_POINTER_MAX_AGE`, 300 seconds). The runtime then knows the region without calling the lookup endpoint.
3. `l/*`: locale files, from the bucket, with the managed `SimpleCORS` response headers policy (`Access-Control-Allow-Origin: *`).

Everything else (`crumb-ui.<hash>.js`, `crumb-tcf.<hash>.js`) comes from the bucket with its own `Cache-Control`. Without a custom domain the files are on the distribution's `cloudfront.net` domain; `CRUMB_PUBLISH_URL` is that URL either way (the `PublishUrl` output of `crumb-edge`).

The DB-IP lookup file is not installed on the tasks: on hosted the pointer always carries the region, and a lookup without the file answers `null`, which the runtime treats as opt-in.

## Configuration

The task environment is in `deploy/aws/app.yaml`, the same for web, Horizon, scheduler and setup. The hosted switches:

| Variable | Hosted | Is |
| --- | --- | --- |
| `CRUMB_HOSTED` | `true` | Invite and waitlist signup, the DPA step, the fair-use limits. Off for self-hosters |
| `CRUMB_DPA_VERSION` | `2026-11-draft` | Names `resources/legal/dpa/<version>.md` |
| `CRUMB_LIMIT_PROJECTS` | `25` | Projects per team |
| `CRUMB_LIMIT_RECORDS` | `1000000` | Retained consent records per team |
| `CRUMB_SIGNUP_EXPIRY_DAYS` | `14` | How long a signup link works |
| `TRUSTED_PROXIES` | the VPC CIDR | The load balancer's network ([consent records](consent-records.md#the-beacon-route)) |
| `CRUMB_PUBLISH_DISK`, `CRUMB_S3_BUCKET`, `CRUMB_PUBLISH_URL` | `crumb-s3`, from `crumb-edge` | [Publishing](publishing.md#s3-and-cloudfront-hosted) |

Secrets are SSM SecureString parameters under `/crumb/`, named in the task definitions and read by the execution role: `APP_KEY`, `DB_PASSWORD`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `CRUMB_SCANNER_TOKEN`, `CRUMB_SCANNER_SECRET`, and `REDIS_PASSWORD` when b10cks wants an AUTH token. No value is in the repository or the templates.

## Signup, the DPA and fair use

On hosted, open registration is closed for good and every team comes from a signup:

1. A visitor joins the waitlist at `/waitlist` (linked from the sign-in page): email, name, agency, an optional note. The answer is the same whether the address was known, so the form cannot be used to probe addresses.
2. The operator approves: `php artisan hosted:waitlist` lists who waits, `php artisan hosted:invite <email> [--agency=…]` mails a one-time link. It works for addresses not on the waitlist too. Only the token's hash is stored.
3. The link (`/signup/<id>?token=…`) creates the account and a new team named after the agency, with the person as its owner. Someone who already has an account signs in first and gets the new team next to their others.
4. Before the team can do anything, an owner accepts the data processing agreement at `/dpa` (a checkbox and a button). Until then every authenticated API and reactive route answers 403 `DPA_REQUIRED` and the SPA shows the DPA step. `dpa_acceptances` keeps the team, the person, the version and the time; a new `CRUMB_DPA_VERSION` asks every team again and keeps the earlier rows.

People an existing team invites join that team as before; their team's acceptance covers them.

The DPA text is `resources/legal/dpa/2026-11-draft.md`, English followed by German, shown as plain paragraphs (a blank line between them). It is Claude's unreviewed draft of an Art. 28 GDPR agreement and says so in its first paragraph; every `[MIKE: ...]` in it is a fact still to fill in. It is Mike's own text, not lawyer reviewed ([0013](decisions/0013-hosted-signup-and-dpa.md#amendment-2026-11-28)).

**No agency is invited until Mike has approved the DPA and bumped the version.** To release it: edit the text, drop the draft notice, save it as a new file such as `resources/legal/dpa/2026-12.md`, set `CRUMB_DPA_VERSION` to its name, and deploy. Only then run `hosted:invite`. A later change ships the same way, and every team accepts the new version on its next visit.

Fair use: a team with 25 projects cannot add another (the create dialog says why). A team holding 1 million consent records records no more beacons (they answer 429, as over the rate limit) until the daily purge removes records past retention; the count is cached for ten minutes. Both numbers are config, and both are open in [0013](decisions/0013-hosted-signup-and-dpa.md).

## Deploys

A push to `main` runs the tests, then `.github/workflows/deploy.yml`:

1. Assumes `crumb-deploy` through GitHub's OIDC provider. The role trusts `repo:coderscantina/crumb:ref:refs/heads/main` only, so pull requests, other branches, tags and forks cannot assume it. No access keys exist.
2. Builds and pushes `crumb:sha-<commit>` and `crumb-scanner:sha-<commit>` to ECR (tags are immutable).
3. Registers a `crumb-setup` revision with the new image, runs it once (`kit:setup --force`: migrations and roles) and stops the deploy if it fails. The old version keeps serving.
4. Updates the `crumb-app` stack with its previous template and only `ImageTag` changed. CloudFormation moves web, Horizon, the scheduler and the scanner schedule to the new image, waits until the services are stable and rolls back if they are not. Template changes are never applied by CI; they stay a manual apply.

Until the repository variable `AWS_DEPLOY_ROLE_ARN` is set, the deploy job is skipped.

## Runbook

Commands on hosted run as a one-off task of `crumb-setup` with a command override:

```sh
aws ecs run-task --cluster nb-clients01 --task-definition crumb-setup \
  --capacity-provider-strategy capacityProvider=FARGATE,weight=1 \
  --network-configuration "$(aws ecs describe-services --cluster nb-clients01 --services crumb-scheduler --query 'services[0].networkConfiguration')" \
  --overrides '{"containerOverrides":[{"name":"app","command":["php","/app/artisan","hosted:invite","someone@agency.example"]}]}'
```

The output is in the log group `/ecs/crumb`, stream prefix `setup`.

| Task | Command |
| --- | --- |
| Who waits | `hosted:waitlist` (`--all` with invited and completed) |
| Approve or invite | `hosted:invite <email> [--agency=<name>]` |
| Queue backlog and health | `kit:doctor` |
| New scanner credentials | `scanner:install ecs --json`, then put the token and secret into `/crumb/CRUMB_SCANNER_TOKEN` and `/crumb/CRUMB_SCANNER_SECRET`, delete the task's log stream (it holds both), and revoke the old installation with `scanner:revoke` |
| Roll back a deploy | Re-run the deploy workflow of the last good commit (Actions, "Re-run all jobs"), or update `crumb-app` with that commit's `ImageTag`. Migrations are not rolled back; while crumb keeps one migration file, a schema change needs a forward fix |

## Alarms

All alarms and the scanner failure events go to the SNS topic `crumb-alerts`, which mails `AlarmEmail`.

| Alarm | Fires when | First look |
| --- | --- | --- |
| `crumb-5xx-rate` | More than 5 % of requests to crumb (both target groups, target and load balancer 5xx) answer 5xx for 10 minutes, with at least 20 requests | `/ecs/crumb` stream `web`; the `crumb-web` service events (a failed deploy, tasks failing health checks); Aurora and Valkey reachability |
| `crumb-consent-latency` | p95 of the consent endpoint's target group above 100 ms for 15 minutes (the target in [0015](decisions/0015-performance-targets.md)) | Aurora load and the `consent_records` table size; the web tasks' CPU; whether a team floods the endpoint (each project is held to 1,200 beacons a minute) |
| `crumb-queue-depth` | More than 500 jobs wait on the `default` or `reactive` queue for 15 minutes, or no measurement arrives (the scheduler writes `Crumb/QueueDepth` every minute) | `crumb-horizon` running and its log; `crumb-scheduler` running; Valkey reachability; `kit:doctor` |
| `crumb-scanner-not-started` | EventBridge Scheduler could not start the scanner task | Scheduler target errors: capacity, a missing image, the scheduler role |
| Scanner task failed (event) | A scanner task stopped with a non-zero exit or failed to start | `/ecs/crumb` stream `scanner`: an app that cannot be reached, a refused result (token or secret rotated), Chromium crashing on memory |

A page a team's domain points into the VPC shows up as a scan error ("… is not a public address"), not as an alarm: the scanner refuses it on purpose ([scanning](scanning.md)).

## Barkeep inventory entry (proposed)

For Mike to add to the barkeep inventory once the stacks are applied. Account facts are from [0010](decisions/0010-hosted-on-aws-ecs.md); the domain is still open.

```yaml
crumb:
  description: Hosted crumb, the free invite-only cookie consent instance (github.com/coderscantina/crumb)
  account: coderscantina
  region: eu-west-1
  deploy: GitHub Actions on main (.github/workflows/deploy.yml), OIDC role crumb-deploy, no static keys
  stacks:
    crumb-ci: ECR crumb and crumb-scanner, IAM role crumb-deploy (and the GitHub OIDC provider if it was created there)
    crumb-edge: S3 banner bucket, CloudFront distribution, CloudFront Function pointer-region, Lambda pointer origin
    crumb-app: ECS services crumb-web, crumb-horizon, crumb-scheduler; task crumb-setup; scheduled task crumb-scanner; S3 files bucket; alarms; SNS crumb-alerts
  ecs:
    cluster: nb-clients01
    services: [crumb-web, crumb-horizon, crumb-scheduler]
    scheduled: crumb-scanner (EventBridge Scheduler group crumb, every 30 minutes)
    one-off: crumb-setup (migrations, artisan commands)
  database: Aurora MySQL nb, database crumb, user crumb
  cache: Valkey b10cks, databases 6 and 7, prefix crumb-database-
  load-balancer: shared nb-clients01 listener, host <AppDomain>, rules for /api/consent* and the rest
  cdn: CloudFront distribution from crumb-edge, <CdnDomain or cloudfront.net domain>
  secrets: SSM /crumb/* (APP_KEY, DB_PASSWORD, MAIL_USERNAME, MAIL_PASSWORD, CRUMB_SCANNER_TOKEN, CRUMB_SCANNER_SECRET, REDIS_PASSWORD if AUTH)
  logs: CloudWatch /ecs/crumb (web, horizon, scheduler, setup, scanner), /aws/lambda/<pointer function>
  alarms: crumb-5xx-rate, crumb-consent-latency, crumb-queue-depth, crumb-scanner-not-started, scanner task failure rule
  runbook: docs/hosted.md in the crumb repository
```
