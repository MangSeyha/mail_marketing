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

    // Where builder image uploads go. "uploads" = public/uploads on this server (APP_URL/uploads/...,
    // no symlink needed). Recipients must be able to load the images, so APP_URL must be public.
    // Other options: "email_ftp" (your website over FTPS) or "s3".
    'image_disk' => env('MARKETING_IMAGE_DISK', 'uploads'),

    // Queue that campaign/automation emails are pushed to, and the queue connection it lives on.
    // "mail" (config/queue.php) has a short retry_after, so an email whose worker was killed is
    // retried after ~2 minutes instead of waiting for the long CSV-import timeout of "database".
    'mail_queue' => env('MARKETING_MAIL_QUEUE', 'mail'),
    'mail_connection' => env('MARKETING_MAIL_CONNECTION', 'mail'),

    // A message still "sending" this long after a worker claimed it was left behind by a killed
    // worker: it is put back in the queue (messages:recover-stuck, every 5 minutes).
    'stale_sending_minutes' => max(2, (int) env('MARKETING_STALE_SENDING_MINUTES', 10)),
    // After this many interrupted sends the message is marked failed (the email may already
    // have gone out each time, so it is not retried forever).
    'max_interrupted_sends' => max(1, (int) env('MARKETING_MAX_INTERRUPTED_SENDS', 3)),
    // A queued email gives up this many days after it was due. While its campaign is still
    // "sending" it is re-queued instead of failed, so a slow backlog never drops recipients.
    'message_expiry_days' => max(1, (int) env('MARKETING_MESSAGE_EXPIRY_DAYS', 7)),
    // MARKETING_QUEUE_VIA_SCHEDULER: how long each worker started by the cron job keeps running.
    // Keep it a little below the cron interval: cron every minute -> 50, every 5 minutes -> 270.
    'scheduler_worker_seconds' => max(20, (int) env('MARKETING_SCHEDULER_WORKER_SECONDS', 50)),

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
