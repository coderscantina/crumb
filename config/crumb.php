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

    // Where the runtime sends consent beacons (milestone 05 answers it).
    'endpoint' => rtrim((string) env('CRUMB_CONSENT_ENDPOINT', rtrim((string) env('APP_URL', 'http://localhost'), '/').'/api/consent'), '/'),

    // The runtime build: loader.js, crumb-ui.<hash>.js and manifest.json,
    // written by `bun run build` in packages/runtime.
    'runtime_path' => env('CRUMB_RUNTIME_PATH', base_path('packages/runtime/dist')),

    // The shipped locale sources, one <locale>.json per locale.
    'locales_path' => base_path('locales'),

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
    ],

];
