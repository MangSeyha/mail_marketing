<?php

namespace App\Observers;

use App\Models\Contact;
use App\Services\AutomationEngine;

class ContactObserver
{
    public function saving(Contact $contact): void
    {
        $contact->email = mb_strtolower(trim($contact->email));

        if ($contact->isDirty('status') && $contact->status === 'subscribed') {
            $contact->subscribed_at ??= now();
            $contact->unsubscribed_at = null;
        }
    }

    public function created(Contact $contact): void
    {
        // Imported contacts don't start welcome journeys (same as most ESPs).
        if ($contact->status === 'subscribed' && $contact->source !== 'import') {
            app(AutomationEngine::class)->trigger($contact, 'subscribed');
        }
    }

    public function updated(Contact $contact): void
    {
        // Double opt-in confirmed (pending -> subscribed) or re-subscribed.
        if ($contact->wasChanged('status') && $contact->status === 'subscribed') {
            app(AutomationEngine::class)->trigger($contact, 'subscribed');
        }
    }
}
