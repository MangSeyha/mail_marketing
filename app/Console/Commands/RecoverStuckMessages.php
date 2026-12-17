<?php

namespace App\Console\Commands;

use App\Services\SendingRecovery;
use Illuminate\Console\Command;

/**
 * Scheduled every 5 minutes. Re-queues emails left in "sending" by a worker that stopped
 * mid-send and queued emails whose job disappeared, and closes campaigns that are done.
 */
class RecoverStuckMessages extends Command
{
    protected $signature = 'messages:recover-stuck {--dry-run : Only show what would be done}';

    protected $description = 'Re-queue emails stuck in "sending" or left without a queue job';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $r = SendingRecovery::recoverStuck($dry);

        $verb = $dry ? 'would be' : 'were';
        $this->line("Stuck in \"sending\": {$r['reset']} {$verb} re-queued, {$r['gave_up']} {$verb} marked failed (interrupted too often).");
        $this->line($r['orphan_check']
            ? "Queued without a job: {$r['orphans']} {$verb} re-queued."
            : 'Queued without a job: not checked (the mail queue is not a database queue).');
        $this->line("Campaigns finished: {$r['finished']}.");

        return self::SUCCESS;
    }
}
