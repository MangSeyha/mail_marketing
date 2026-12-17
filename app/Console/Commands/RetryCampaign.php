<?php

namespace App\Console\Commands;

use App\Models\Campaign;
use App\Services\SendingRecovery;
use Illuminate\Console\Command;

/** Same as the "Retry failed / unsent" button on the campaign report. */
class RetryCampaign extends Command
{
    protected $signature = 'campaigns:retry {campaign : Campaign id} {--dry-run : Only show what would be re-queued}';

    protected $description = 'Re-queue the failed and unsent emails of a campaign';

    public function handle(): int
    {
        $campaign = Campaign::find((int) $this->argument('campaign'));
        if (! $campaign) {
            $this->error('Campaign not found.');

            return self::FAILURE;
        }
        if (! in_array($campaign->status, ['sending', 'sent'], true)) {
            $this->error("Campaign \"{$campaign->name}\" is {$campaign->status}; only sending or sent campaigns can be retried.");

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $c = SendingRecovery::retryCampaign($campaign, $dry);

        $this->line("Campaign #{$campaign->id} \"{$campaign->name}\":");
        $this->line("  failed (contact still subscribed): {$c['failed']}");
        $this->line("  stuck in \"sending\":               {$c['stuck']}");
        $this->line("  queued without a job:              {$c['orphans']}");
        $this->info($dry
            ? "Dry run: {$c['total']} email(s) would be re-queued."
            : "{$c['total']} email(s) re-queued. Campaign status: {$campaign->status}.");

        return self::SUCCESS;
    }
}
