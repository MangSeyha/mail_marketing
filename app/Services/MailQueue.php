<?php

namespace App\Services;

use App\Jobs\SendMessage;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Putting emails on the mail queue, and seeing which emails already have a job waiting there. */
class MailQueue
{
    /**
     * Queue a SendMessage job per message id. Under an hourly limit the jobs are spaced out
     * (e.g. 45/hour = one every 80 s) so they don't all compete for the rate limiter at once.
     *
     * @param  iterable<int>  $messageIds
     */
    public static function dispatch(iterable $messageIds, int $startIndex = 0): int
    {
        $spacing = MailThrottle::secondsBetween();
        $i = $startIndex;
        $count = 0;

        foreach ($messageIds as $id) {
            $pending = SendMessage::dispatch((int) $id);
            if ($spacing && $i > 0) {
                $pending->delay(now()->addSeconds($i * $spacing));
            }
            $i++;
            $count++;
        }

        return $count;
    }

    /**
     * Ids of messages that have a SendMessage job in the database queue (waiting, delayed,
     * released or running). Null when the mail queue is not a database queue (can't look inside).
     *
     * @return array<int, true>|null
     */
    public static function pendingMessageIds(): ?array
    {
        $name = (string) config('marketing.mail_connection');
        $connection = config("queue.connections.{$name}");
        if (($connection['driver'] ?? null) !== 'database') {
            return null;
        }

        $ids = [];
        try {
            DB::connection($connection['connection'] ?? null)
                ->table($connection['table'] ?? 'jobs')
                ->where('payload', 'like', '%SendMessage%')
                ->orderBy('id')
                ->select(['id', 'payload'])
                ->chunkById(500, function ($jobs) use (&$ids) {
                    foreach ($jobs as $job) {
                        $command = json_decode((string) $job->payload, true)['data']['command'] ?? '';
                        if (is_string($command) && preg_match('/s:9:"messageId";i:(\d+);/', $command, $m)) {
                            $ids[(int) $m[1]] = true;
                        }
                    }
                });
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        return $ids;
    }
}
