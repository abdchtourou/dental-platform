<?php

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
            // Never served over HTTP: this disk holds card secrets, exports and ID documents
            // (the signed admin routes stream them explicitly). `true` would register public
            // GET/PUT storage/{path} routes (security review M-1).
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],

        // Encrypted plaintext card codes, kept only until a batch is exported.
        // Never served over HTTP (no 'serve'), never public.
        'card_secrets' => [
            'driver' => 'local',
            'root' => storage_path('app/private/card-secrets'),
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        // Encrypted print files (CSV), deleted after the one-time download or after 15 minutes.
        'card_exports' => [
            'driver' => 'local',
            'root' => storage_path('app/private/card-exports'),
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        // Student ID documents for verification. Served only through short-lived signed links.
        'documents' => [
            'driver' => 'local',
            'root' => storage_path('app/private/documents'),
            'visibility' => 'private',
            'throw' => false,
            'report' => false,
        ],

        // Task photos shown to patients: public (served through `php artisan storage:link`)
        // but under random UUID names, re-encoded without metadata.
        'task_images' => [
            'driver' => 'local',
            'root' => storage_path('app/public/task-images'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage/task-images',
            'visibility' => 'public',
            'throw' => true,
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
