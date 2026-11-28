# @crumb-consent/scanner

The crumb cookie scanner worker (MIT). It pulls scan jobs from a crumb install, loads every page in headless Chromium without consent and after Accept all, and posts signed results. The protocol is [docs/contracts/scanner-protocol.md](../../docs/contracts/scanner-protocol.md); setting it up is [docs/scanning.md](../../docs/scanning.md).

## Run

```sh
CRUMB_URL=https://crumb.example CRUMB_SCANNER_TOKEN=… CRUMB_SCANNER_SECRET=… bun src/cli.ts [--once] [--poll 60] [--concurrency 4]
```

`php artisan scanner:install <name>` on the install prints the three values. Without `--once` the worker polls every `--poll` seconds; with it, it drains the waiting jobs and exits. `--concurrency` (or `CRUMB_SCANNER_CONCURRENCY`) is how many page loads run at once.

- Container: `docker build -t crumb-scanner .` here; the entrypoint is the CLI.
- GitHub Actions: [deploy/github-action.yml](deploy/github-action.yml) is a template to copy.

## Files

| Path | Is |
| --- | --- |
| `src/page-scan.js` | One page in one pass. Plain, self-contained JavaScript: the app's Cloudflare driver sends its source to Cloudflare's `/script` endpoint, so both drivers record the same way |
| `src/worker.ts` | Pulling jobs, running both passes per page, signing (`HMAC-SHA256` of the body, hex, in `X-Crumb-Signature`) and posting results |
| `src/cli.ts` | The command line |
| `scripts/open-cookie-database.ts` | Regenerates the app's `resources/data/open-cookie-database.json` from the pinned checkout (`bun sources/checkout.ts` first) |
| `test/fake-cloudflare.ts` | A stand-in for Cloudflare's `/script` endpoint on a local browser, used by `tests/e2e/scan.ts` |

## Checks

`bun run check`: typecheck, the worker against every fixture deployment (packages/fixtures) with the real runtime build, compared with the expected results, and actionlint on the Action template when it is installed. Chromium is needed once: `bunx playwright install chromium-headless-shell`.

## Request budget

The worker adds nothing to the banner runtime. Per page and pass it makes the page's own requests in a fresh context; the consent beacon is aborted.
