# Install on shared PHP hosting

This guide installs crumb on a plain PHP host: Apache or nginx with PHP-FPM, MySQL or MariaDB, and one cron line. No Redis, no daemons. [Shared-host mode](shared-host.md) explains what changes against the Docker setup.

You build the app once on your own computer and upload the result. The host only runs PHP.

A pre-built archive with a web installer is planned but not decided yet ([0014](decisions/0014-shared-host-package.md)). Until it exists, you need a shell on the host (SSH) for four commands during setup and after each upgrade.

## What you need

On the host:

- PHP 8.5 for the web server and on the command line, with the extensions `ctype`, `curl`, `dom`, `fileinfo`, `iconv`, `mbstring`, `openssl`, `pdo_mysql` and `tokenizer`, which PHP hosts ship as standard.
- MySQL 8 or MariaDB 11, with an empty database and a user for it.
- A domain or subdomain for crumb, for example `crumb.example.com`, with HTTPS.
- SSH access and a cron job that runs every minute.
- About 220 MB of disk for the app, plus the database. The optional region lookup file adds 130 MB.

On your computer, to build:

- git, PHP 8.5 with Composer 2, and [bun](https://bun.sh) 1.4.

## 1. Build

```sh
git clone https://github.com/coderscantina/crumb.git
cd crumb
composer install --no-dev --optimize-autoloader
bun install --frozen-lockfile
bun run build
```

`bun run build` writes the admin's assets to `public/build/` and the banner runtime to `packages/runtime/dist/`. Publishing copies the runtime from there, so both must be uploaded.

## 2. Upload

Upload the whole `crumb` folder to the host, except `node_modules/` and `.git/`, which only the build needs. Then point the domain's document root at the `public/` folder inside it. On all-inkl and similar hosts this is the "Pfad" or "document root" setting of the domain.

The app must be writable by PHP in `storage/`, `bootstrap/cache/` and `public/crumb/`, where published banners land.

## 3. Configure

In the app folder on the host, copy `.env.example` to `.env` and set:

```ini
APP_NAME=crumb
CRUMB_MODE=shared
APP_ENV=production
APP_DEBUG=false
APP_URL=https://crumb.example.com

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=your_database
DB_USERNAME=your_user
DB_PASSWORD=your_password

MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=crumb@example.com
MAIL_PASSWORD=your_mail_password
MAIL_FROM_ADDRESS=crumb@example.com

SMS_DRIVER=null
LOG_STACK=single
```

- Mail must work: the first account confirms its address by mail, and invites go out by mail.
- `SMS_DRIVER=null` turns the SMS channel off. Leave it unless you add an SMS provider.
- Passkeys are bound to the host in `APP_URL` and need HTTPS and a host name, not an IP address. Settle the host before people add passkeys: after a move to another host they have to add them again.
- Leave `CRUMB_PUBLISH_URL` and `CRUMB_CONSENT_ENDPOINT` unset. Banners are then served from `https://crumb.example.com/crumb/` and send consent to `https://crumb.example.com/api/consent`. [Publishing](publishing.md) lists the other settings.

Then generate the app key, which also encrypts the scanner secrets:

```sh
php artisan key:generate
```

Back up `.env`. Without its `APP_KEY`, sessions and the stored scanner secrets cannot be read.

## 4. Set up the database

```sh
php artisan kit:setup
php artisan optimize
php artisan kit:doctor
```

`kit:setup` creates the tables and the roles. `optimize` caches the configuration and routes. Run it again after every change to `.env`. `kit:doctor` should end with "All checks passed". A warning about the AI provider is expected without an OpenRouter key.

## 5. Add the cron line

In the host's cron settings, run this every minute, with your path:

```
* * * * * cd /path/to/crumb && php artisan schedule:run >> /dev/null 2>&1
```

It sends queued mail and notifications, runs the weekly scans' scheduling, syncs the TCF vendor list and deletes consent records past their retention. Without it, mail never leaves. `php artisan kit:doctor` reports jobs waiting for more than five minutes.

## 6. Create the first account

Open `https://crumb.example.com/register`. The first account owns the first team. Registration closes after it; everyone else joins by invite, from People or from a client's page.

## 7. Publish a banner

Create a client, then a project with the client site's domains, add its services and publish. The project page shows the snippet for the client site:

```html
<script src="https://crumb.example.com/crumb/p_<key>.js"></script>
```

It goes first in the page's `<head>`, before the tags it controls. [Publishing](publishing.md) explains the files.

The files in `public/crumb/` are served by the web server, not by PHP. On Apache, `public/crumb/.htaccess` sets their cache headers and needs `mod_headers`, which shared hosts have. On nginx, add the rules from [publishing](publishing.md#nginx) and point every other request at `public/index.php`, as for any Laravel app.

## Optional features

- **Cookie scans.** A shared host cannot run a browser. Scans run in a GitHub Action or on Cloudflare Browser Rendering and report back by signed webhook. Create the worker's token with `php artisan scanner:install github` and follow [scanning](scanning.md).
- **Region lookup**, for projects with region overrides and no CDN country header: `php artisan geo:download` fetches the free DB-IP database (about 130 MB) and cron renews it monthly. See [consent records](consent-records.md).
- **IAB TCF**, for sites that sell programmatic ads: needs your own IAB CMP ID in `CRUMB_TCF_CMP_ID`. See [TCF](tcf.md).
- **AI** drafts translations and explains scan findings: set `OPENROUTER_API_KEY`.

## Your own brand

crumb can carry your agency's brand instead of its own. Each team sets its name, logo, accent and support contact under Manage, Branding; owners and admins can change it, and client people see it in the admin and in every mail. The sign-in pages have no team yet, so they show the install brand. Running crumb for one agency, set it once in `.env`:

```dotenv
CRUMB_BRAND_NAME="Acme Agency"
CRUMB_BRAND_LOGO_URL=https://acme.example/logo.png
CRUMB_BRAND_ACCENT="#1d4ed8"
```

- `CRUMB_BRAND_NAME` replaces "crumb" on the sign-in pages, in the tab title and in mails. Empty falls back to `APP_NAME`.
- `CRUMB_BRAND_LOGO_URL` is an absolute http(s) URL of a PNG, WebP or JPEG. Mail clients load it too, so it has to be public.
- `CRUMB_BRAND_ACCENT` is `#rrggbb`. White or near-black text on it has to reach 4.5:1 contrast; a colour that does not is ignored and the default accent stays.

A team's branding overrides these field by field.

## Upgrade

1. Build the new version on your computer as in step 1.
2. Upload it over the old one. Keep `.env`, `storage/` and `public/crumb/` on the host.
3. Run `php artisan kit:setup` and `php artisan optimize`.

Published banner URLs keep working across upgrades.

## Back up

The database (it holds the consent records your clients may need as proof), `.env`, `storage/app/` and `public/crumb/`.

## Limits on shared hosting

- Other admins' edits show up within 30 seconds instead of at once, and presence ("who else is here") is off.
- Mail and notifications leave up to a minute late.
- Behind a reverse proxy or CDN, consent records store the proxy's network and the region lookup answers for the proxy, because the trusted proxy setting is not read once the configuration is cached. This is a known gap that is being fixed.
