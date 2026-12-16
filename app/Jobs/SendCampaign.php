<?php

namespace App\Jobs;

use App\Models\Campaign;
use App\Models\Message;
use App\Services\MailThrottle;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/**
 * Builds the recipient list for a campaign (one message row per contact)
 * and queues a SendMessage job for each.
 */
class SendCampaign implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 3600;

    public int $tries = 3;

    public function __construct(public int $campaignId)
    {
    }

    public function uniqueId(): string
    {
        return (string) $this->campaignId;
    }

    public function handle(): void
    {
        $campaign = Campaign::with(['audience', 'segment'])->find($this->campaignId);
        if (! $campaign || $campaign->status !== 'sending') {
            return;
        }

        $chunk = (int) config('marketing.chunk_size', 500);
        $now = now();

        // 1) Snapshot recipients. insertOrIgnore + unique(campaign_id, contact_id) makes this idempotent.
        $campaign->recipientsQuery()
            ->select(['contacts.id', 'contacts.email'])
            ->chunkById($chunk, function ($contacts) use ($campaign, $now) {
                Message::insertOrIgnore($contacts->map(fn ($c) => [
                    'uuid' => (string) Str::uuid(),
                    'campaign_id' => $campaign->id,
                    'contact_id' => $c->id,
                    'email' => $c->email,
                    'status' => 'queued',
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all());
            }, 'contacts.id', 'id');

        $total = Message::where('campaign_id', $campaign->id)->count();
        $campaign->forceFill(['recipients_count' => $total])->save();

        if ($total === 0) {
            $campaign->forceFill(['status' => 'sent'])->save();

            return;
        }

        // 2) Queue one job per recipient. Under an hourly limit the jobs are spaced out
        //    (e.g. 45/hour = one every 80 s); the global rate limiter in SendMessage still applies.
        $spacing = MailThrottle::secondsBetween();
        $i = 0;
        Message::where('campaign_id', $campaign->id)
            ->where('status', 'queued')
            ->select('id')
            ->chunkById($chunk, function ($messages) use ($spacing, &$i) {
                foreach ($messages as $message) {
                    SendMessage::dispatch($message->id)
                        ->onQueue(config('marketing.mail_queue'))
                        ->delay($spacing ? now()->addSeconds($i++ * $spacing) : null);
                }
            });
    }
}
