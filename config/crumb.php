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
        // How long a team keeps records unless it sets its own retention.
        'retention_months' => 36,
    ],

    // The DB-IP Lite city database the region lookup reads, written by
    // `php artisan geo:download`. Without the file every lookup answers null.
    'geo' => [
        'database' => env('CRUMB_GEO_DATABASE', storage_path('app/geo/dbip-city-lite.mmdb')),
    ],

    // The runtime build: loader.js, crumb-ui.<hash>.js and manifest.json,
    // written by `bun run build` in packages/runtime.
    'runtime_path' => env('CRUMB_RUNTIME_PATH', base_path('packages/runtime/dist')),

    // The shipped locale sources, one <locale>.json per locale.
    'locales_path' => base_path('locales'),

    // Whether the translation editor may write to locales_path. A
    // maintainer checks drafts on a local install and commits the files;
    // a deployed instance never rewrites its shipped texts.
    'locales_editable' => (bool) env('CRUMB_LOCALES_EDITABLE', env('APP_ENV') === 'local'),

];
