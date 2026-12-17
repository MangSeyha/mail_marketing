<?php

// Merged with Laravel's default mail config. The "smtp" mailer is redefined as a whole
// (same keys as Laravel's default) to add a connection timeout.
return [
    'mailers' => [
        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME'),
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 2525),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            // Seconds to wait for the SMTP server (connect and each reply). Without it a hung
            // connection can block a worker for minutes; the job then retries.
            'timeout' => (int) env('MAIL_TIMEOUT', 30),
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],
    ],
];
