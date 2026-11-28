# Shared-host package: zip, web installer, scanner tokens

Run on 2026-11-28 on branch `rw-shared-host`, from `integration` at `ada21ce`, for decision [0014](../../docs/decisions/0014-shared-host-package.md). Nothing was released: no tag, no GitHub release, no push.

Machine: Apple M1 Pro (arm64), macOS 27.2. PHP 8.5.13 (CLI and FPM), Composer 2.11.3, bun 1.4.5, Playwright 1.65.1 with Chromium, MySQL 26.10.0, Apache 2.4.67 (the system `httpd` with its own config file, `mod_proxy_fcgi`, `mod_rewrite`, `mod_headers`). Apache and PHP-FPM ran from the session's scratch directory on ports 8842 and 9461 and were stopped afterwards.

## The zip

`bun run build && bin/package-shared-host <version>` writes `dist/crumb-<version>.zip`:

| | Size |
| --- | --- |
| Zip | 25,713,151 B (24.5 MiB) |
| Unpacked | 119.7 MB in 14,272 files; 151 MB on an APFS disk |
| `vendor/` | 13,517 files, 145 MB on disk, of which `aws/aws-sdk-php` is 72 MB |

What it holds: `app`, `bootstrap` (with `cache/packages.php` only), `config`, `database` (no SQLite file), `installer`, `lang`, `locales`, `public` with the built admin, `resources` without `resources/js`, `routes`, the `storage` skeleton, the production `vendor/` (`composer install --no-dev --optimize-autoloader`, `kit/reactive` copied in instead of the path repository's symlink), `packages/runtime/dist`, `packages/scanner/src/page-scan.js` for the Cloudflare driver, `artisan`, `composer.json`, `composer.lock`, `.env.example`, `LICENSE` and `VERSION`. No tests, `node_modules`, `.sources`, `evidence` or `docs`. The script fails on any symlink.

Before this branch the `--no-dev` vendor folder carried `jetbrains/phpstorm-stubs` (111 MB on disk), pulled in by `spatie/laravel-typescript-transformer` through `roave/better-reflection`. The transformer is only used by `types:generate`, so it moved to `require-dev`; its service provider registers only when the package is installed, and laravel-data skips `#[TypeScript]` attributes whose class is missing. The versions in `composer.lock` did not change; four packages moved from `packages` to `packages-dev`.

## End to end

`tests/e2e/installer.ts` (new) unpacks the zip, serves it with nothing in the environment, so the `.env` the installer writes is the only configuration, and drives the installer in Chromium. Run three ways, all green:

| Server | Database | Result |
| --- | --- | --- |
| PHP's built-in server, `bun tests/e2e/installer.ts --screenshots` | SQLite | 18 of 18 |
| PHP's built-in server, `E2E_DB_CONNECTION=mysql …` | MySQL 26.10 | 18 of 18 |
| Apache 2.4.67 with PHP-FPM 8.5.13 (`clear_env = yes`), document root `public/`, `AllowOverride All`, `--app <dir> --url http://127.0.0.1:8842` | MySQL 26.10 | 18 of 18 |

```
✓ a fresh upload answers every path with the installer
✓ every check passes on this host (0 failing)
✓ a form with differing passwords and no sender is refused and writes nothing
✓ a post without the form's token or from another origin is refused (403, 403)
✓ the last step shows the cron line for this folder
✓ .env is written, readable by owner and group only
✓ the same address now serves the app
✓ the first account is a verified root owner
✓ the project is published into public/crumb/ and served from http://127.0.0.1:50288/crumb/
✓ the shown token pulls jobs (204) and the URL and secret are what the worker needs
✓ a revoked token is refused (401)
✓ the owner's notification waited in the queue (2 job) until `php artisan schedule:run` ran it
✓ after the upload the owner ran the update
✓ with .env in place the installer is gone; a replayed install answers 405
✓ without .env, the install state refuses it (409) and nothing is written
✓ without .env and the install state, the database with accounts refuses it
✓ the install still has its 2 accounts and no other
✓ the log holds no error
```

"An upload of new code" is a new `VERSION` file in the unpacked folder: the code the admin and `kit:setup` compare against the recorded install state.

By hand on a fresh unpack served with the app folder itself as the document root (`php -S -t crumb`, `/public/index.php`): the check "Document root on the public folder" fails and the settings step answers 503.

## Beacons without the caches

The installer does not run `optimize`: after an upload a cached config would keep the old `VERSION` and a cached route file the old routes. On the Apache install above, `bun tests/load/consent.ts --rate 50 --seconds 60` against one published project: p50 13.8 ms, p95 17.6 ms, p99 21.7 ms, max 48.5 ms (milestone 10 measured p95 6.8 ms with `optimize`). The target is p95 under 100 ms. 1,200 of the 3,000 beacons answered 204 and 1,800 answered 429: every beacon came from 127.0.0.1, so the per-network limit applied.

## Screenshots

Each at 360 and 1280 px, light and dark (`<name>-<width>-<scheme>.png`), from the SQLite run. Looked at: the check, connected-worker and empty-Scanners pages at 1280 light, the settings, update and locked steps in dark, the errors, done and locked steps and the worker list at 360.

| Name | What |
| --- | --- |
| `installer-1-check` | The checks on this host |
| `installer-2-settings` | The empty settings form |
| `installer-3-errors` | Differing passwords and no sender address |
| `installer-4-done` | Installed, with the cron line |
| `installer-5-refused` | Without `.env` and install state, over a database with accounts |
| `installer-6-locked` | Without `.env`, the install state refuses |
| `scanners-1-empty` | The Scanners page before any worker |
| `scanners-2-connected` | The three values, shown once |
| `scanners-3-list` | Workers with when they last polled |
| `upgrade-1-asked` | An owner after an upload of new code |

## Not verified

- The release workflow's new steps did not run (no GitHub remote). actionlint passes. In CI the zip's end to end runs on PHP's built-in server, not PHP-FPM; Apache with PHP-FPM ran only here.
- No real shared host (all-inkl or other), no MariaDB, no nginx, no FTP upload. Unpacking with a host's file manager and the mode bits it keeps were not tried.
- An upgrade whose migrations change the `users`, `teams`, `memberships` or `roles` tables could fail `/auth/me` before the update step shows. This release has no such migration to try.
- Chromium only. The installer page had no axe pass.
