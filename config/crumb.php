<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Publishing
|--------------------------------------------------------------------------
|
| Where published banners go and where visitors' browsers find them
| (decision 0004). Shared hosts write to public/crumb on the `crumb` disk and
| serve it with the rules in public/crumb/.htaccess; hosted points the disk at
| S3 and the URL at CloudFront. docs/publishing.md has the server setup.
|
*/

return [

    // The install's brand: what the sign-in pages, the mails and every team
    // without its own branding show. For a self-hoster who runs crumb for one
    // agency. A team's branding overrides it field by field.
    'brand' => [
        'name' => env('CRUMB_BRAND_NAME') ?: env('APP_NAME', 'crumb'),
        // An absolute https URL of a PNG, WebP or JPEG; empty shows the crumb mark.
        'logo_url' => env('CRUMB_BRAND_LOGO_URL'),
        // #rrggbb; it must keep text on it at 4.5:1, or the default stays.
        'accent' => env('CRUMB_BRAND_ACCENT'),
    ],

    'publish' => [
        // A filesystem disk from config/filesystems.php.
        'disk' => env('CRUMB_PUBLISH_DISK', 'crumb'),
        // The public URL of that disk's root, without a trailing slash.
        'url' => rtrim((string) env('CRUMB_PUBLISH_URL', rtrim((string) env('APP_URL', 'http://localhost'), '/').'/crumb'), '/'),
        // Seconds browsers and CDNs keep the pointer p_<key>.js before
        // asking again: how long a publish takes to reach every visitor.
        'pointer_max_age' => (int) env('CRUMB_POINTER_MAX_AGE', 300),
    ],

    // Where the runtime sends consent beacons. routes/consent.php answers it
    // at APP_URL/api/consent; point it elsewhere only at a proxy for that.
    'endpoint' => rtrim((string) env('CRUMB_CONSENT_ENDPOINT', rtrim((string) env('APP_URL', 'http://localhost'), '/').'/api/consent'), '/'),

    // Consent records (docs/consent-records.md).
    'consent' => [
        // Beacons a project may send per minute; more answer 429 and are
        // not recorded.
        'rate_limit' => (int) env('CRUMB_CONSENT_RATE_LIMIT', 1200),
        // Beacons one visitor network (IPv4 /24, IPv6 /48) may send to one
        // project per minute; more answer 429 and are not recorded.
        'network_rate_limit' => (int) env('CRUMB_CONSENT_NETWORK_RATE_LIMIT', 60),
        // How long a team keeps records unless it sets its own retention.
        'retention_months' => 36,
    ],

    // The DB-IP Lite city database the region lookup reads, written by
    // `php artisan geo:download`. Without the file every lookup answers null.
    'geo' => [
        'database' => env('CRUMB_GEO_DATABASE', storage_path('app/geo/dbip-city-lite.mmdb')),
    ],

    // The runtime build: loader.js, the crumb-*.<hash>.js chunks and manifest.json,
    // written by `bun run build` in packages/runtime.
    'runtime_path' => env('CRUMB_RUNTIME_PATH', base_path('packages/runtime/dist')),

    // The shipped locale sources, one <locale>.json per locale.
    'locales_path' => base_path('locales'),

    // Whether the translation editor may write to locales_path. A
    // maintainer checks drafts on a local install and commits the files;
    // a deployed instance never rewrites its shipped texts.
    'locales_editable' => (bool) env('CRUMB_LOCALES_EDITABLE', env('APP_ENV') === 'local'),

    /*
    | Hosted crumb (decision 0013, docs/hosted.md). Off for self-hosters.
    | On, signup is by invite or waitlist approval only, each new team
    | accepts the DPA before it can work.
    */
    'hosted' => [
        'enabled' => (bool) env('CRUMB_HOSTED', false),
        // Names resources/legal/dpa/<version>.md. A new version asks every
        // team's owner to accept again.
        'dpa_version' => (string) env('CRUMB_DPA_VERSION', '2026-11-draft'),
        // How long a signup invite stays valid.
        'signup_expiry_days' => (int) env('CRUMB_SIGNUP_EXPIRY_DAYS', 14),
    ],

    /*
    | IAB TCF 2.3 (decision 0007, docs/tcf.md). Every TC string names the
    | CMP that made it, so TCF stays off for every project until the
    | installation has its own IAB CMP ID. Self-hosters bring theirs.
    */
    'tcf' => [
        'cmp_id' => is_numeric(env('CRUMB_TCF_CMP_ID')) ? (int) env('CRUMB_TCF_CMP_ID') : null,
        // Raised by the operator whenever the CMP changes in a way vendors
        // should be able to tell apart.
        'cmp_version' => (int) env('CRUMB_TCF_CMP_VERSION', 1),
        // Where tcf:sync reads vendor-list.json and purposes-<lang>.json.
        // Only the server reads it; browsers never load the GVL from IAB.
        'gvl_url' => rtrim((string) env('CRUMB_TCF_GVL_URL', 'https://vendor-list.consensu.org/v3'), '/'),
        // IAB's list of registered CMPs: a TCF publish needs the CMP ID on it.
        'cmp_list_url' => (string) env('CRUMB_TCF_CMP_LIST_URL', 'https://cmp-list.consensu.org/v2/cmp-list.json'),
        // Google's ad tech providers for Additional Consent.
        'atp_url' => (string) env('CRUMB_TCF_ATP_URL', 'https://storage.googleapis.com/tcfac/additional-consent-providers.csv'),
    ],

];
