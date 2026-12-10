<?php

/*
| Bounds on every call to S3/MinIO, so a hung storage cannot hold a PHP worker for
| as long as it stalls. Guzzle (used by the AWS SDK) applies them per attempt:
| - connect_timeout: seconds to open the TCP connection.
| - timeout: seconds for the whole request through cURL. That covers upload,
|   delete and the preview too: with `stream_reads` off (Laravel's default) the
|   preview fetches the whole object before its response starts, so a stall
|   mid-object ends in a clean 503, never in a cut-off body.
| - read_timeout: the longest pause between two reads. Used only by streamed
|   reads (`stream_reads` on), so it is set for safety, not relied upon.
| A 10 MB object (the upload limit) moves in well under a second on the Docker
| network, so 20 s leaves wide headroom while still failing fast.
| cURL's `timeout` already includes the time to connect, so one attempt takes at
| most `timeout`, and retries multiply that: the worst case is about
| max_attempts x timeout = 2 x 20 = 40 s with the defaults, under nginx's 60 s,
| so the user sees the app's own error instead of a gateway timeout. The SDK's
| own default is 3 attempts. For a remote S3 over a slow link, raise AWS_TIMEOUT
| (a 10 MB object must fit in it) and keep attempts x timeout under nginx's 60 s.
| Presigned download URLs are signed locally and never contact storage.
*/
$s3Http = [
    'connect_timeout' => (float) env('AWS_CONNECT_TIMEOUT', 5),
    'timeout' => (float) env('AWS_TIMEOUT', 20),
    'read_timeout' => (float) env('AWS_TIMEOUT', 20),
];
$s3Retries = [
    'mode' => 'standard',
    'max_attempts' => (int) env('AWS_MAX_ATTEMPTS', 2),
];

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

        // Used by the application itself (inside the Docker network).
        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
            'bucket' => env('AWS_BUCKET'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => (bool) env('AWS_USE_PATH_STYLE_ENDPOINT', true),
            'http' => $s3Http,
            'retries' => $s3Retries,
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        // Same bucket, but signed against the browser-reachable host.
        // Use only for temporaryUrl(); it cannot be reached from the containers.
        's3_public' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
            'bucket' => env('AWS_BUCKET'),
            'endpoint' => env('AWS_PUBLIC_ENDPOINT', env('AWS_ENDPOINT')),
            'use_path_style_endpoint' => (bool) env('AWS_USE_PATH_STYLE_ENDPOINT', true),
            'http' => $s3Http,
            'retries' => $s3Retries,
            'visibility' => 'private',
            'throw' => true,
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
