<?php

namespace App\Console\Commands;

use App\Jobs\SendCampaign;
use App\Models\Campaign;
use App\Models\Message;
use Illuminate\Console\Command;

class DispatchScheduledCampaigns extends Command
{
    protected $signature = 'campaigns:dispatch-scheduled';

    protected $description = 'Start sending campaigns whose scheduled time has arrived, and tidy up stuck sends';

    public function handle(): int
    {
        $due = Campaign::where('status', 'scheduled')
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now())
            ->pluck('id');

        foreach ($due as $id) {
            // Atomic transition so overlapping scheduler runs can't double-send.
            $updated = Campaign::whereKey($id)->where('status', 'scheduled')->update([
                'status' => 'sending',
                'sending_started_at' => now(),
                'sent_at' => now(),
            ]);

            if ($updated) {
                SendCampaign::dispatch($id);
                $this->info("Campaign #{$id} started.");
            }
        }

        // Messages claimed by a worker that died mid-send: mark failed rather than risk a duplicate.
        $stuck = Message::where('status', 'sending')->where('updated_at', '<', now()->subMinutes(30));
        $campaignIds = (clone $stuck)->whereNotNull('campaign_id')->distinct()->pluck('campaign_id');
        $stuck->update(['status' => 'failed', 'error' => 'Worker stopped while sending.']);

        foreach ($campaignIds as $campaignId) {
            if (! Message::where('campaign_id', $campaignId)->whereIn('status', ['queued', 'sending'])->exists()) {
                Campaign::whereKey($campaignId)->where('status', 'sending')->update(['status' => 'sent']);
            }
        }

        return self::SUCCESS;
    }
}
