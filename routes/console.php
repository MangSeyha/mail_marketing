<?php

use Illuminate\Support\Facades\Schedule;

/*
| Add ONE cron entry on the server:
|   * * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
*/

Schedule::command('campaigns:dispatch-scheduled')->everyMinute()->withoutOverlapping();
Schedule::command('automations:run')->everyMinute()->withoutOverlapping();
Schedule::command('queue:prune-failed --hours=168')->daily();

/*
| Shared hosting (cPanel) has no Supervisor to keep `queue:work` running.
| With MARKETING_QUEUE_VIA_SCHEDULER=true the one cron entry above also starts
| a short-lived worker every minute that processes due jobs and exits.
*/
if (config('marketing.queue_via_scheduler')) {
    Schedule::command('queue:work --queue=mail,default --stop-when-empty --max-time=50 --tries=3')
        ->everyMinute()
        ->withoutOverlapping(10)
        ->runInBackground();
}
