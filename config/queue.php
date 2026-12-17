<?php

// Merged with Laravel's default queue connections (sync, database, redis, ...).
return [
    'connections' => [
        // Campaign / automation / confirmation emails. Same jobs table as "database", but a short
        // retry_after: one email takes seconds, so a job whose worker died is picked up again after
        // ~2 minutes. Must stay above SendMessage::$timeout (60 s). Long jobs (CSV import, building a
        // campaign's recipient list: up to 1 hour) stay on "database" (DB_QUEUE_RETRY_AFTER=3700).
        'mail' => [
            'driver' => 'database',
            'connection' => env('DB_QUEUE_CONNECTION'),
            'table' => env('DB_QUEUE_TABLE', 'jobs'),
            'queue' => env('MARKETING_MAIL_QUEUE', 'mail'),
            'retry_after' => (int) env('MAIL_QUEUE_RETRY_AFTER', 120),
            'after_commit' => false,
        ],
    ],
];
