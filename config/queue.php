<?php

return [

    'default' => env('QUEUE_CONNECTION', 'l6-database'),

    'connections' => [

        // Queue DB dediee L6 : tables l6_jobs / l6_failed_jobs / l6_job_batches.
        'l6-database' => [
            'driver' => 'database',
            'connection' => env('DB_CONNECTION', 'mysql'),
            'table' => 'l6_jobs',
            'queue' => 'l6-default',
            'retry_after' => 300, // analyses lourdes (images/CSV) : timeout long
            'after_commit' => false,
        ],

        // Queue CPU isolee : analyses images/videos separees des
        // synchronisations API (master prompt §10.3).
        'l6-cpu' => [
            'driver' => 'database',
            'connection' => env('DB_CONNECTION', 'mysql'),
            'table' => 'l6_jobs',
            'queue' => 'l6-cpu',
            'retry_after' => 900,
            'after_commit' => false,
        ],

        'sync' => [
            'driver' => 'sync',
        ],
    ],

    'batching' => [
        'database' => env('DB_CONNECTION', 'mysql'),
        'table' => 'l6_job_batches',
    ],

    'failed' => [
        'driver' => env('QUEUE_FAILED_DRIVER', 'database-uuids'),
        'database' => env('DB_CONNECTION', 'mysql'),
        'table' => 'l6_failed_jobs',
    ],

];
