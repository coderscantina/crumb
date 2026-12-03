# Install on shared PHP hosting

This guide installs crumb on a plain PHP host: Apache or nginx with PHP-FPM, MySQL or MariaDB, and one cron line. No Redis, no daemons, no shell. [Shared-host mode](shared-host.md) explains what changes against the Docker setup.

Every release has a zip with everything built in, `vendor/` and the built admin and banner included ([0014](decisions/0014-shared-host-package.md)). You upload it, open the domain, and a web installer does the rest.

## What you need

- PHP 8.5, with the extensions `ctype`, `curl`, `dom`, `fileinfo`, `iconv`, `mbstring`, `openssl`, `pdo_mysql` and `tokenizer`, which PHP hosts ship as standard. The installer checks them.
- MySQL 8 or MariaDB 11, with an empty database and a user for it. A SQLite file works too, for a small install or for trying crumb out.
- A domain or subdomain for crumb, for example `crumb.example.com`, with HTTPS, whose document root you can set.
- FTP or the host's file manager, and a cron job that runs every minute.
- About 155 MB of disk for the app, plus the database. The optional region lookup file adds 130 MB.

## 1. Upload

Download `crumb-<version>.zip` from the [releases](https://github.com/coderscantina/crumb/releases). It holds one folder, `crumb/`. Unpack it and upload that folder, or upload the zip and unpack it with the host's file manager. Some FTP programs hide files whose names start with a dot; `public/.htaccess` and `public/crumb/.htaccess` must arrive too.

Point the domain's document root at the `public/` folder inside `crumb/`. On all-inkl and similar hosts this is the "Pfad" or "document root" setting of the domain. Never point it at `crumb/` itself: the settings file the installer writes would then be public, and the installer refuses to run.

## 2. Run the installer

Open `https://crumb.example.com`. As long as the folder has no `.env`, every address answers with the installer.

1. **Check.** It reads the PHP version, the extensions, whether every file arrived, whether PHP can write to the folders it needs (the `crumb` folder itself for `.env`, `storage/`, `bootstrap/cache/`, `database/` and `public/crumb/`, where published banners land), and whether the document root is right. Fix what it marks and reload. Once every check passes it writes a setup code to `storage/app/setup/setup-code.txt` in the `crumb` folder.
2. **Settings.**
   - The setup code. Whoever installs becomes the owner and root, and the domain is public from the moment of the upload, so the installer asks for proof that you have the host's files: open `storage/app/setup/setup-code.txt` with your FTP program or the host's file manager and copy the code. The folder is outside the document root, so nobody can read it over the web. Do the install soon after the upload all the same; the file is deleted once the install is done.
   - The URL crumb runs at. Banners are served from `<URL>/crumb/` and send consent to `<URL>/api/consent`; [publishing](publishing.md) lists the settings that change that.
   - The database. The installer connects once before it continues, and refuses a database that holds a crumb install already. SQLite always lives in `database/database.sqlite`.
   - Mail: an SMTP server, the host's sendmail, or none (mail is written to `storage/logs/laravel.log`, for trying crumb out). Invites and password resets go out by mail, so a live install needs one of the first two.
   - Your account: the first owner, and root, which opens the [scanner](#cookie-scans) and translation pages. Its address counts as confirmed, so a typo in the mail settings cannot lock you out.
3. **Install.** It creates the tables and the roles, creates your account, writes `.env` with a new app key and `CRUMB_MODE=shared`, and shows the cron line for this folder. Then it locks itself for good.

Back up `.env`. Without its `APP_KEY`, sessions and the stored scanner secrets cannot be read. To change a setting later, edit `.env` over FTP.

## 3. Add the cron line

In the host's cron settings, run this every minute, with the path the installer showed:

```
* * * * * cd /path/to/crumb && php artisan schedule:run >> /dev/null 2>&1
```

If plain `php` is an older version on the command line, use the host's command for PHP 8.5, for example `php85` or `/usr/bin/php8.5`.

It sends queued notifications, runs the weekly scans' scheduling, syncs the TCF vendor list and deletes consent records past their retention. Without it, notifications never leave.

## 4. Publish a banner

Sign in at `https://crumb.example.com/login`. Create a client, then a project with the client site's domains, add its services and publish. The project page shows the snippet for the client site:

```html
<script src="https://crumb.example.com/crumb/p_<key>.js"></script>
```

It goes first in the page's `<head>`, before the tags it controls. [Publishing](publishing.md) explains the files.

On sites with Google Tag Manager the crumb tag still goes first, above the container snippet. To let the container own Consent Mode, import crumb's tag template on the Consent Initialization trigger ([GTM template](../packages/gtm-template/README.md)).

The files in `public/crumb/` are served by the web server, not by PHP. On Apache, `public/crumb/.htaccess` sets their cache headers and needs `mod_headers`, which shared hosts have. On nginx, add the rules from [publishing](publishing.md#nginx) and point every other request at `public/index.php`, as for any Laravel app.

Everyone else joins by invite, from People or from a client's page.

## Optional features

- <a id="cookie-scans"></a>**Cookie scans.** A shared host cannot run a browser. Scans run in a GitHub Action or on Cloudflare Browser Rendering and report back by signed webhook. As root, open **Scanners** in the admin, connect a worker and follow [scanning](scanning.md).
- **Region lookup**, for projects with region overrides and no CDN country header: `php artisan geo:download` fetches the free DB-IP database (about 130 MB) and cron renews it monthly. The first download needs a shell, or a run of the command through the host's cron settings. See [consent records](consent-records.md).
- **IAB TCF**, for sites that sell programmatic ads: needs your own IAB CMP ID in `CRUMB_TCF_CMP_ID`. See [TCF](tcf.md). Publishers in the EEA who use Google AdSense, Ad Manager or AdMob need a Google-certified CMP, and crumb is not certified yet.
- **AI** drafts translations and explains scan findings: set `OPENROUTER_API_KEY` in `.env`.

## Upgrade

1. Back up the database.
2. Upload the new version's `crumb/` folder over the old one. `.env`, `storage/`, `database/database.sqlite` and the published files in `public/crumb/` stay: the zip carries no data, so uploading over them keeps it.
3. Sign in as an owner. crumb sees the new version and asks to update the database; confirm, and it runs the new migrations. Until then everyone who signs in sees the update step instead of the app.

Published banner URLs keep working across upgrades. A site gets the new banner runtime with its next publish, or at once with `php artisan projects:republish` ([publishing](publishing.md#the-runtime-after-an-upgrade)).

The zip install runs without the configuration and route caches (`php artisan optimize`), so new code is read on the next request. On Apache with PHP-FPM, a beacon to the consent endpoint took 17.6 ms at the 95th percentile without them ([evidence](../evidence/release/README.md)).

## With a shell

The same install from a git checkout, for hosts with SSH: `composer install --no-dev --optimize-autoloader`, `bun install --frozen-lockfile` and `bun run build` on your computer, upload, copy `.env.example` to `.env` and set the values above (`CRUMB_MODE=shared`, `APP_ENV=production`, `APP_DEBUG=false`, `SMS_DRIVER=null`, the database and mail), then `php artisan key:generate`, `php artisan kit:setup` and `php artisan optimize`. After an upgrade, `php artisan kit:setup` and `php artisan optimize` again. `php artisan kit:doctor` checks the install and reports jobs waiting for more than five minutes; `php artisan scanner:install <name>` connects a scanner worker.

## Back up

The database (it holds the consent records your clients may need as proof), `.env`, `storage/app/` and `public/crumb/`.

## Limits on shared hosting

- Other admins' edits show up within 30 seconds instead of at once, and presence ("who else is here") is off.
- Queued notifications leave up to a minute late.
- With a cached configuration (the shell route's `php artisan optimize`) behind a reverse proxy or CDN, consent records store the proxy's network and the region lookup answers for the proxy, because `TRUSTED_PROXIES` is not read once the configuration is cached. This is a known gap that is being fixed. The zip install caches nothing and is not affected.
