<?php

namespace App\Jobs\Middleware;

use App\Services\MailThrottle;

/** Puts mail jobs back on the queue (without failing them) while sending is paused. */
class WaitWhileSendingPaused
{
    public function handle(object $job, callable $next): mixed
    {
        if ($seconds = MailThrottle::pausedFor()) {
            // Small jitter so queued jobs don't all wake up in the same second.
            $job->release($seconds + random_int(0, 30));

            return null;
        }

        return $next($job);
    }
}
