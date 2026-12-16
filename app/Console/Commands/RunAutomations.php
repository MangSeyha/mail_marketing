<?php

namespace App\Console\Commands;

use App\Jobs\ProcessAutomationRun;
use App\Models\AutomationRun;
use Illuminate\Console\Command;

class RunAutomations extends Command
{
    protected $signature = 'automations:run {--sync : Process runs in this process instead of queueing}';

    protected $description = 'Advance automation runs whose wait time has passed';

    public function handle(): int
    {
        $count = 0;

        AutomationRun::where('status', 'active')
            ->whereNotNull('next_run_at')
            ->where('next_run_at', '<=', now())
            ->whereHas('automation', fn ($q) => $q->where('status', 'active'))
            ->select('id')
            ->chunkById(500, function ($runs) use (&$count) {
                foreach ($runs as $run) {
                    $this->option('sync')
                        ? ProcessAutomationRun::dispatchSync($run->id)
                        : ProcessAutomationRun::dispatch($run->id);
                    $count++;
                }
            });

        $this->info("{$count} automation run(s) dispatched.");

        return self::SUCCESS;
    }
}
