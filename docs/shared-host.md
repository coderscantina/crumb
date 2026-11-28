# Shared-host mode

crumb runs on plain PHP hosting: PHP-FPM, MySQL or MariaDB, and one cron line. No Redis, no Horizon, no Reverb, no Octane, no long-running process ([0002](decisions/0002-kit-clean-copy-with-shared-host-mode.md)). Hosted crumb and the Docker image run full mode instead.

## The switch

`CRUMB_MODE` in `.env` picks the mode. `App\Support\HostingMode` is the one place that says what it changes.

| Piece | `full` | `shared` |
| --- | --- | --- |
| Web | FrankenPHP and Octane | PHP-FPM, `public/index.php` |
| Cache (`CACHE_STORE`) | redis | database (`cache` table) |
| Sessions (`SESSION_DRIVER`) | redis | database (`sessions` table) |
| Queue (`QUEUE_CONNECTION`) | redis, Horizon | database (`jobs` table), drained by cron |
| Reactive registry (`REACTIVE_REGISTRY`) | redis | database (`reactive_*` tables) |
| Live updates (`BROADCAST_CONNECTION`) | Reverb pushes | null; the client polls every 30 seconds |

The mode only sets defaults. Setting one of the variables in brackets overrides that piece alone, for example `CACHE_STORE=file`.

## Install

1. PHP 8.5 with `pdo_mysql`, `mbstring`, `intl`, `bcmath`, `dom`, `curl` and `zip`. The document root points at `public/`.
2. Upload the app with its `vendor/`, `public/build/` and `packages/runtime/dist/` (built with `composer install --no-dev` and `bun run build`; publishing copies the runtime from there). Published banners land in `public/crumb/`, see [publishing](publishing.md). How a release is packaged for shared hosts is still open ([0014](decisions/0014-shared-host-package.md)).
3. Copy `.env.example` to `.env` and set `CRUMB_MODE=shared`, `APP_KEY` (`php artisan key:generate`), `APP_URL`, the `DB_*` values and the mail settings.
4. `php artisan kit:setup` migrates the database and writes the roles. It is safe to run again after an upgrade.
5. Add the cron line, with the path to the app:

   ```
   * * * * * cd /path/to/crumb && php artisan schedule:run >> /dev/null 2>&1
   ```

6. `php artisan optimize` caches config, routes and the reactive name maps. Run it again after every change to `.env` or an upgrade.

## What cron does

`schedule:run` runs once a minute. Besides the daily prunes (consent records past their team's retention among them, [consent records](consent-records.md)) and the 15 minute `reactive:gc`, in shared mode it starts `queue:work --stop-when-empty --max-time=50` on the `reactive` and `default` queues, so every queued job (mail, notification escalation, webhook delivery, thumbnails) runs within about a minute and the worker exits before the next run starts. `withoutOverlapping` keeps a slow run from stacking.

## What changes for users

- The admin learns about another person's edit on the next poll, at most 30 seconds later, instead of on a push. Their own edits show at once.
- Mail and other queued work leave up to a minute later than on a worker.
- Presence (who else is on a page) needs Reverb and is off.

## Checking an install

- `php artisan kit:doctor` reports the queue backlog. A job waiting more than five minutes means the cron line is missing or failing.
- `bin/smoke-shared-host` boots the app in shared mode on PHP's built-in server with Redis pointed at a closed port, signs up, runs a reactive query and a mutation, queues a mail and drains it through `schedule:run`. CI runs it on every push.
