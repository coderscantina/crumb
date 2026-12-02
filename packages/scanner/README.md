# @crumb-consent/scanner

The crumb cookie scanner worker (MIT). It pulls scan jobs from a crumb install, loads every page in headless Chromium without consent and after Accept all, and posts signed results. The protocol is [docs/contracts/scanner-protocol.md](../../docs/contracts/scanner-protocol.md); setting it up is [docs/scanning.md](../../docs/scanning.md).

## Run

```sh
CRUMB_URL=https://crumb.example CRUMB_SCANNER_TOKEN=… CRUMB_SCANNER_SECRET=… bun src/cli.ts [--once] [--poll 60] [--concurrency 4]
```

`php artisan scanner:install <name>` on the install prints the three values. Without `--once` the worker polls every `--poll` seconds; with it, it drains the waiting jobs and exits. `--concurrency` (or `CRUMB_SCANNER_CONCURRENCY`) is how many page loads run at once. `--public-only` (or `CRUMB_SCANNER_PUBLIC_ONLY=1`) keeps the browser on public addresses: see below.

- Container: `docker build -t crumb-scanner .` here; the entrypoint is the CLI.
- GitHub Actions: [deploy/github-action.yml](deploy/github-action.yml) is a template to copy.

## Files

| Path | Is |
| --- | --- |
| `src/page-scan.js` | One page in one pass. Plain, self-contained JavaScript: the app's Cloudflare driver sends its source to Cloudflare's `/script` endpoint, so both drivers record the same way |
| `src/worker.ts` | Pulling jobs, running both passes per page, signing (`HMAC-SHA256` of the body, hex, in `X-Crumb-Signature`) and posting results |
| `src/cli.ts` | The command line |
| `src/guard.ts` | The forward proxy behind `--public-only`: resolves every host itself, refuses private, loopback, link-local and reserved addresses, and connects to the address it checked |
| `scripts/open-cookie-database.ts` | Regenerates the app's `resources/data/open-cookie-database.json` from the pinned checkout (`bun sources/checkout.ts` first) |
| `test/fake-cloudflare.ts` | A stand-in for Cloudflare's `/script` endpoint on a local browser, used by `tests/e2e/scan.ts` |

## Checks

`bun run check`: typecheck, the worker against every fixture deployment (packages/fixtures) with the real runtime build, compared with the expected results, and actionlint on the Action template when it is installed. Chromium is needed once: `bunx playwright install chromium-headless-shell`.

## Keeping the browser away from the credentials

The token and secret speak for the whole install, and the browser loads pages anyone can publish. So:

- Chromium runs with its sandbox. It needs unprivileged user namespaces; where it cannot start, the worker exits with code 2 and says so, unless `CRUMB_SCANNER_SANDBOX=off` turns the sandbox off on purpose, which it logs. Docker's default seccomp profile does not allow the namespaces, so a container needs a profile that does (Chrome's own, for example), or `CRUMB_SCANNER_SANDBOX=off`. AWS Fargate allows neither, so hosted crumb's scanner task sets `CRUMB_SCANNER_SANDBOX=off` (`deploy/aws/app.yaml`) and relies on the next two points, no task role and outbound 443 to public addresses only. The GitHub Actions template runs on the runner itself, as its unprivileged user, with the sandbox.
- The browser gets `PATH`, `HOME`, `LANG`, `TZ`, `TMPDIR` and `FONTCONFIG_PATH` and nothing else, never `CRUMB_SCANNER_TOKEN` or `CRUMB_SCANNER_SECRET`.
- On Linux the worker makes itself non-dumpable (`prctl(PR_SET_DUMPABLE, 0)`) before Chromium starts, so a renderer that escaped, running as the same user, can neither read the worker's `/proc/<pid>/environ` or memory nor attach to it. Where that call fails the worker exits with code 2.

Each page load gets 120 s in all, after which its context is closed and the load is an error; each list in a page's result is cut to the protocol's 1,000 entries and entries over its lengths are left out, so a hostile page cannot make the whole result invalid. A result the install refuses fails its scan there and the worker goes on with the next job (`--once` then exits with code 1). A scan whose claim timed out twice fails instead of going out a third time.

## Public sites only

A worker that scans other people's domains from inside a network (hosted crumb on ECS, any install with several teams) runs with `--public-only`. The browser then sends every request through `src/guard.ts`, which resolves the host itself and refuses it when any address is private (RFC 1918, `100.64.0.0/10`), loopback, link-local (`169.254.0.0/16`, so the cloud metadata and ECS credential endpoints), unique local IPv6 (`fc00::/7`), documentation, multicast or reserved. It connects to the addresses it checked, IPv4 first and the next one when an address does not answer, so a DNS answer that changes in between cannot reach an internal address and a dual-stack site still loads on a network without IPv6. A job page on such a host fails with the reason; a subresource on one is refused like a blocked request. WebRTC is limited to the proxy. Without the flag the worker loads anything, which is what a self-hoster scanning a LAN staging site wants.

## Request budget

The worker adds nothing to the banner runtime. Per page and pass it makes the page's own requests in a fresh context; the consent beacon is aborted.
