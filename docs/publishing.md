# Publishing

How a project becomes files on a static host ([0004](decisions/0004-static-config-delivery.md)), where they go and which headers the host must send. The code is `app/Actions/Publishing`; the formats are the [consent model](contracts/consent-model.md#published-config) and [packages/runtime](../packages/runtime/README.md#publishing).

## What a publish writes

A project is identified everywhere by its public key, twelve lowercase letters and digits (`projects.key`, unique across teams, never changed). Every publish writes, on the `crumb` disk:

| File | Is | Cache-Control |
| --- | --- | --- |
| `l/<key>.v<N>/<locale>.json` | One `$defs/LocaleFile` per locale of the project | `public, max-age=31536000, immutable`, plus `Access-Control-Allow-Origin: *` |
| `crumb-ui.<hash>.js` | The runtime's UI chunk, copied from `packages/runtime/dist` when missing | `public, max-age=31536000, immutable` |
| `crumb-tcf.<hash>.js` | The TCF module, copied the same way, once a TCF project is published | `public, max-age=31536000, immutable` |
| `p_<key>.v<N>.js` | `self.crumbConfig=<config>;` followed by the runtime's loader; on TCF projects the `__tcfapi` stub goes between them | `public, max-age=31536000, immutable` |
| `p_<key>.js` | The pointer sites embed: the same content as `p_<key>.v<N>.js` | `public, max-age=300` (`CRUMB_POINTER_MAX_AGE`) |

The pointer is a copy, not a redirect: a bucket or a shared host cannot redirect per project, and the tag must load synchronously before the tags it controls. A host that can redirect (nginx, a CloudFront function) may answer `p_<key>.js` with a 302 to the versioned file instead, as the fixture server does; an edge function that knows the country answers it with `self.crumbRegion="AT";` followed by the project file.

A TCF project's locale files carry the GVL texts and the selected vendors' declarations ([consent model](contracts/consent-model.md#tcf), [TCF](tcf.md)).

The version `N` rises on every publish. A version whose project file already exists is skipped, never rewritten, because browsers and CDNs keep it forever. The scope version rises only when a category or service was added or a service moved to another category since the last publish; a text, theme or policy change keeps the visitors' choices. Each publish is a row in `publications` with the config and locale files exactly as written, so milestone 05 can show what visitors of a config version were asked.

For a client with the `approve` right, an agency publish compiles the project into a pending row and writes nothing; one of the client's people approves it (the files are then written as compiled at request time) or declines it. A newer request supersedes a pending one.

## Configuration

| Variable | Default | Is |
| --- | --- | --- |
| `CRUMB_PUBLISH_DISK` | `crumb` | The filesystem disk files are written to |
| `CRUMB_PUBLISH_ROOT` | `public/crumb` | Root of the `crumb` disk (local driver) |
| `CRUMB_PUBLISH_URL` | `APP_URL/crumb` | Public URL of the disk root, baked into every config (`locales.base`) and the embed snippet |
| `CRUMB_CONSENT_ENDPOINT` | `APP_URL/api/consent` | Where the runtime sends beacons; [consent records](consent-records.md) has the route |
| `CRUMB_POINTER_MAX_AGE` | `300` | Seconds the pointer is cached: how long a publish takes to reach every visitor |
| `CRUMB_RUNTIME_PATH` | `packages/runtime/dist` | The runtime build; `bun run build` at the root writes it |

Changing `CRUMB_PUBLISH_URL` or the endpoint takes effect on the next publish of each project; files already written keep the old URLs.

## Shared host (Apache)

The files land in `public/crumb/`, which Apache serves without PHP. `public/crumb/.htaccess` ships with the app and sets the headers above; it needs `mod_headers`. It also turns ETags off: with `mod_deflate`, Apache sends an ETag with a `-gzip` suffix that it then never matches, so a returning visitor past the pointer's five minutes would download the whole file again. By date alone the revalidation is a 304 of about 250 bytes.

## nginx

```nginx
location ~ ^/crumb/(p_[a-z0-9]+\.v[0-9]+|crumb-(ui|tcf)\.[0-9a-f]+)\.js$ {
    add_header Cache-Control "public, max-age=31536000, immutable";
}
location ~ ^/crumb/p_[a-z0-9]+\.js$ {
    add_header Cache-Control "public, max-age=300";
}
location ~ ^/crumb/l/.+\.json$ {
    add_header Access-Control-Allow-Origin "*";
    add_header Cache-Control "public, max-age=31536000, immutable";
}
```

## S3 and CloudFront (hosted)

Point `CRUMB_PUBLISH_DISK` at an S3 disk in `config/filesystems.php` and `CRUMB_PUBLISH_URL` at the CloudFront domain. Every object is written with `ContentType` and `CacheControl` metadata, so S3 serves the cache headers itself. The S3 driver needs `league/flysystem-aws-s3-v3`, which milestone 09 adds with the hosted deploy.

S3 object metadata cannot carry `Access-Control-Allow-Origin`. Either:

- attach a CloudFront response headers policy to the distribution with `Access-Control-Allow-Origin: *` for the path pattern `l/*` (the managed policy `SimpleCORS` does this), or
- give the bucket a CORS configuration allowing `GET` from `*` and forward the `Origin` header to S3 for `l/*`.

The first is simpler and keeps the cache key free of `Origin`.

## Checks

- `tests/Feature/Publishing/PublishTest.php` validates every written config and locale file against `docs/contracts/schema.v1.json` (opis/json-schema) and pins the version rules and the approval flow. It runs in `bin/gate`.
- `bun tests/e2e/publish.ts` (after `bun run build`) creates and publishes a project in the admin, serves the files the way `.htaccess` does next to the fixture shop, and checks blocking, unblocking and re-asking in Chromium. `--screenshots` also writes the admin screenshots to `evidence/m04/`.
