<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\Message;
use Illuminate\Support\Facades\DB;

/**
 * Puts emails that fell through the cracks back on the queue:
 *  - "sending" rows left behind by a worker that was killed mid-send,
 *  - "queued" rows whose queue job disappeared (failed without updating the row),
 *  - and, on request, the failed emails of a campaign.
 */
class SendingRecovery
{
    /** Queued emails younger than this are left alone: their job may still be being queued. */
    private const ORPHAN_GRACE_MINUTES = 30;

    /**
     * Automatic recovery (scheduled every 5 minutes).
     *
     * @return array{reset:int, gave_up:int, orphans:int, finished:int, orphan_check:bool}
     */
    public static function recoverStuck(bool $dryRun = false): array
    {
        $result = ['reset' => 0, 'gave_up' => 0, 'orphans' => 0, 'finished' => 0, 'orphan_check' => true];
        $toQueue = [];

        // 1) Stuck in "sending".
        Message::query()->stuckSending()->orderBy('id')
            ->select(['id', 'campaign_id', 'claimed_at', 'updated_at', 'interrupted_count'])
            ->each(function (Message $m) use ($dryRun, &$result, &$toQueue) {
                $interruptions = $m->interrupted_count + 1;
                $giveUp = Message::interruptedTooOften($interruptions);
                $giveUp ? $result['gave_up']++ : $result['reset']++;
                if ($dryRun) {
                    return;
                }

                // Only touch the row if nobody claimed it in the meantime (same timestamp as read).
                $query = Message::whereKey($m->id)->where('status', 'sending');
                $m->claimed_at ? $query->where('claimed_at', $m->claimed_at) : $query->whereNull('claimed_at')->where('updated_at', $m->updated_at);

                $updated = $query->update($giveUp
                    ? ['status' => 'failed', 'claimed_at' => null, 'interrupted_count' => $interruptions, 'error' => Message::interruptedError($interruptions)]
                    : ['status' => 'queued', 'claimed_at' => null, 'interrupted_count' => $interruptions, 'error' => 'Sending was interrupted; retried automatically.']);

                if ($updated === 1 && ! $giveUp) {
                    $toQueue[] = $m->id;
                }
            });

        // 2) Queued, but no job is waiting for it any more.
        $pending = MailQueue::pendingMessageIds();
        if ($pending === null) {
            $result['orphan_check'] = false;
        } else {
            $orphans = static::queuedWithoutJob($pending, Message::query()
                ->where(fn ($q) => $q
                    ->whereHas('campaign', fn ($c) => $c->where('status', 'sending'))
                    ->orWhere(fn ($q) => $q->whereNull('campaign_id')->whereNotNull('automation_step_id'))),
                self::ORPHAN_GRACE_MINUTES);
            $orphans = array_values(array_diff($orphans, $toQueue));
            $result['orphans'] = count($orphans);
            $toQueue = array_merge($toQueue, $orphans);
        }

        if (! $dryRun && $toQueue) {
            MailQueue::dispatch($toQueue);
        }

        // 3) Campaigns still "sending" although every email is done.
        Campaign::where('status', 'sending')
            ->where('sending_started_at', '<', now()->subMinutes(self::ORPHAN_GRACE_MINUTES))
            ->get(['id', 'recipients_count'])
            ->each(function (Campaign $c) use ($dryRun, &$result) {
                $total = Message::where('campaign_id', $c->id)->count();
                $open = Message::where('campaign_id', $c->id)->whereIn('status', ['queued', 'sending'])->exists();
                if ($total > 0 && $total === (int) $c->recipients_count && ! $open) {
                    $result['finished']++;
                    if (! $dryRun) {
                        Campaign::whereKey($c->id)->where('status', 'sending')->update(['status' => 'sent']);
                    }
                }
            });

        return $result;
    }

    /**
     * What "Retry failed / unsent" would do for a campaign.
     *
     * @return array{failed:int, stuck:int, orphans:int, total:int}
     */
    public static function retryableCounts(Campaign $campaign): array
    {
        return static::retryCampaign($campaign, dryRun: true);
    }

    /**
     * Re-queue a campaign's failed emails (contacts still subscribed), emails stuck in
     * "sending" and queued emails without a job. The campaign goes back to "sending".
     *
     * @return array{failed:int, stuck:int, orphans:int, total:int}
     */
    public static function retryCampaign(Campaign $campaign, bool $dryRun = false): array
    {
        $failed = Message::where('campaign_id', $campaign->id)
            ->where('status', 'failed')
            ->whereHas('contact', fn ($q) => $q->where('status', 'subscribed'))
            ->pluck('id')->all();

        $stuck = Message::where('campaign_id', $campaign->id)->stuckSending()->pluck('id')->all();

        $pending = MailQueue::pendingMessageIds();
        $orphans = $pending === null ? [] : static::queuedWithoutJob($pending, Message::where('campaign_id', $campaign->id), 5);

        $counts = ['failed' => count($failed), 'stuck' => count($stuck), 'orphans' => count($orphans)];
        $counts['total'] = array_sum($counts);

        if ($dryRun || $counts['total'] === 0 || ! in_array($campaign->status, ['sending', 'sent'], true)) {
            return $counts;
        }

        DB::transaction(function () use ($campaign, $failed, $stuck) {
            $reset = ['status' => 'queued', 'claimed_at' => null, 'interrupted_count' => 0, 'error' => null];
            if ($failed) {
                Message::whereIn('id', $failed)->where('status', 'failed')->update($reset);
            }
            if ($stuck) {
                Message::whereIn('id', $stuck)->where('status', 'sending')->update($reset);
            }
            Campaign::whereKey($campaign->id)->update(['status' => 'sending']);
        });

        MailQueue::dispatch(array_merge($failed, $stuck, $orphans));
        $campaign->refresh();

        return $counts;
    }

    /**
     * @param  array<int, true>  $pending  message ids that have a job in the queue
     * @return list<int>
     */
    private static function queuedWithoutJob(array $pending, $query, int $graceMinutes): array
    {
        return $query->where('status', 'queued')
            ->where('updated_at', '<', now()->subMinutes($graceMinutes))
            ->pluck('id')
            ->reject(fn ($id) => isset($pending[$id]))
            ->values()->all();
    }
}
