# Hosted crumb

How the free hosted instance runs at `consent.coderscantina.com` on the coderscantina AWS account ([0010](decisions/0010-hosted-on-aws-ecs.md), [0018](decisions/0018-hosted-domain.md)), how it deploys ([0011](decisions/0011-repo-and-ci.md)), how teams get in ([0013](decisions/0013-hosted-signup-and-dpa.md)) and what to do when an alarm fires. The infrastructure is CloudFormation in `deploy/aws/`; nothing in it is applied until Mike says yes. The apply order is in [evidence/m09-hosted-deploy.md](../evidence/m09-hosted-deploy.md#apply-checklist).

## What runs where

| Piece | Where | Defined in |
| --- | --- | --- |
| One host | CloudFront distribution from `crumb-edge` for `consent.coderscantina.com`: `/crumb/*` from the banner bucket, the rest from the shared load balancer | `deploy/aws/edge.yaml` |
| Admin, API, consent endpoint | ECS service `crumb-web` on `nb-clients01`, Octane on FrankenPHP, behind CloudFront and the cluster's shared load balancer | `deploy/aws/app.yaml` |
| Queue worker and scheduler | ECS service `crumb-worker`, exactly one task with two containers: `horizon` (Horizon on the shared Valkey) and `scheduler` (`schedule:work`) | `deploy/aws/app.yaml` |
| Migrations | ECS task `crumb-setup` (`kit:setup --force`), run by the deploy workflow before the services move | `deploy/aws/app.yaml`, `.github/workflows/deploy.yml` |
| Scanner | ECS task `crumb-scanner` (`packages/scanner --once --public-only`), started by EventBridge Scheduler every 30 minutes | `deploy/aws/app.yaml` |
| Database | Aurora MySQL `nb`, database and user `crumb` | created by hand, see the checklist |
| Cache, sessions, queues | A shared ElastiCache Valkey, not built yet ([Valkey](#valkey)) | `deploy/aws/app.yaml` parameters |
| Banner files | S3 bucket from `crumb-edge`, keys under `crumb/`, private, read by CloudFront through origin access control | `deploy/aws/edge.yaml` |
| Pointer with region | CloudFront Function `pointer-region` and Lambda `PointerFunction` behind a function URL | `deploy/aws/edge.yaml` |
| Avatars, attachments | S3 bucket `FilesBucket`, private | `deploy/aws/app.yaml` |
| Images | ECR `crumb` and `crumb-scanner` | `deploy/aws/ci.yaml` |
| Deploys | GitHub Actions on `main`, OIDC role `crumb-deploy` | `deploy/aws/ci.yaml`, `.github/workflows/deploy.yml` |

Reverb is not run: the admin polls every 30 seconds, as in shared-host mode. Presence is off.

The two services and the one-off tasks run on `nb-clients01`'s EC2 instances like the client sites (`LaunchType: EC2`, `--launch-type EC2`), in bridge mode with a dynamic host port behind the load balancer (Mike, 2026-12-01). On the reserved instances they cost nothing extra and start without a Fargate slot to wait for. Their sizes are reservations, set from the peaks measured over a week in December 2026: web 128 CPU units and 256 MB (1 GB hard limit), Horizon 64 units and 320 MB, the scheduler 64 units and 64 MB, setup 128 units and 256 MB (512 MB hard limit each). A container may use more than its reservation while the instance has room; the hard limit stops it. Horizon and the scheduler share one task so they deploy and get placed together; the worker service stops its old task before starting the new one, so there is never a second scheduler, and Horizon pauses for up to two minutes per deploy while jobs wait in Valkey. The scanner schedule stays on Fargate (`LaunchType: FARGATE`): its browser loads sites a team names, so it keeps its own network and security group away from the instances.

Each long-running container has an ECS health check, and ECS replaces a task whose container stays unhealthy for three checks in a row:

| Container | Check | Fails when |
| --- | --- | --- |
| web `app` | `wget` on `http://127.0.0.1:8000/up` every 30 s | Octane stops answering. `/up` does not ask Aurora or Valkey, so their outage does not restart web; the load balancer checks the same path from outside |
| `horizon` | `php artisan horizon:status` every 30 s | No master supervisor heartbeats in Valkey for 15 s, Horizon is paused, or Valkey cannot be reached |
| `scheduler` | `storage/framework/schedule-heartbeat` younger than 3 minutes, every 30 s | `schedule:work` stops running its events. The heartbeat is the first event of every minute (`routes/console.php`) |

## Network

crumb runs in the account's default VPC. It has public subnets only, no NAT gateway and no VPC endpoints.

- The app's containers use the instances' network and security groups. `int_access` lets the VPC, the load balancer included, reach the instances' dynamic ports, and is already allowed on Aurora and the shared Valkey; the instances' public addresses reach ECR, SSM, CloudWatch Logs, SES and the internet.
- Bridge mode gives a container no metadata isolation: it can read the instance's role through the instance metadata service, as every client site on the cluster can.
- The scanner's task gets a public address (`AssignPublicIp`, default `ENABLED`) in `Subnets`, only the subnets in availability zones the shared load balancer is enabled in: eu-west-1a and eu-west-1c. It accepts nothing.
- The scanner's task sends to public IPv4 on port 443 only, so private addresses, the VPC's included, are closed to it.

## Valkey

Cache, sessions, queues and the reactive registry live on a new ElastiCache Valkey that crumb shares with two other apps. It is not built yet, so no endpoint is named here. The stack needs it first. It is the CloudFormation stack `platform-valkey`, owned by barkeep ([0025](decisions/0025-internal-beta.md)).

- Cluster mode off. Horizon does not run on Redis Cluster, and cluster mode before Valkey 9.0 has database 0 only.
- TLS and crumb's own Valkey user, the template's defaults: `RedisScheme=tls`, `RedisAuth=true` and `RedisUsername=crumb`, with the user's password in SSM as `/crumb/REDIS_PASSWORD`. The user can only reach crumb's two databases. An empty `RedisUsername` sends the password as a plain AUTH token.
- Its endpoint is `RedisHost`. Its security group lets `int_access`, the instances' group, in.
- `RedisDb` and `RedisCacheDb` default to 6 and 7, crumb's numbers on the shared Valkey (b10cks has 0 and 1, roadie 2 and 3). crumb's keys also carry the prefix `crumb-database-`.

## WAF

The distribution reuses the web ACL of the b10cks distributions (`app.b10cks.com`, `api.b10cks.com`), passed as `WebAclArn` to `edge.yaml`: AWS's IP reputation list, the common rule set with its three body rules set to count, and known bad inputs, allowing everything else. One ACL for both apps means a rule change reaches both. Every request to the distribution goes through it, banner files on client sites included, at AWS's price per million requests.

## One host

App and banner files share `consent.coderscantina.com` ([0018](decisions/0018-hosted-domain.md)). One CloudFront distribution answers it with an ACM certificate from us-east-1. Its path rules, first match wins:

1. `crumb/p_*.v*.js`: the versioned project files, from the bucket, cached for a year.
2. `crumb/p_*.js`: the pointer sites embed. A CloudFront Function on viewer request reads `CloudFront-Viewer-Country` (and `CloudFront-Viewer-Country-Region` in the US), drops any `x-crumb-region` the visitor sent, and sets `x-crumb-region` to the ISO country or `US-<state>`. That header is the pointer's cache key, so the pointer is cached once per region. On a miss the Lambda reads `crumb/p_<key>.js` from the bucket and answers it with `self.crumbRegion="<region>";` in front, with the object's own `Cache-Control` (`CRUMB_POINTER_MAX_AGE`, 300 seconds). CloudFront would honour its `stale-while-revalidate` too, so the pointer's cache policy has a `MaxTTL` of 300 seconds: only browsers run an old copy, the edge never serves one. The runtime then knows the region without calling the lookup endpoint.
3. `crumb/l/*`: locale files, from the bucket, with the response headers policy `crumb-edge-locale-cors` (`Access-Control-Allow-Origin: *`). It allows every request header: CloudFront answers a CORS request only when all its headers are allowed, and the managed `SimpleCORS` policy allows none, so Chromium's `priority` header cost every Chromium visitor the texts.
4. `crumb/*`: the rest of the banner files (`crumb-ui.<hash>.js`, `crumb-tcf.<hash>.js`, `crumb-cookies.<hash>.js`, `crumb-button.<hash>.js`), from the bucket with their own `Cache-Control`.
5. Everything else goes to the app on the shared load balancer: the managed `CachingDisabled` policy and `AllViewer` origin request policy, so nothing is cached and every method, header, cookie and query string reaches the app. `Host` stays `consent.coderscantina.com`, which the listener rules match and Laravel builds its URLs from. CloudFront connects to the load balancer over HTTPS with that host as SNI, so the listener needs a certificate for it in eu-west-1.

The app publishes to the bucket under the key prefix `crumb/` (`CRUMB_S3_ROOT`), so a key is the URL path without its leading slash, and `CRUMB_PUBLISH_URL` is `https://consent.coderscantina.com/crumb` (the `PublishUrl` output of `crumb-edge`). The consent endpoint is the default, `APP_URL/api/consent`.

### The visitor's address

Consent records store the visitor's network, and the region lookup answers for the visitor's address ([consent records](consent-records.md#the-beacon-route)). A request reaches the app as visitor, CloudFront edge, load balancer, task. CloudFront appends the visitor's address to `X-Forwarded-For` and the load balancer appends the edge's, so `TRUSTED_PROXIES` holds the VPC CIDR and CloudFront's origin-facing ranges (`CLOUDFRONT_ORIGIN_FACING` in AWS's `ip-ranges.json`, the template parameter `CloudFrontRanges`). Laravel walks the header from the right past trusted hops and takes the first address it does not trust: the visitor. A forged entry the visitor sent sits left of that and is ignored. A request sent to the load balancer directly, past CloudFront, gets the sender's own address, because it is not a CloudFront range. `CloudFront-Viewer-Address` is not used: the shared load balancer is reachable without CloudFront, so the app could not tell whether CloudFront set it.

When AWS changes the origin-facing ranges, an address from a new range is recorded as the edge's network instead of the visitor's until `CloudFrontRanges` is refreshed (runbook).

The DB-IP lookup file is not installed on the tasks: on hosted the pointer always carries the region, and a lookup without the file answers `null`, which the runtime treats as opt-in.

## Configuration

The task environment is in `deploy/aws/app.yaml`, the same for web, Horizon, the scheduler and setup. The hosted switches:

| Variable | Hosted | Is |
| --- | --- | --- |
| `CRUMB_HOSTED` | `true` | Invite and waitlist signup and the DPA step. Off for self-hosters |
| `CRUMB_DPA_VERSION` | `2026-11-draft` | Names `resources/legal/dpa/<version>.md` |
| `CRUMB_SIGNUP_EXPIRY_DAYS` | `14` | How long a signup link works |
| `APP_URL` | `https://consent.coderscantina.com` | The one host ([0018](decisions/0018-hosted-domain.md)) |
| `TRUSTED_PROXIES` | the VPC CIDR and CloudFront's origin-facing ranges | The load balancer and the edges ([the visitor's address](#the-visitors-address)) |
| `CRUMB_PUBLISH_DISK`, `CRUMB_S3_BUCKET`, `CRUMB_S3_ROOT`, `CRUMB_PUBLISH_URL` | `crumb-s3`, from `crumb-edge`, `crumb`, `https://consent.coderscantina.com/crumb` | [Publishing](publishing.md#s3-and-cloudfront-hosted) |

Secrets are SSM SecureString parameters under `/crumb/`, named in the task definitions and read by the execution role: `APP_KEY`, `DB_PASSWORD`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `CRUMB_SCANNER_TOKEN`, `CRUMB_SCANNER_SECRET` and `REDIS_PASSWORD` (the Valkey's AUTH token, left out with `RedisAuth=false`). No value is in the repository or the templates.

## Signup and the DPA

On hosted, open registration is closed for good and every team comes from a signup:

1. A visitor joins the waitlist at `/waitlist` (linked from the sign-in page): email, name, agency, an optional note. The answer is the same whether the address was known, so the form cannot be used to probe addresses.
2. The operator approves: `php artisan hosted:waitlist` lists who waits, `php artisan hosted:invite <email> [--agency=…]` mails a one-time link. It works for addresses not on the waitlist too. Only the token's hash is stored.
3. The link (`/signup/<id>?token=…`) creates the account and a new team named after the agency, with the person as its owner. Someone who already has an account signs in first and gets the new team next to their others.
4. Before the team can do anything, an owner accepts the data processing agreement at `/dpa` (a checkbox and a button). Until then every authenticated API and reactive route answers 403 `DPA_REQUIRED` and the SPA shows the DPA step. `dpa_acceptances` keeps the team, the person, the version and the time; a new `CRUMB_DPA_VERSION` asks every team again and keeps the earlier rows.

People an existing team invites join that team as before; their team's acceptance covers them.

The DPA text is `resources/legal/dpa/2026-11-draft.md`, English followed by German, shown as plain paragraphs (a blank line between them). It is Claude's unreviewed draft of an Art. 28 GDPR agreement and says so in its first paragraph; every `[MIKE: ...]` in it is a fact still to fill in. It is Mike's own text, not lawyer reviewed ([0013](decisions/0013-hosted-signup-and-dpa.md#amendment-2026-11-28)).

**No agency is invited until Mike has approved the DPA and bumped the version.** To release it: edit the text, drop the draft notice, save it as a new file such as `resources/legal/dpa/2026-12.md`, set `CRUMB_DPA_VERSION` to its name, and deploy. Only then run `hosted:invite`. A later change ships the same way, and every team accepts the new version on its next visit.


There are no fair-use limits on projects or records: the invite-only gate is the control ([0013](decisions/0013-hosted-signup-and-dpa.md) amendment). The consent endpoint's rate limits per network and per project apply as on any install ([consent records](consent-records.md#the-beacon-route)).

## Deploys

A push to `main` runs the tests, then `.github/workflows/deploy.yml`:

1. Assumes `crumb-deploy` through GitHub's OIDC provider. The role trusts `repo:coderscantina@58169749/crumb@1475853591:ref:refs/heads/main` (GitHub's immutable subject for `coderscantina/crumb`) only, so pull requests, other branches, tags and forks cannot assume it. No access keys exist.
2. Builds and pushes `crumb:sha-<commit>` and `crumb-scanner:sha-<commit>` to ECR (tags are immutable).
3. Registers a `crumb-setup` revision with the new image, runs it once (`kit:setup --force`: migrations and roles) and stops the deploy if it fails. The old version keeps serving.
4. Updates the `crumb-app` stack with its previous template and only `ImageTag` changed. CloudFormation moves web, Horizon, the scheduler and the scanner schedule to the new image, waits until the services are stable and rolls back if they are not. Template changes are never applied by CI; they stay a manual apply.

Until the repository variable `AWS_DEPLOY_ROLE_ARN` is set, both jobs are skipped and the run is green; `tests.yml` still tests the push.

## Runbook

Commands on hosted run as a one-off task of `crumb-setup` with a command override:

```sh
aws ecs run-task --cluster nb-clients01 --task-definition crumb-setup \
  --launch-type EC2 \
  --overrides '{"containerOverrides":[{"name":"app","command":["php","/app/artisan","hosted:invite","someone@agency.example"]}]}'
```

The task runs on one of the cluster's instances like the services. The output is in the log group `/ecs/crumb`, stream prefix `setup`.

| Task | Command |
| --- | --- |
| Who waits | `hosted:waitlist` (`--all` with invited and completed) |
| Approve or invite | `hosted:invite <email> [--agency=<name>]` |
| Consent records of a deleted team | `consent:export` lists them; `consent:export <team-id>` writes the CSV to the task's output, which lands in the log group; delete that log stream once the CSV is handed over ([consent records](consent-records.md#retention-and-purge)) |
| Queue backlog and health | `kit:doctor` |
| New scanner credentials | `scanner:install ecs --json`, then put the token and secret into `/crumb/CRUMB_SCANNER_TOKEN` and `/crumb/CRUMB_SCANNER_SECRET`, delete the task's log stream (it holds both), and revoke the old installation with `scanner:revoke` |
| Refresh CloudFront's ranges | `curl -s https://ip-ranges.amazonaws.com/ip-ranges.json \| jq -r '[.prefixes[] \| select(.service == "CLOUDFRONT_ORIGIN_FACING") \| .ip_prefix] \| join(",")'`, then update `crumb-app` with that as `CloudFrontRanges` and every other parameter kept. Not an artisan command; it needs Mike's yes like any stack update. AWS announces changes on the SNS topic `AmazonIpSpaceChanged` |
| Roll back a deploy | Re-run the deploy workflow of the last good commit (Actions, "Re-run all jobs"), or update `crumb-app` with that commit's `ImageTag`. Migrations are not rolled back and only add ([conventions](kit/conventions.md#migrations)), so the earlier release runs on the newer schema |

## Alarms

All alarms and the scanner failure events go to the SNS topic `crumb-alerts`, which mails `AlarmEmail`.

| Alarm | Fires when | First look |
| --- | --- | --- |
| `crumb-5xx-rate` | More than 5 % of requests to crumb (both target groups, target and load balancer 5xx) answer 5xx for 10 minutes, with at least 20 requests | `/ecs/crumb` stream `web`; the `crumb-web` service events (a failed deploy, tasks failing health checks); Aurora and Valkey reachability |
| `crumb-consent-latency` | p95 of the consent endpoint's target group above 100 ms for 15 minutes (the target in [0015](decisions/0015-performance-targets.md)) | Aurora load and the `consent_records` table size; the web tasks' CPU; whether a team floods the endpoint (each project is held to 1,200 beacons a minute, each visitor network to 60 per project) |
| `crumb-queue-depth` | More than 500 jobs wait on the `default` or `reactive` queue for 15 minutes, or no measurement arrives (the scheduler writes `Crumb/QueueDepth` every minute) | `crumb-worker` running, the `horizon` and `scheduler` logs and health; Valkey reachability; `kit:doctor` |
| `crumb-scanner-not-started` | EventBridge Scheduler could not start the scanner task | Scheduler target errors: capacity, a missing image, the scheduler role |
| Scanner task failed (event) | A scanner task stopped with a non-zero exit or failed to start | `/ecs/crumb` stream `scanner`: an app that cannot be reached, a refused result (token or secret rotated), Chromium crashing on memory |

A page a team's domain points into the VPC shows up as a scan error ("… is not a public address"), not as an alarm: the scanner refuses it on purpose ([scanning](scanning.md)).

## Barkeep inventory entry (proposed)

For Mike to add to the barkeep inventory once the stacks are applied. Account facts are from [0010](decisions/0010-hosted-on-aws-ecs.md), the domain from [0018](decisions/0018-hosted-domain.md).

```yaml
crumb:
  description: Hosted crumb, the free invite-only cookie consent instance (github.com/coderscantina/crumb)
  url: https://consent.coderscantina.com
  account: coderscantina
  region: eu-west-1
  deploy: GitHub Actions on main (.github/workflows/deploy.yml), OIDC role crumb-deploy, no static keys
  stacks:
    crumb-ci: ECR crumb and crumb-scanner, IAM role crumb-deploy (and the GitHub OIDC provider if it was created there)
    crumb-edge: CloudFront distribution for consent.coderscantina.com (app and /crumb/*), S3 banner bucket, CloudFront Function pointer-region, Lambda pointer origin
    crumb-app: ECS services crumb-web, crumb-worker (horizon and scheduler containers); task crumb-setup; scheduled task crumb-scanner; S3 files bucket; alarms; SNS crumb-alerts
  ecs:
    cluster: nb-clients01
    services: [crumb-web, crumb-worker]
    scheduled: crumb-scanner (EventBridge Scheduler group crumb, every 30 minutes)
    one-off: crumb-setup (migrations, artisan commands)
  database: Aurora MySQL nb, database crumb, user crumb
  cache: shared ElastiCache Valkey (cluster mode off, TLS, AUTH; shared with two other apps), databases 6 and 7, prefix crumb-database-
  load-balancer: shared nb-clients01 listener, host consent.coderscantina.com (reached through CloudFront), rules for /api/consent* and the rest
  cdn: CloudFront distribution from crumb-edge, alias consent.coderscantina.com, ACM certificate in us-east-1
  dns: consent.coderscantina.com CNAME to the distribution, at Namecheap
  secrets: SSM /crumb/* (APP_KEY, DB_PASSWORD, MAIL_USERNAME, MAIL_PASSWORD, CRUMB_SCANNER_TOKEN, CRUMB_SCANNER_SECRET, REDIS_PASSWORD)
  logs: CloudWatch /ecs/crumb (web, horizon, scheduler, setup, scanner), /aws/lambda/<pointer function>
  alarms: crumb-5xx-rate, crumb-consent-latency, crumb-queue-depth, crumb-scanner-not-started, scanner task failure rule
  runbook: docs/hosted.md in the crumb repository
```
