# Install with Docker

This guide runs crumb in full mode on one server with Docker Compose: the app image (FrankenPHP with Octane, Horizon, Reverb and the scheduler under supervisord), MariaDB, Redis, Caddy in front for HTTPS and the banner files, and optionally the cookie scanner. For plain PHP hosting, see [Install on shared PHP hosting](install-shared-host.md).

No image is published yet, so you build it from the source.

## What you need

- A Linux server with Docker Engine and the Compose plugin, 2 GB of memory and 10 GB of disk.
- A domain for crumb, for example `crumb.example.com`, pointing at the server, with ports 80 and 443 open. Caddy gets the TLS certificate.
- An SMTP account for mail.
- To build: git, PHP 8.5 with Composer 2, and [bun](https://bun.sh) 1.4, on the server or on any machine that can push the image to it.

## 1. Build the images

```sh
git clone https://github.com/coderscantina/crumb.git
cd crumb
composer install --no-dev --optimize-autoloader
bun install --frozen-lockfile
bun run build
docker build -t crumb:local --build-arg APP_VERSION=$(git describe --tags --always) .
docker build -t crumb-scanner:local packages/scanner
```

The image copies the built `vendor/`, `public/build/` and `packages/runtime/dist/` in, so the three build commands must run first. `APP_VERSION` tells the container when to run upgrade migrations: give every build its own.

## 2. Configure

Next to `deploy/compose.prod.yml`, create `deploy/.env`:

```ini
KIT_IMAGE=crumb
KIT_IMAGE_TAG=local
APP_NAME=crumb
APP_URL=https://crumb.example.com

DB_PASSWORD=a-long-random-password
DB_ROOT_PASSWORD=another-long-random-password

REVERB_APP_ID=crumb
REVERB_APP_KEY=a-random-key
REVERB_APP_SECRET=a-random-secret
REVERB_HOST=crumb.example.com
REVERB_PORT=443
REVERB_SCHEME=https

MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=crumb@example.com
MAIL_PASSWORD=your-mail-password
MAIL_FROM_ADDRESS=crumb@example.com
```

`openssl rand -hex 24` makes a good password, key or secret. `APP_KEY` may stay unset: the container generates one on first boot and keeps it on the storage volume. Back that volume up.

Passkeys are bound to the host in `APP_URL` and need HTTPS and a host name, not an IP address. Settle the host before people add passkeys: after a move to another host they have to add them again.

Create `deploy/compose.crumb.yml` beside it. It keeps published banners on the storage volume, lets Caddy serve them with their cache headers, and adds the scanner:

```yaml
services:
  app:
    environment:
      CRUMB_PUBLISH_ROOT: /app/storage/app/crumb
      CRUMB_PUBLISH_URL: ${APP_URL}/crumb
      SMS_DRIVER: 'null'
      OPENROUTER_API_KEY: ${OPENROUTER_API_KEY:-}
      CRUMB_TCF_CMP_ID: ${CRUMB_TCF_CMP_ID:-}
      CRUMB_BRAND_NAME: ${CRUMB_BRAND_NAME:-}
      CRUMB_BRAND_LOGO_URL: ${CRUMB_BRAND_LOGO_URL:-}
      CRUMB_BRAND_ACCENT: ${CRUMB_BRAND_ACCENT:-}

  caddy:
    image: caddy:2.10
    restart: unless-stopped
    ports:
      - '80:80'
      - '443:443'
    depends_on:
      - app
    volumes:
      - ./Caddyfile:/etc/caddy/Caddyfile:ro
      - app-storage:/srv/storage:ro
      - caddy-data:/data

  scanner:
    image: crumb-scanner:local
    restart: unless-stopped
    profiles: ['scanner']
    command: ['--poll', '60']
    environment:
      CRUMB_URL: http://app:8000
      CRUMB_SCANNER_TOKEN: ${CRUMB_SCANNER_TOKEN:-}
      CRUMB_SCANNER_SECRET: ${CRUMB_SCANNER_SECRET:-}

volumes:
  caddy-data:
```

And `deploy/Caddyfile`, with your domain:

```caddyfile
crumb.example.com {
	encode gzip

	handle /crumb/* {
		root * /srv/storage/app
		@versioned path_regexp ^/crumb/(p_[a-z0-9]+\.v[0-9]+|crumb-(ui|tcf|cookies|button)\.[0-9a-f]+)\.js$
		header @versioned Cache-Control "public, max-age=31536000, immutable"
		@pointer path_regexp ^/crumb/p_[a-z0-9]+\.js$
		header @pointer Cache-Control "public, max-age=300, stale-while-revalidate=86400"
		@locales path_regexp ^/crumb/l/.+\.json$
		header @locales Access-Control-Allow-Origin "*"
		header @locales Cache-Control "public, max-age=31536000, immutable"
		file_server
	}

	@reverb path /app/* /apps/*
	reverse_proxy @reverb app:8001

	reverse_proxy app:8000
}
```

## 3. Start

```sh
cd deploy
docker compose -f compose.prod.yml -f compose.crumb.yml up -d --wait
docker compose -f compose.prod.yml -f compose.crumb.yml exec app php artisan kit:doctor
```

On first boot the container creates the tables and roles (`kit:setup`). `kit:doctor` should end with "All checks passed". A warning about the AI provider is expected without an OpenRouter key.

## 4. Create the first account

Open `https://crumb.example.com/register`. The first account owns the first team; registration closes after it, and everyone else joins by invite.

Create a client, then a project with the client site's domains, add its services and publish. The project page shows the snippet that goes first in the client site's `<head>`:

```html
<script src="https://crumb.example.com/crumb/p_<key>.js"></script>
```

It goes first in the page's `<head>`. On sites with Google Tag Manager the crumb tag still goes first, above the container snippet. To let the container own Consent Mode, import crumb's tag template on the Consent Initialization trigger ([GTM template](../packages/gtm-template/README.md)).

## 5. Turn on cookie scans

```sh
docker compose -f compose.prod.yml -f compose.crumb.yml exec app php artisan scanner:install docker
```

Put the printed `CRUMB_SCANNER_TOKEN` and `CRUMB_SCANNER_SECRET` into `deploy/.env`, then start the worker:

```sh
docker compose -f compose.prod.yml -f compose.crumb.yml --profile scanner up -d
```

The worker loads your clients' pages in Chromium. Run it on a network that cannot reach internal services: a project's domain could point at an internal address. [Scanning](scanning.md) has the other drivers.

## Optional features

- **Region lookup**: `docker compose … exec app php artisan geo:download` fetches the free DB-IP database (about 130 MB) to the storage volume; the scheduler renews it monthly. See [consent records](consent-records.md).
- **IAB TCF**: set `CRUMB_TCF_CMP_ID` in `deploy/.env` to your own IAB CMP ID. See [TCF](tcf.md). Publishers in the EEA who use Google AdSense, Ad Manager or AdMob need a Google-certified CMP, and crumb is not certified yet.
- **AI** for translation drafts and scan explanations: set `OPENROUTER_API_KEY` in `deploy/.env`.

## Your own brand

crumb can carry your agency's brand instead of its own. Each team sets its name, logo, accent and support contact under Manage, Branding; owners and admins can change it, and client people see it in the admin and in every mail. The sign-in pages have no team yet, so they show the install brand. Running crumb for one agency, set it once in `deploy/.env`; `compose.crumb.yml` above passes it to the app:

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

Pull the new source, run the build commands of step 1 with a new `APP_VERSION`, then `docker compose -f compose.prod.yml -f compose.crumb.yml up -d --wait`. The container sees the new version and migrates on boot. Published banner URLs keep working. A site gets the new banner runtime with its next publish, or at once with `php artisan projects:republish` ([publishing](publishing.md#the-runtime-after-an-upgrade)).

## Back up

The `db-data` volume (consent records your clients may need as proof) and the `app-storage` volume (the app key, published banners, uploads). `redis-data` holds only caches and queues.
