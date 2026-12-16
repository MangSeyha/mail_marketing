<?php

namespace App\Console\Commands;

use App\Models\Contact;
use App\Services\EmailTypoChecker;
use Illuminate\Console\Command;

class FindTypoEmails extends Command
{
    protected $signature = 'contacts:typos {--clean : Mark the mistyped contacts as "cleaned" so they are never emailed}';

    protected $description = 'List contacts whose email domain looks mistyped (gamil.com, icoud.com...) with the suggested fix';

    public function handle(): int
    {
        $rows = [];
        $ids = [];

        Contact::with('audience:id,name')->where('status', '!=', 'cleaned')
            ->select(['id', 'audience_id', 'email', 'status'])
            ->chunkById(1000, function ($contacts) use (&$rows, &$ids) {
                foreach ($contacts as $c) {
                    if ($suggestion = EmailTypoChecker::suggest($c->email)) {
                        $rows[] = [$c->id, $c->audience?->name, $c->email, $suggestion, $c->status];
                        $ids[] = $c->id;
                    }
                }
            });

        if (! $rows) {
            $this->info('No mistyped email domains found.');

            return self::SUCCESS;
        }

        $this->table(['ID', 'Audience', 'Email', 'Did you mean', 'Status'], $rows);

        if ($this->option('clean')) {
            Contact::whereIn('id', $ids)->get()->each->markCleaned();
            $this->info(count($ids).' contact(s) marked as cleaned. They will not be emailed.');
        } else {
            $this->line(count($rows).' found. Fix them on each contact page, or run with --clean to stop emailing them.');
        }

        return self::SUCCESS;
    }
}
