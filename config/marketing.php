<?php

return [
    // Display name of the platform.
    'name' => env('APP_NAME', 'teamitcambodia_Marketing'),

    // Global sending throughput, all workers combined.
    // If MARKETING_SEND_RATE_PER_HOUR is set (> 0) it wins, and emails are spaced evenly
    // (e.g. 45/hour = one every 80 seconds). Use it for mailboxes with an hourly cap,
    // like Namecheap shared hosting (Stellar 50/hour, Stellar Plus 200/hour).
    'send_rate_per_hour' => (int) env('MARKETING_SEND_RATE_PER_HOUR', 0),
    'send_rate_per_minute' => (int) env('MARKETING_SEND_RATE_PER_MINUTE', 600),

    // When the mail server says "try later" (hourly limit reached, temporary error,
    // connection or login problem), all sending pauses this long; nothing is dropped.
    'provider_pause_minutes' => (int) env('MARKETING_PROVIDER_PAUSE_MINUTES', 15),

    // Shared hosting without Supervisor: let the scheduler (one cron line) run the queue worker.
    'queue_via_scheduler' => (bool) env('MARKETING_QUEUE_VIA_SCHEDULER', false),

    // Where builder image uploads go. Recipients must be able to load them, so on a local PC
    // use "email_ftp" (your website, see config/filesystems.php) or "s3". "public" works once
    // the app itself runs on a public domain (APP_URL) with `php artisan storage:link`.
    'image_disk' => env('MARKETING_IMAGE_DISK', 'public'),

    // Queue that campaign/automation emails are pushed to.
    'mail_queue' => env('MARKETING_MAIL_QUEUE', 'mail'),

    // Shared secret appended to webhook URLs (bounces / complaints).
    'webhook_secret' => env('MARKETING_WEBHOOK_SECRET'),

    // If false, /register only works while there are no users yet (first admin).
    'open_registration' => (bool) env('MARKETING_OPEN_REGISTRATION', false),

    // In production the first admin is created with `php artisan marketing:create-admin`, not
    // through /register (otherwise whoever finds a fresh install first becomes admin).
    'first_user_web_signup' => (bool) env('MARKETING_FIRST_USER_WEB_SIGNUP', env('APP_ENV', 'production') !== 'production'),

    // Contacts per chunk when building recipient lists and importing CSV.
    'chunk_size' => 500,

    // Merge tags available in subjects and content.
    'merge_tags' => [
        '{{first_name}}' => 'First name',
        '{{last_name}}' => 'Last name',
        '{{full_name}}' => 'Full name',
        '{{email}}' => 'Email address',
        '{{audience_name}}' => 'Audience name',
        '{{unsubscribe_url}}' => 'Unsubscribe link',
        '{{webview_url}}' => 'View in browser link',
    ],
];
