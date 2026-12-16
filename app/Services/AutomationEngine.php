<?php

namespace App\Services;

use App\Jobs\ProcessAutomationRun;
use App\Jobs\SendMessage;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\AutomationStep;
use App\Models\Contact;
use App\Models\Message;
use Illuminate\Support\Facades\Log;

/**
 * Customer-journey engine.
 *
 * A run walks a contact through an automation's ordered steps. "wait" steps
 * park the run until next_run_at; the scheduler (automations:run) and the
 * ProcessAutomationRun job pick it back up.
 */
class AutomationEngine
{
    private const MAX_STEPS_PER_TICK = 50;

    /** Fire a trigger for a contact: enroll into every matching active automation. */
    public function trigger(Contact $contact, string $trigger, ?int $tagId = null): void
    {
        $automations = Automation::query()
            ->where('audience_id', $contact->audience_id)
            ->where('status', 'active')
            ->where('trigger', $trigger)
            ->when($trigger === 'tag_added', fn ($q) => $q->where('trigger_tag_id', $tagId))
            ->get();

        foreach ($automations as $automation) {
            $this->enroll($automation, $contact);
        }
    }

    public function enroll(Automation $automation, Contact $contact, bool $dispatch = true): ?AutomationRun
    {
        if (! $contact->isSubscribed() || (int) $contact->audience_id !== (int) $automation->audience_id) {
            return null;
        }

        $existing = AutomationRun::where('automation_id', $automation->id)
            ->where('contact_id', $contact->id)
            ->latest('id')
            ->first();

        if ($existing && ($existing->status === 'active' || ! $automation->allow_reentry)) {
            return null;
        }

        $run = AutomationRun::create([
            'automation_id' => $automation->id,
            'contact_id' => $contact->id,
            'position' => 0,
            'status' => 'active',
            'next_run_at' => now(),
        ]);

        if ($dispatch) {
            ProcessAutomationRun::dispatch($run->id);
        }

        return $run;
    }

    /**
     * Atomically claim a due run so two workers never process it twice.
     */
    public function claimAndProcess(int $runId): void
    {
        $claimed = AutomationRun::whereKey($runId)
            ->where('status', 'active')
            ->whereNotNull('next_run_at')
            ->where('next_run_at', '<=', now())
            ->update(['next_run_at' => null]);

        if ($claimed !== 1) {
            return;
        }

        $run = AutomationRun::with(['automation.steps', 'contact'])->find($runId);
        if ($run) {
            $this->process($run);
        }
    }

    public function process(AutomationRun $run): void
    {
        $automation = $run->automation;
        $contact = $run->contact;

        if (! $automation || ! $contact) {
            $run->update(['status' => 'exited', 'completed_at' => now()]);

            return;
        }

        // Paused automations keep their runs parked; try again later.
        if ($automation->status !== 'active') {
            $run->update(['next_run_at' => now()->addMinutes(15)]);

            return;
        }

        $steps = $automation->steps->values();

        for ($i = 0; $i < self::MAX_STEPS_PER_TICK; $i++) {
            $contact->refresh();
            if (! $contact->isSubscribed()) {
                $run->update(['status' => 'exited', 'completed_at' => now()]);

                return;
            }

            /** @var AutomationStep|null $step */
            $step = $steps->get($run->position);
            if (! $step) {
                $run->update(['status' => 'completed', 'completed_at' => now(), 'next_run_at' => null]);

                return;
            }

            try {
                $continue = $this->runStep($run, $step, $contact);
            } catch (\Throwable $e) {
                Log::error('Automation step failed', ['run' => $run->id, 'step' => $step->id, 'error' => $e->getMessage()]);
                $run->update(['next_run_at' => now()->addMinutes(10)]); // retry later

                return;
            }

            if ($continue === false) {
                return; // waiting or exited
            }
        }

        // Safety valve: let the scheduler continue on next tick.
        $run->update(['next_run_at' => now()]);
    }

    /** @return bool true = advance to next step immediately */
    protected function runStep(AutomationRun $run, AutomationStep $step, Contact $contact): bool
    {
        switch ($step->type) {
            case 'email':
                if ($step->html && $step->subject) {
                    $message = Message::create([
                        'automation_step_id' => $step->id,
                        'contact_id' => $contact->id,
                        'email' => $contact->email,
                        'status' => 'queued',
                    ]);
                    SendMessage::dispatch($message->id)->onQueue(config('marketing.mail_queue'));
                    $run->last_message_id = $message->id;
                }
                $run->position++;
                $run->save();

                return true;

            case 'wait':
                $run->position++;
                $run->next_run_at = now()->addSeconds($step->waitSeconds());
                $run->save();

                return false;

            case 'add_tag':
                if ($tagId = (int) $step->cfg('tag_id')) {
                    // addTags may trigger other automations (tag_added) – intended.
                    $contact->addTags([$tagId]);
                }
                $run->position++;
                $run->save();

                return true;

            case 'remove_tag':
                if ($tagId = (int) $step->cfg('tag_id')) {
                    $contact->removeTags([$tagId]);
                }
                $run->position++;
                $run->save();

                return true;

            case 'condition':
                if (! $this->conditionPasses($run, $step, $contact)) {
                    $run->update(['status' => 'exited', 'completed_at' => now(), 'next_run_at' => null]);

                    return false;
                }
                $run->position++;
                $run->save();

                return true;
        }

        $run->position++;
        $run->save();

        return true;
    }

    protected function conditionPasses(AutomationRun $run, AutomationStep $step, Contact $contact): bool
    {
        $last = $run->last_message_id ? Message::find($run->last_message_id) : null;
        $tagId = (int) $step->cfg('tag_id');

        return match ($step->cfg('rule')) {
            'opened_previous' => (bool) $last?->opened_at,
            'not_opened_previous' => ! $last?->opened_at,
            'clicked_previous' => (bool) $last?->clicked_at,
            'not_clicked_previous' => ! $last?->clicked_at,
            'has_tag' => $contact->tags()->where('tags.id', $tagId)->exists(),
            'not_has_tag' => ! $contact->tags()->where('tags.id', $tagId)->exists(),
            default => true,
        };
    }
}
