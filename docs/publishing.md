# Publishing

How a project becomes files on a static host ([0004](decisions/0004-static-config-delivery.md)), where they go and which headers the host must send. The code is `app/Actions/Publishing`; the formats are the [consent model](contracts/consent-model.md#published-config) and [packages/runtime](../packages/runtime/README.md#publishing).

## What a publish writes

A project is identified everywhere by its public key, twelve lowercase letters and digits (`projects.key`, unique across teams, never changed). Every publish writes, on the `crumb` disk:

| File | Is | Cache-Control |
| --- | --- | --- |
| `l/<key>.v<N>/<locale>.json` | One `$defs/LocaleFile` per locale of the project | `public, max-age=31536000, immutable`, plus `Access-Control-Allow-Origin: *` |
| `crumb-ui.<hash>.js` | The runtime's UI chunk, copied from `packages/runtime/dist` when missing | `public, max-age=31536000, immutable` |
| `crumb-tcf.<hash>.js` | The TCF layers, copied the same way, once a TCF project is published. The runtime loads it with the first layer that shows | `public, max-age=31536000, immutable` |
| `crumb-cookies.<hash>.js` | The cookie information a privacy policy page embeds, copied the same way with every publish | `public, max-age=31536000, immutable` |
| `crumb-button.<hash>.js` | The settings button, copied the same way with every publish. The runtime loads it once the visitor chose, on projects with the button | `public, max-age=31536000, immutable` |
| `p_<key>.v<N>.js` | `self.crumbConfig=<config>;` followed by the runtime's loader; on TCF projects the TCF core, with `__tcfapi` itself and no stub, goes between them, and so does the experiment code while a banner experiment runs; with Microsoft UET services the UET code follows the loader | `public, max-age=31536000, immutable` |
| `p_<key>.js` | The pointer sites embed: the same content as `p_<key>.v<N>.js` | `public, max-age=300, stale-while-revalidate=86400` (`CRUMB_POINTER_MAX_AGE`) |

The versioned files are written inside the publish's transaction and the pointer only after its row has committed, so the pointer never names a version the beacon endpoint does not know; a publish that rolls back leaves an unused version number behind. Publishes of one project wait for each other on the project's row, and the pointer always copies the newest committed version under a cache lock. If moving the pointer fails after the commit, the error is reported and `php artisan publish:pointers [<key>...]` points every published project (or the named ones) at its newest committed version again; it is safe to run at any time.

The pointer is a copy, not a redirect: a bucket or a shared host cannot redirect per project, and the tag must load synchronously before the tags it controls. A host that can redirect (nginx, a CloudFront function) may answer `p_<key>.js` with a 302 to the versioned file instead, as the fixture server does; an edge function that knows the country answers it with `self.crumbRegion="AT";` followed by the project file.

The pointer's `stale-while-revalidate` lets a returning visitor's page run the copy it has for up to a day after the max-age and fetch the new one beside it, so the page never waits for crumb. A returning visitor therefore meets a publish, also one that asks everyone again, at the latest on the second page view after the max-age. Chromium and Firefox do this; a browser that does not know the directive revalidates after the max-age as before. A CDN in front must not serve old copies by the same directive: hosted crumb caps it ([hosted](hosted.md)).

While a banner experiment runs, every locale also gets `l/<key>.v<N>/b/<locale>.json`, variant b's texts, with the same headers, and the config carries `experiment` ([0024](decisions/0024-banner-experiments.md)). The publication row keeps the `experiment_id`. Starting or stopping an experiment changes the version, never the scope version.

A TCF project's locale files carry the GVL texts and the selected vendors' declarations ([consent model](contracts/consent-model.md#tcf), [TCF](tcf.md)).

The version `N` rises on every publish. A version whose project file already exists is skipped, never rewritten, because browsers and CDNs keep it forever. The scope version rises only when a category or service was added or a service moved to another category since the last publish, or when the person who publishes asks every visitor again and gives a reason (`askAgainReason` of `projects.publish`, kept on the publication, [0028](decisions/0028-choices-per-service.md)); a text, theme or policy change keeps the visitors' choices. Each publish is a row in `publications` with the config and locale files exactly as written, so milestone 05 can show what visitors of a config version were asked.

For a client with the `approve` right, an agency publish compiles the project into a pending row and writes nothing; one of the client's people approves it (the files are then written as compiled at request time) or declines it, with an optional reason of up to 1,000 characters that is kept on the declined row, shown in the history and quoted to the person who asked. A newer request supersedes a pending one.

Some publishes are crumb's own, written without a request and without approval, and the history marks them with `system` ([0023](decisions/0023-tcf-certification-choices.md)): `vendor-list` when `tcf:sync` stores a new Global Vendor List and every live TCF project gets its TCF part compiled again, and `tcf-suspended` when the operator switches TCF off for a publisher. Both start from the live publication, so a project's unpublished edits stay unpublished ([TCF](tcf.md)).

The client's people who may approve get `publishing.approval_requested`, and the person who asked gets `publishing.approved` or `publishing.declined` once they decide, with the reason if the client gave one. Both land in the inbox and go out by mail at the same time, since mail is the first rung of their ladder; a person can switch the mail off in their notification settings. Nobody who can no longer see the project is told, for example a requester who left the team while the request waited. The mail is queued, so on a shared host it goes out with the next `schedule:run`. Each names the project and the version and leads to the project's overview, where the review and the history are. A publish whose change list is empty, so nothing a visitor would notice (regenerated files after an upgrade, for example), goes live without the wait, and the client's people get `publishing.published_without_approval` in their inbox only ([0003](decisions/0003-tenancy.md#amendment-2026-11-29)). A first publish always waits.

## The runtime after an upgrade

A project keeps the banner runtime it was published with, so an upgrade of crumb reaches a site with that project's next publish. To bring it to live sites at once:

```
php artisan projects:republish --dry-run   # the projects it would republish
php artisan projects:republish             # or name them: projects:republish <key> <key>
```

It writes each live publication again exactly as it was published, with the installed runtime (`runtime-update` in the history). Unpublished edits stay unpublished, a request waiting for the client keeps waiting, no visitor is asked again and no client approves. Projects already on the installed runtime are left alone, so it is safe to run again. TCF projects are named and left alone: their runtime is validated under a CMP version and ships with [`tcf:republish`](tcf.md).

## What a publish changes

Before anything is written, the admin shows what the publish changes for visitors. `projects.preview` compiles the project the way a publish does and compares it with the live publication (`App\Actions\Publishing\DescribeChanges`): services added, removed, moved or changed, tags crumb starts or stops loading, categories, texts per language with each changed text before and after, languages, the privacy policy, imprint and group of sites links with their old and new destination, layout and look, the policy with both re-ask waits and Google Consent Mode, and TCF (vendors, ad tech providers, publisher restrictions). Each change says whether it asks visitors again, by the same rule as the scope version. On a first publish with no service outside the necessary category, the review warns that the banner would ask visitors about nothing. It does not block: publishing first and scanning the site is how the services are often found. `unchanged` is true when the project compiles to exactly what is live, or to what already waits for the client, so the admin offers no publish then, only "Ask visitors again", which opens the same review. A request waiting for the client is described against the live version in the same way (`pendingChanges`), which is what the client's person reads before approving.

## Configuration

| Variable | Default | Is |
| --- | --- | --- |
| `CRUMB_PUBLISH_DISK` | `crumb` | The filesystem disk files are written to |
| `CRUMB_PUBLISH_ROOT` | `public/crumb` | Root of the `crumb` disk (local driver) |
| `CRUMB_PUBLISH_URL` | `APP_URL/crumb` | Public URL of the disk root, baked into every config (`locales.base`) and the embed snippet |
| `CRUMB_CONSENT_ENDPOINT` | `APP_URL/api/consent` | Where the runtime sends beacons; [consent records](consent-records.md) has the route |
| `CRUMB_POINTER_MAX_AGE` | `300` | Seconds the pointer is cached: how long a publish takes to reach a new visitor |
| `CRUMB_RUNTIME_PATH` | `packages/runtime/dist` | The runtime build; `bun run build` at the root writes it |

Changing `CRUMB_PUBLISH_URL` or the endpoint takes effect on the next publish of each project; files already written keep the old URLs.

## Shared host (Apache)

The files land in `public/crumb/`, which Apache serves without PHP. `public/crumb/.htaccess` ships with the app and sets the headers above; it needs `mod_headers`. With `mod_deflate` and `mod_filter`, which most hosts have, it also compresses the files, and it turns ETags off: with `mod_deflate`, Apache sends an ETag with a `-gzip` suffix that it then never matches, so a returning visitor past the pointer's five minutes would download the whole file again. By date alone the revalidation is a 304 of about 250 bytes.

## nginx

nginx compresses only HTML unless told otherwise, so the first three lines belong to the rules.

```nginx
gzip on;
gzip_vary on;
gzip_types text/javascript application/javascript application/json;
location ~ ^/crumb/(p_[a-z0-9]+\.v[0-9]+|crumb-(ui|tcf|cookies|button)\.[0-9a-f]+)\.js$ {
    add_header Cache-Control "public, max-age=31536000, immutable";
}
location ~ ^/crumb/p_[a-z0-9]+\.js$ {
    add_header Cache-Control "public, max-age=300, stale-while-revalidate=86400";
}
location ~ ^/crumb/l/.+\.json$ {
    add_header Access-Control-Allow-Origin "*";
    add_header Cache-Control "public, max-age=31536000, immutable";
}
```

## S3 and CloudFront (hosted)

Set `CRUMB_PUBLISH_DISK=crumb-s3`, `CRUMB_S3_BUCKET` to the bucket and `CRUMB_PUBLISH_URL` to the public URL of the files. `CRUMB_S3_ROOT` (default empty) puts every key under a prefix, so the files can share a host with the app: hosted crumb writes under `crumb/` and serves it as `https://consent.coderscantina.com/crumb`. Every object is written with `ContentType` and `CacheControl` metadata, so S3 serves the cache headers itself, and with the `private` canned ACL: the bucket stays private and CloudFront reads it through origin access control. Credentials come from the AWS SDK's default chain (the ECS task role on hosted, `AWS_ACCESS_KEY_ID` elsewhere). `CRUMB_S3_REGION` (default `AWS_DEFAULT_REGION`, then `eu-west-1`), `CRUMB_S3_ENDPOINT` and `CRUMB_S3_PATH_STYLE` point the disk at another S3-compatible store.

S3 object metadata cannot carry `Access-Control-Allow-Origin`. Either:

- attach a CloudFront response headers policy to the distribution with `Access-Control-Allow-Origin: *` for the path pattern `l/*`. Its CORS settings must allow every request header (`Access-Control-Allow-Headers: *`): CloudFront answers a CORS request only when all its headers are allowed, and browsers add their own, such as Chromium's `priority`. The managed `SimpleCORS` policy allows none and fails in Chromium. Or
- give the bucket a CORS configuration allowing `GET` from `*` and forward the `Origin` header to S3 for `l/*`.

The first is simpler and keeps the cache key free of `Origin`; hosted crumb does that ([hosted](hosted.md), `deploy/aws/edge.yaml`). There the pointer is answered by the edge with the region prefix, as described above.

## Checks

- `tests/Feature/Publishing/PublishTest.php` validates every written config and locale file against `docs/contracts/schema.v1.json` (opis/json-schema) and pins the version rules and the approval flow. It runs in `bin/gate`.
- `tests/Feature/Publishing/S3PublishTest.php` publishes through the real S3 driver and AWS SDK against an in-process stand-in for S3 and checks every PUT's `Content-Type`, `Cache-Control` and ACL.
- `bun tests/e2e/managed.ts` (after `bun run build`) adds a managed Google Analytics 4 script in the admin, publishes, and checks on the fixture site `managed` that the tag loads only after consent and that the privacy policy page renders the cookie information. `--screenshots` writes the two admin sections to `evidence/ux/admin/`.
- `tests/Feature/Publishing/PublishChangesTest.php` pins the change list, `unchanged` and the description of a waiting request.
- `bun tests/e2e/project.ts` (after `bun run build`) reviews and publishes in the admin, as the agency and as a client's person, and checks the change list in words.
- `bun tests/e2e/publish.ts` (after `bun run build`) creates and publishes a project in the admin, serves the files the way `.htaccess` does next to the fixture shop, and checks blocking, unblocking and re-asking in Chromium. `--screenshots` also writes the admin screenshots to `evidence/m04/`.
