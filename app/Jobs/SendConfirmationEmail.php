<?php

namespace App\Jobs;

use App\Jobs\Middleware\WaitWhileSendingPaused;
use App\Models\Contact;
use App\Services\EmailSender;
use App\Services\MailThrottle;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Queue\SerializesModels;

/** Double opt-in confirmation email. */
class SendConfirmationEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $maxExceptions = 3;

    /** A hung SMTP connection can't block the worker (see SendMessage::$timeout). */
    public int $timeout = 60;

    public function __construct(public int $contactId)
    {
        $this->onConnection(config('marketing.mail_connection'));
        $this->onQueue(config('marketing.mail_queue'));
    }

    /** Same global send rate and provider pause as campaign emails (they share the mailbox limit). */
    public function middleware(): array
    {
        return [new WaitWhileSendingPaused, new RateLimited('outgoing-mail')];
    }

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addDays(2);
    }

    public function handle(EmailSender $sender): void
    {
        $contact = Contact::with('audience')->find($this->contactId);
        if (! $contact || $contact->status !== 'pending' || ! $contact->confirm_token) {
            return;
        }

        $audience = $contact->audience;
        $url = route('public.confirm', $contact->confirm_token);
        $html = view('emails.confirm', compact('contact', 'audience', 'url'))->render();

        try {
            $sender->send(
                toEmail: $contact->email,
                toName: $contact->full_name ?: null,
                fromEmail: $audience->from_email,
                fromName: $audience->from_name,
                replyTo: $audience->reply_to,
                subject: 'Please confirm your subscription to '.$audience->name,
                html: $html,
                text: "Please confirm your subscription to {$audience->name}:\n\n{$url}\n\nIf you didn't request this, ignore this email.",
            );
        } catch (\Throwable $e) {
            if (MailThrottle::isTemporary($e)) {
                $this->release(MailThrottle::pause($e->getMessage()));

                return;
            }

            throw $e;
        }
    }
}
