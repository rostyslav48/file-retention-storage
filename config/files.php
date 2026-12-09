<?php

return [

    // A file expires this many minutes after upload.
    'retention_minutes' => (int) env('FILES_RETENTION_MINUTES', 1440),

    // Maximum upload size in kilobytes. PHP and nginx limits (12M) must stay above it.
    'max_size_kb' => (int) env('FILES_MAX_SIZE_KB', 10240),

    // Recipient of the "file deleted" notification.
    'notify_email' => env('FILES_NOTIFY_EMAIL'),

    // Filesystem disk holding the file objects.
    'disk' => env('FILES_DISK', 's3'),

    // Lifetime of presigned download URLs.
    'presign_ttl_minutes' => (int) env('FILES_PRESIGN_TTL_MINUTES', 5),

    'rabbitmq' => [
        'host' => env('RABBITMQ_HOST', 'rabbitmq'),
        'port' => (int) env('RABBITMQ_PORT', 5672),
        'user' => env('RABBITMQ_USER', 'guest'),
        'password' => env('RABBITMQ_PASSWORD', 'guest'),
        'vhost' => env('RABBITMQ_VHOST', '/'),
        'exchange' => env('RABBITMQ_EXCHANGE', 'notifications'),
        'queue' => env('RABBITMQ_QUEUE', 'email_notifications'),
        'routing_key' => env('RABBITMQ_ROUTING_KEY', 'email.file_deleted'),
    ],

];
