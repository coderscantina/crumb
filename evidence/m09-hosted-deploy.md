# Milestone 09: hosted crumb on AWS, repo side only, not deployed

**Nothing in this report ran on AWS or GitHub.** No AWS CLI or SDK call was made, no stack was applied, no image was built or pushed, no workflow ran. Everything below was written and checked on a laptop. The acceptance criteria of [milestone 09](../docs/milestones/09-hosted-deploy.md) (a fresh invite to a banner on CloudFront, a scheduled scan on ECS, a deploy from `main` without static keys) can only pass after Mike's yes and the [apply checklist](#apply-checklist).

- Branch `m09-local`, from `integration` at `c9f14d9`. The head is in the completion report.
- Machine: Apple M1 Pro, macOS 27.2.1. PHP 8.5.13, Bun 1.4.5, Playwright 1.65.1 (Chromium headless shell), cfn-lint 1.58.0 (bundled with the SAM CLI 1.174.1), actionlint 1.7.12 with shellcheck 0.11.0. Docker was not running and was not used.
- Runbook and architecture: [docs/hosted.md](../docs/hosted.md).
- Updated on branch `rw-hosted-edge` for [0018](../docs/decisions/0018-hosted-domain.md) (one host, `consent.coderscantina.com`, one distribution in front of app and banner files) and the [0013](../docs/decisions/0013-hosted-signup-and-dpa.md) amendment (no fair-use limits; another task removes their code). The tables below describe the code as it is after that update.
- Updated 2026-11-30 after a read-only inventory of the target account (describe, list and get calls and public DNS lookups, nothing changed): Fargate by launch type, public subnets with public task addresses, a new shared Valkey with TLS and AUTH, and the [apply checklist](#apply-checklist) with the account's facts.

## What exists

| Work item | What | Files |
| --- | --- | --- |
| Known gap from 05 | `TRUSTED_PROXIES` read through `config/trustedproxy.php`, which Laravel's TrustProxies middleware reads, so it survives `config:cache` | `config/trustedproxy.php`, `bootstrap/app.php` |
| 2. S3 publishing | `league/flysystem-aws-s3-v3` and the `crumb-s3` disk: private canned ACL, SDK default credentials (the task role), `Content-Type` and `Cache-Control` per object as before | `config/filesystems.php`, `composer.json` |
| 2. CloudFront | One distribution for `consent.coderscantina.com`: the app's load balancer as the default origin (uncached, all headers, cookies and query strings), and under `/crumb/` a private bucket with origin access control, a CloudFront Function for the region, a Lambda pointer origin behind a function URL with origin access control, pointer cache and geo origin request policies, a CORS response headers policy on `crumb/l/*` that allows every request header (managed SimpleCORS until 2026-12-01, which failed in Chromium). The app writes the bucket under `crumb/` (`CRUMB_S3_ROOT`) and trusts CloudFront's origin-facing ranges | `deploy/aws/edge.yaml`, `deploy/aws/app.yaml`, `config/filesystems.php` |
| 1, 3. ECS | Task definitions `crumb-web` (Octane), `crumb-horizon`, `crumb-scheduler`, `crumb-setup`, `crumb-scanner`; services on `nb-clients01` with the Fargate launch type; listener rules on the shared load balancer (one for the consent endpoint, so it has its own metrics); EventBridge Scheduler for the scanner every 30 minutes; secrets as SSM references; a files bucket for avatars and attachments | `deploy/aws/app.yaml`, `docker/entrypoint.sh` |
| 3. Scanner network | Security group: TCP 443 to public IPv4 only (51 CIDRs, 0.0.0.0/0 without RFC 1918, 100.64/10, link-local, loopback, 0/8, multicast and reserved), no IPv6, no task role. In the worker: `--public-only` sends Chromium through a forward proxy that resolves every host, refuses non-public addresses and connects to the address it checked | `deploy/aws/app.yaml`, `packages/scanner/src/guard.ts`, `cli.ts`, `worker.ts` |
| 4. Deploys | `deploy.yml`: tests, OIDC role through `aws-actions/configure-aws-credentials` with `role-to-assume`, both images to ECR, migrations as a one-off task, then a stack update that changes `ImageTag` only. `ci.yaml`: ECR repositories, the optional OIDC provider and the role, trusted for `repo:coderscantina@58169749/crumb@1475853591:ref:refs/heads/main` (GitHub's immutable subject for `coderscantina/crumb`) only. Kit's `staging.yml` (GHCR on every push to `main`) is removed | `.github/workflows/deploy.yml`, `deploy/aws/ci.yaml` |
| 5. Signup | `CRUMB_HOSTED`: waitlist page, `hosted:invite` and `hosted:waitlist`, signup link that creates a team with its owner, open registration closed. Clickwrap DPA step stored per team with version, person and time; the placeholder text says in its first line that it is not the DPA | `app/Actions/Hosted`, `app/Http/Controllers/Hosted`, `app/Support/Hosted.php`, `app/Models/Signup.php`, `app/Models/DpaAcceptance.php`, `resources/js/pages/hosted`, `resources/legal/dpa/placeholder.md`, `create_app_tables` (`signups`, `dpa_acceptances`) |
| 6. Alarms | 5xx rate, consent endpoint p95, queue depth (the scheduler writes `Crumb/QueueDepth` in CloudWatch's embedded metric format to stdout, no AWS call from the app), scanner not started, scanner task failed (EventBridge rule), all to SNS `crumb-alerts`. Runbook and the proposed barkeep entry in docs/hosted.md | `deploy/aws/app.yaml`, `app/Actions/Hosted/ReportQueueDepth.php`, `docs/hosted.md` |

### Why CloudFormation

CloudFormation over Terraform, because:

- There is no state to host. Terraform needs a state bucket and lock table before the first apply, which is one more thing to create and protect on the account. CloudFormation keeps the state itself.
- A change set shows Mike exactly what an apply changes before it does, and a failed update rolls back by itself. That fits "infra changes need Mike's yes".
- The deploy workflow can move the services to a new image through the stack itself (`--use-previous-template`, only `ImageTag` changes), so the template stays the single description of the task definitions and a later manual apply does not roll the image back.
- Only cfn-lint was available on this machine; Terraform was not installed, so `terraform validate` could not have run.

The cost: the CloudFront Function and the pointer Lambda live inline in `edge.yaml` (CloudFormation cannot read a local file for them). The tests read the code from the template, so there is still one copy.

### Decisions inside the brief

- **The pointer's region needs compute that reads the body.** A CloudFront Function cannot fetch the project file, and Lambda@Edge cannot read an origin's response body. So a CloudFront Function normalises the geo headers into one cache-key header, and a plain Lambda in eu-west-1 (function URL behind origin access control) builds the pointer on a cache miss: about once per region, edge and 5 minutes. Lambda@Edge would have meant a us-east-1 deployment for no gain.
- **Region shapes** are limited to what the consent beacon accepts (`AA` or `US-AA`), so a pointer can never hand the runtime a region whose beacon the endpoint then refuses.
- **The scanner reaches port 443 only.** Port 80 as well would need 102 security group rules, above the default quota of 60. HTTPS pages block mixed content anyway, so the effect is that an `http://`-only start URL cannot be scanned on hosted. Adding port 80 means raising the "rules per security group" quota.
- **`--public-only` is off by default** in the worker, so a self-hoster's LAN staging scans keep working; hosted sets it in the task definition.
- **No Reverb** on hosted: one more service and websocket routing on the shared load balancer. The admin polls every 30 seconds.
- **DPA acceptance is an owner's ability** (`dpa.accept`, owners only). Admins and members see who has to accept.
- **The visitor's address comes from `X-Forwarded-For` with CloudFront's origin-facing ranges trusted**, not from `CloudFront-Viewer-Address`. The shared load balancer is reachable without CloudFront, so a header only CloudFront should set could be forged there; with the ranges trusted, a request past CloudFront records its sender's own address. Checked with Laravel's real TrustProxies middleware: `REMOTE_ADDR` in the VPC, `X-Forwarded-For: 198.51.100.23, 203.0.113.9, 130.176.10.4` (forged, visitor, edge) and `TRUSTED_PROXIES=10.0.0.0/16,130.176.0.0/18` give `203.0.113.9` and `https://consent.coderscantina.com`; no app code changed for it, so the existing `TrustedProxiesTest` covers the mechanism.
- **Banner keys live under `crumb/` in the bucket** (`CRUMB_S3_ROOT`), so CloudFront passes `/crumb/*` paths through unchanged, with no function rewriting URLs.

## How each piece was checked

| Check | Result |
| --- | --- |
| `tests/Feature/Consent/TrustedProxiesTest.php`: `config:cache` in a subprocess with `TRUSTED_PROXIES` set, then a second process without the variable runs the real TrustProxies middleware on the cached config | Passes; fails against the old `bootstrap/app.php` (it then answers the proxy's 10.0.3.7) |
| `tests/Feature/Publishing/S3PublishTest.php`: a real publish through the real S3 driver and AWS SDK, with the hosted key prefix `crumb/`. **The S3 stand-in is in-process**: the SDK's HTTP handler is a small fake bucket in the test (PUT, HEAD, GET, list), not Docker, MinIO or Laravel's fake disk. It checks every PUT's path, `Content-Type`, `Cache-Control` and `x-amz-acl: private`, and that a republish skips the UI chunk and moves the pointer | Passes |
| `bun test deploy/aws` (14 tests): the CloudFront Function and the Lambda source taken from `edge.yaml` and run in Bun (countries, `US-<state>`, a visitor's own header dropped, malformed and injected values, the function's output as the Lambda's input, 404s, other S3 errors surfacing), the distribution's path order (banner files under `crumb/`, the rest to the app uncached), the scanner's 51 egress rules against the internal ranges, no task role on the scanner, the Fargate launch type and public task addresses, one environment for the four app tasks, secrets as SSM references, the OIDC trust condition | 14 pass |
| cfn-lint 1.58.0 on `edge.yaml`, `app.yaml`, `ci.yaml`, run with empty AWS config and credentials files | Clean |
| actionlint 1.7.12 (with shellcheck) on `deploy.yml` and the remaining workflows | Clean |
| `deploy/aws/check` runs the three above | Green |
| `packages/scanner/test/guard.test.ts` (5 tests): the address rules (IPv4, IPv6, mapped, NAT64, metadata), real Chromium behind the guard refusing `127.0.0.1` and `shop.localhost` over http and https, a name that resolves to a private or metadata address refused for CONNECT and plain http (the rebinding case), allowed traffic flowing through both paths, a job page on a private address failing with the reason | 5 pass; `bun run check` in packages/scanner green |
| `tests/Feature/Hosted/`: waitlist without enumeration, invite command and mail, signup creating a team with its owner, one-time and expiring links, existing accounts signing in first, registration closed on hosted and the routes gone off hosted, the DPA gate on REST and reactive routes, owner-only acceptance of the shown version only, a new version asking again, one team's acceptance not opening another (cross-team), the queue depth lines | Passed on `m09-local`; the limit tests leave with the limit code |
| `bun tests/e2e/hosted.ts --screenshots`: the app in shared mode on SQLite with `CRUMB_HOSTED=true` and no team; in Chromium a visitor finds the waitlist from sign-in and joins; `hosted:invite` mails the link (log mailer); the link creates the team; the app sends the owner to the DPA step and back there from `/projects`; accepting needs the checkbox; after it the projects page opens | All 10 checks pass |
| Screenshots of the waitlist, signup and DPA pages at 360 and 1280 px in light and dark, looked at | [evidence/m09/](m09/) |

The full run of the repository's checks is in the completion report, with each result.

## Not verified

- Nothing on AWS: no stack was created, so neither the templates' runtime behaviour (IAM evaluation, CloudFront reaching the shared load balancer with `consent.coderscantina.com` as Host and SNI, the ALB appending the edge's address to `X-Forwarded-For`, the scheduler starting the task from a revisioned ARN, CloudFront computing the cache key after the viewer function, origin access control signing for the function URL, the Lambda needing both `lambda:InvokeFunctionUrl` and `lambda:InvokeFunction` for CloudFront) nor the costs were seen. cfn-lint checks shapes and references, not permissions.
- The CloudFront Function ran in Bun, not in CloudFront's `cloudfront-js-2.0` runtime. It uses only ES5 syntax and `delete`, which that runtime supports.
- The inventory of 2026-11-30 answered what the templates had assumed about the cluster, network, load balancer, certificates, DNS and mail; the [apply checklist](#apply-checklist) has the answers. No connection to Aurora or Valkey was opened. The shared Valkey is not built, so crumb has not run against it with TLS and AUTH, and its endpoint, security group and free database numbers are not known. IAM and load balancer quota headroom were not checked.
- No Docker image was built: neither the app image (the entrypoint changed: given a command it runs that instead of supervisord) nor the scanner's.
- The deploy workflow never ran, and the OIDC role was never assumed.
- Mail on hosted (the templates assume SES SMTP with credentials in SSM).
- The DPA text is a placeholder; the real one is legal copy.

## Apply checklist

In the order Mike would run it. **Needs yes** marks every step that changes the account or GitHub. **Shared** marks a step that touches something other apps use: Aurora `nb`, the shared Valkey, the shared load balancer, DNS for `coderscantina.com`. **IAM** marks a step that creates or changes IAM. Commands assume `AWS_PROFILE=coderscantina` and `AWS_REGION=eu-west-1`.

**Prerequisite for steps 10 and 14:** the shared Valkey, barkeep's stack `platform-valkey` (created and rehearsed on 2026-11-30, roadie runs on it). From its outputs come `RedisHost` (`PrimaryEndpoint`), `RedisSecurityGroup` (`SecurityGroupId`) and the secret `CrumbSecretArn`, whose `password` is crumb's user password; crumb's databases are 6 and 7 ([docs/hosted.md](../docs/hosted.md#valkey)).

### Before anything (read only)

1. The domain is `consent.coderscantina.com` ([0018](../docs/decisions/0018-hosted-domain.md)).
2. The account as the inventory of 2026-11-30 found it. This repository is public, so the account id, the ARNs that contain it and the database endpoint are not written here; the commands below the table read them.

   | What | Found |
   | --- | --- |
   | ECS cluster `nb-clients01` | No capacity providers and no default strategy, so the templates use the Fargate launch type |
   | VPC | The default VPC `vpc-96df41f2`, `172.31.0.0/16`. Public subnets only, no NAT gateway, no VPC endpoints, so `AssignPublicIp=ENABLED` (the default) |
   | Subnets | `subnet-e7e05ebf` (1a) and `subnet-bfcda5c9` (1c). Not `subnet-26196542` (1b): the load balancer is not enabled in 1b |
   | Load balancer `nb-clients` | `nb-clients-406653055.eu-west-1.elb.amazonaws.com`. `LoadBalancerSecurityGroup=sg-4a776d32` (`web_access`, on the load balancer only). Not its other group `sg-31485249`, which other resources share |
   | HTTPS listener | Its default certificate covers `*.coderscantina.com`. Priorities 700 and 710 are free |
   | Certificate in us-east-1 | An issued one covers `*.coderscantina.com` |
   | Aurora `nb` | MySQL 8.0 compatible, `DatabaseSecurityGroup=sg-31485249` (`int_access`, shared) |
   | Valkey | The one that exists has cluster mode on, which Horizon does not run on. crumb waits for the new one (prerequisite) |
   | IAM OIDC providers | None, so `CreateOidcProvider=true` |
   | SES | `coderscantina.com` is verified with DKIM, and the account is out of the sandbox. No SMTP user for crumb |
   | DNS for `coderscantina.com` | Namecheap's own DNS, no Route 53 zone. `consent.coderscantina.com` does not resolve yet, and there is no wildcard record |
   | Names starting with `crumb` | None taken (stacks, ECR, S3, SSM, IAM roles, ECS, logs, Lambda, SNS, alarms, rules, schedules, security groups, CloudFront) |

   ```sh
   # ListenerArn
   aws elbv2 describe-listeners --load-balancer-arn "$(aws elbv2 describe-load-balancers --names nb-clients --query 'LoadBalancers[0].LoadBalancerArn' --output text)" --query 'Listeners[?Port==`443`].ListenerArn' --output text
   # CertificateArn
   aws acm list-certificates --region us-east-1 --query 'CertificateSummaryList[?contains(DomainName, `coderscantina.com`)].[DomainName,CertificateArn]' --output text
   # DatabaseHost
   aws rds describe-db-clusters --db-cluster-identifier nb --query 'DBClusters[0].Endpoint' --output text
   ```

   Before applying, check that the two priorities are still free: `aws elbv2 describe-rules --listener-arn <ListenerArn> --query 'Rules[].Priority'`.
3. CloudFront's origin-facing ranges for `CloudFrontRanges`, from AWS's public file (no AWS API call): `curl -s https://ip-ranges.amazonaws.com/ip-ranges.json | jq -r '[.prefixes[] | select(.service == "CLOUDFRONT_ORIGIN_FACING") | .ip_prefix] | join(",")'`.
4. The public repository `coderscantina/crumb` exists. Leave the repository variable `AWS_DEPLOY_ROLE_ARN` unset until step 13: until then every push runs Deploy as two skipped jobs, green.

### 1. Certificates (checks only)

Batch 1 ran on 2026-11-30: both certificates `ISSUED` for `coderscantina.com` and `*.coderscantina.com` (us-east-1 until 2027-01-23, the listener's until 2027-01-28), priorities 700 and 710 free, no OIDC provider, SES out of the sandbox with `coderscantina.com` verified, `consent.coderscantina.com` not resolving, no `crumb*` stacks.


5. **Check:** `aws acm describe-certificate --region us-east-1 --certificate-arn <CertificateArn from step 2>` shows `ISSUED` and `*.coderscantina.com` among its names. Nothing to request. It is the `CertificateArn` of step 8. On 2026-11-30 it ran until 2027-01-23, with renewal succeeding.
6. **Check:** the listener's default certificate (`aws elbv2 describe-listener-certificates --listener-arn <ListenerArn>`, then `aws acm describe-certificate` on it) is `ISSUED` and covers `*.coderscantina.com`. CloudFront checks it against `consent.coderscantina.com`. Nothing to request or add. On 2026-11-30 it ran until 2027-01-28, DNS validated, with renewal succeeding.

### 2. CI stack (`crumb-ci`)

Batch 2 ran on 2026-11-30 and 2026-12-01: `crumb-ci` (the trust condition needed GitHub's immutable subject), the SES SMTP user, the repository variable, and a Deploy run that pushed both images and stopped at Migrate as expected. Batch 3 ran on 2026-12-01: `crumb-edge` (distribution `dubsvblavp7b4.cloudfront.net`), the database and user on `nb` from a one-off task, the SSM parameters, `crumb-app`. `crumb-app` needed three tries: the alert topic's policy statements lacked the `Sid`s SNS requires, then the web tasks failed the load balancer's health check because `TrustHosts` answered `/up` from the task's address with 400 (`TrustHostsExceptHealthCheck` now lets `/up` through under any host). A failed create deletes `/ecs/crumb` with it, so the first install creates the services with `StartServices=false`, runs `kit:setup --force` and `scanner:install ecs --json` as `crumb-setup` tasks, then updates the stack with `StartServices=true` and `--use-previous-template`. On 2026-12-01 that left web, Horizon and the scheduler at one task each, both target groups healthy and `/up` answering 200 through the load balancer and through CloudFront.

Batch 4 ran on 2026-12-01: the `consent` CNAME at Namecheap (46 records before, 47 after, nothing else changed), the first invite to Mike (sent through SES). Step 20: the first full Deploy run needed two more read permissions on `crumb-deploy`, because CloudFormation runs the update with the caller's permissions: `ec2:DescribeSecurityGroups`, `DescribeSubnets` and `DescribeVpcs` for the typed parameters, and `iam:GetRole` on the three app roles. Run 46597151702 on `79f9834` then went green: migrations, stack `UPDATE_COMPLETE`, all three services on the new revision. A rerun of a Deploy run always fails at the image push, because the `sha-` tag already exists and ECR tags are immutable: retry with a new commit.


7. **Needs yes (IAM, ECR):** `aws cloudformation deploy --stack-name crumb-ci --template-file deploy/aws/ci.yaml --capabilities CAPABILITY_NAMED_IAM --parameter-overrides CreateOidcProvider=true`. Creates:
   - the IAM OIDC identity provider `token.actions.githubusercontent.com` (the account has none; check with `aws iam list-open-id-connect-providers`),
   - the IAM role `crumb-deploy`, assumable only by `repo:coderscantina@58169749/crumb@1475853591:ref:refs/heads/main` (GitHub's immutable subject for `coderscantina/crumb`) with audience `sts.amazonaws.com`, allowed to: push to the two ECR repositories; `ecr:GetAuthorizationToken`; `ecs:RegisterTaskDefinition`, `DeregisterTaskDefinition`, `DescribeTaskDefinition` (no resource scoping exists for these); `ecs:RunTask` on `crumb-setup:*` in `nb-clients01`; `ecs:DescribeTasks`, `DescribeServices`, `UpdateService` on `crumb-*` services and tasks in `nb-clients01`; `cloudformation:DescribeStacks`, `DescribeStackEvents`, `UpdateStack` on `crumb-app`; `scheduler:GetSchedule`, `UpdateSchedule` on `crumb/crumb-scanner`; `iam:PassRole` on `crumb-ecs-execution` and `crumb-app-task` (to ECS tasks) and `crumb-scanner-scheduler` (to EventBridge Scheduler),
   - ECR repositories `crumb` and `crumb-scanner` (immutable tags, scan on push, keep 30 images).

### 3. Edge stack (`crumb-edge`)

8. **Needs yes (IAM, S3, CloudFront, Lambda):** `aws cloudformation deploy --stack-name crumb-edge --template-file deploy/aws/edge.yaml --capabilities CAPABILITY_IAM --parameter-overrides CertificateArn=<step 5> LoadBalancerDomain=nb-clients-406653055.eu-west-1.elb.amazonaws.com WebAclArn=<the b10cks web ACL>`, the ARN from `aws cloudfront get-distribution-config --id E2B3M9A6PHN1FM --query DistributionConfig.WebACLId` (the `app.b10cks.com` distribution). Creates the private banner bucket and its policy (CloudFront reads, TLS only), two origin access controls, the CloudFront Function `crumb-edge-pointer-region`, the IAM role for the pointer Lambda (read `crumb/p_*` from the bucket, write its logs), the Lambda with its function URL (IAM auth) and two permissions for this distribution only, a cache policy, an origin request policy, the distribution for `consent.coderscantina.com` (PriceClass_100, the load balancer as its default origin, behind the b10cks web ACL) and a log group. Another distribution in the account holds the alias `*.coderscantina.com`. CloudFront allows the more specific alias on a second distribution in the same account, and the specific one wins. No DNS record points `consent.coderscantina.com` anywhere yet, so this changes nothing anyone sees.

### 4. Data and secrets

9. **Needs yes (Shared: Aurora nb):** on `nb`, `CREATE DATABASE crumb CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;` and a user `crumb` with all privileges on `crumb.*` only.
10. **Needs yes (SSM):** SecureString parameters `/crumb/APP_KEY` (`php artisan key:generate --show`), `/crumb/DB_PASSWORD`, `/crumb/MAIL_USERNAME`, `/crumb/MAIL_PASSWORD`, `/crumb/REDIS_PASSWORD` (the password of crumb's user on the shared Valkey), and placeholders for `/crumb/CRUMB_SCANNER_TOKEN` and `/crumb/CRUMB_SCANNER_SECRET` (filled in step 17).
11. **Needs yes (IAM):** a new IAM user for crumb's SES SMTP; its SMTP credentials are `/crumb/MAIL_USERNAME` and `/crumb/MAIL_PASSWORD`. Create it before step 10 stores them.
12. **Check:** `aws sesv2 get-email-identity --email-identity coderscantina.com` shows it verified with DKIM `SUCCESS`, and `aws sesv2 get-account` shows production access. That covers the sender `noreply@coderscantina.com`; nothing to add to DNS.

### 5. First images

13. **Needs yes (GitHub):** set the repository variable `AWS_DEPLOY_ROLE_ARN` to the `DeployRoleArn` output of `crumb-ci`, then run the Deploy workflow by hand once. It tests, pushes both images, then fails at "Migrate" because `crumb-setup` does not exist yet. That is expected; note the tag `sha-<commit>`.

### 6. App stack (`crumb-app`)

14. Create it with `StartServices=false` first (see above). **Needs yes (IAM; Shared: Aurora nb, the shared Valkey, the load balancer; ECS, EC2 security groups, S3, Scheduler, CloudWatch, SNS, EventBridge):** with the prerequisite in place, run the command below with `--no-execute-changeset` added, review the change set, then run it as written. `<…>` is what you fill in.

    ```sh
    aws cloudformation deploy --stack-name crumb-app --template-file deploy/aws/app.yaml \
      --capabilities CAPABILITY_NAMED_IAM --parameter-overrides \
      ImageTag=sha-<commit from step 13> \
      VpcId=vpc-96df41f2 VpcCidr=172.31.0.0/16 \
      Subnets=subnet-e7e05ebf,subnet-bfcda5c9 AssignPublicIp=ENABLED \
      CloudFrontRanges=<step 3> \
      ListenerArn=<step 2> LoadBalancerSecurityGroup=sg-4a776d32 \
      ConsentRulePriority=700 WebRulePriority=710 \
      DatabaseHost=<step 2> DatabaseSecurityGroup=sg-31485249 \
      RedisHost=<shared Valkey primary endpoint> RedisSecurityGroup=<its security group> \
      RedisScheme=tls RedisAuth=true RedisUsername=crumb RedisDb=6 RedisCacheDb=7 \
      MailFromAddress=noreply@coderscantina.com \
      AlarmEmail=m.wallner@coderscantina.com
    ```

    `app.yaml` is over the 51,200 bytes `--template-file` takes without an S3 bucket. Deploy a copy without the full-line comments instead (`grep -v -E '^\s*#' deploy/aws/app.yaml > /tmp/app.yaml`, about 48 KB), as on 2026-12-01. The Deploy workflow is not affected: it updates the stack with `--use-previous-template`.

    `AppDomain` defaults to `consent.coderscantina.com`. Creates:
    - IAM roles `crumb-ecs-execution` (pull images, write logs, read `/crumb/*` from SSM), `crumb-app-task` (read and write the banner bucket and the files bucket, nothing else), `crumb-scanner-scheduler` (run `crumb-scanner` in `nb-clients01`, pass the execution role),
    - security groups for the app tasks (in: 8000 from the load balancer) and the scanner (out: 443 to public IPv4 only),
    - **changes to shared resources:** an ingress rule on the Aurora `nb` security group (3306 from the crumb app tasks), one on the shared Valkey's security group (6379 from the crumb app tasks), and two listener rules on the shared load balancer for the host `consent.coderscantina.com` (`/api/consent*`, and the rest),
    - two target groups, five task definitions, three services on `nb-clients01`, the schedule group `crumb` and schedule `crumb-scanner`, the files bucket, the log group `/ecs/crumb` (30 days), the SNS topic `crumb-alerts` with an email subscription, four CloudWatch alarms and one EventBridge rule.
15. Confirm the SNS subscription mail.
16. **Needs yes (ECS task on Shared: Aurora nb):** run `kit:setup --force` once as a `crumb-setup` task ([runbook](../docs/hosted.md#runbook)).
17. **Needs yes (SSM):** run `scanner:install ecs --json` the same way, put the two values into the SSM parameters from step 10 and delete that log stream.

### 7. DNS

18. **Needs yes (Shared: DNS for coderscantina.com):** at Namecheap, which hosts the zone, add a CNAME record: host `consent`, value the `DistributionDomain` output of `crumb-edge`. Not the load balancer: the app and the banner files both come through CloudFront. Namecheap's API call `setHosts` replaces every record of the domain, so through the API: read all records first, keep them all, the mail records included, and show Mike the list before and after.

### 8. First team

19. Run `hosted:invite <Mike's address> --agency="Coder's Cantina"`, complete the signup at `https://consent.coderscantina.com`, accept the DPA, create a project for a test site, publish, embed `https://consent.coderscantina.com/crumb/p_<key>.js` and check it carries `self.crumbRegion`. Accept on the test site and check the record's network in the consent records list is your own `/24`, not a CloudFront one. Start a scan and wait for the next scanner run. That covers the milestone's first two acceptance criteria.
20. Push a commit to `main`: the Deploy workflow should run end to end. That covers the third.
21. Add the barkeep inventory entry from docs/hosted.md.

Before the first real team: Mike's DPA text replaces the placeholder (new file in `resources/legal/dpa/`, new `CRUMB_DPA_VERSION`), and the TCF CMP ID stays unset until IAB assigns one.

## Gaps

- Everything under "Not verified" above.
- `CloudFrontRanges` is a snapshot of AWS's list. When AWS adds an origin-facing range, visitors served through it are recorded with the edge's network until the parameter is refreshed (runbook in docs/hosted.md). Nothing watches `AmazonIpSpaceChanged` yet.
- The app also answers on the load balancer directly for `consent.coderscantina.com`, past CloudFront. Records from such requests carry the sender's own network, so it is not a way to forge one; restricting it would need a secret origin header checked in the listener rule.
- `scanner:install` on hosted prints the token and secret into the one-off task's log stream; the runbook says to delete it.
- Once `AWS_DEPLOY_ROLE_ARN` is set, the deploy workflow runs the tests twice on a push to `main` (`tests.yml` runs on that push as well), as `staging.yml` did.
- `.github/workflows/release.yml` still publishes to GHCR on CalVer tags; milestone 10 owns releases.
- Self-hosted installs with several teams leave `--public-only` off unless their operator sets it.
