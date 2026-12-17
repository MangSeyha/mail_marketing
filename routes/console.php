<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

/*
| Add ONE cron entry on the server, running EVERY MINUTE:
|   * * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
| A slower cron (e.g. every 5 minutes) delays scheduled campaigns and, with
| MARKETING_QUEUE_VIA_SCHEDULER=true, cuts sending speed to a fraction.
*/

Schedule::command('campaigns:dispatch-scheduled')->everyMinute()->withoutOverlapping();
Schedule::command('automations:run')->everyMinute()->withoutOverlapping();
Schedule::command('messages:recover-stuck')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('queue:prune-failed --hours=168')->daily();

// Remembers when the scheduler last ran, so `marketing:check-production` can tell if the cron
// job runs less often than every minute.
Schedule::call(function () {
    $runs = array_slice(array_merge(Cache::get('scheduler:runs', []), [time()]), -6);
    Cache::put('scheduler:runs', $runs, now()->addDay());
})->everyMinute()->name('scheduler-heartbeat');

/*
| Shared hosting (cPanel) has no Supervisor to keep `queue:work` running.
| With MARKETING_QUEUE_VIA_SCHEDULER=true the one cron entry above also starts two
| short-lived workers every minute:
|  - mail:    emails, on the "mail" connection (retry_after 120 s). It keeps running for the
|             whole window (no --stop-when-empty), so an email that becomes due - or is let
|             through by the rate limiter - during the minute is sent right away.
|  - default: CSV imports and building recipient lists (long jobs, retry_after 3700 s).
*/
if (config('marketing.queue_via_scheduler')) {
    $seconds = (int) config('marketing.scheduler_worker_seconds', 50);
    $mailConnection = config('marketing.mail_connection');
    $mailQueue = config('marketing.mail_queue');
    $defaultConnection = config('queue.default');

    Schedule::command("queue:work {$mailConnection} --queue={$mailQueue} --max-time={$seconds} --sleep=3 --timeout=90 --tries=3")
        ->everyMinute()
        ->withoutOverlapping(10)
        ->runInBackground();

    Schedule::command("queue:work {$defaultConnection} --queue=default --stop-when-empty --max-time={$seconds} --tries=3")
        ->everyMinute()
        ->withoutOverlapping(70)
        ->runInBackground();
}
