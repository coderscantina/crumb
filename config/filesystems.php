<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        // Published banners on a shared host: public/crumb, served by the web
        // server itself with the headers in public/crumb/.htaccess. Hosted
        // installs point CRUMB_PUBLISH_DISK at an S3 disk instead.
        'crumb' => [
            'driver' => 'local',
            'root' => env('CRUMB_PUBLISH_ROOT', public_path('crumb')),
            'visibility' => 'public',
            'throw' => true,
            'report' => false,
        ],

        // Published banners on hosted crumb: a private bucket behind
        // CloudFront (docs/publishing.md, docs/hosted.md). Every object is
        // written with its Content-Type and Cache-Control, so S3 serves the
        // cache headers itself. The bucket owner enforces ownership and
        // CloudFront reads through origin access control, so objects carry
        // the private canned ACL, never public-read. Credentials come from
        // the SDK's default chain: the ECS task role, or AWS_ACCESS_KEY_ID.
        'crumb-s3' => [
            'driver' => 's3',
            'region' => env('CRUMB_S3_REGION', env('AWS_DEFAULT_REGION', 'eu-west-1')),
            'bucket' => env('CRUMB_S3_BUCKET'),
            // A key prefix, so one host can serve the bucket under a path:
            // hosted crumb sets crumb, and CloudFront sends /crumb/* here.
            'root' => env('CRUMB_S3_ROOT', ''),
            // An S3-compatible store instead of AWS, such as R2 or MinIO.
            'endpoint' => env('CRUMB_S3_ENDPOINT'),
            'use_path_style_endpoint' => (bool) env('CRUMB_S3_PATH_STYLE', false),
            'options' => ['ACL' => 'private'],
            'throw' => true,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
