<?php

namespace App\Jobs;

use App\Jobs\Middleware\WaitWhileSendingPaused;
use App\Models\Campaign;
use App\Models\Message;
use App\Services\EmailSender;
use App\Services\MailThrottle;
use App\Services\MessageComposer;
use DateInterval;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

/** Sends one email (campaign or automation) to one contact. */
class SendMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Real errors (bad address, server rejects the email) allowed before the message is marked failed. */
    public int $maxExceptions = 3;

    public function __construct(public int $messageId)
    {
    }

    public function middleware(): array
    {
        return [new WaitWhileSendingPaused, new RateLimited('outgoing-mail')];
    }

    /**
     * Keep retrying (rate-limit waits, provider pauses) for 2 days after the job is due.
     * Counted from the dispatch delay, because campaign sends are spread out over hours.
     */
    public function retryUntil(): DateTimeInterface
    {
        $delay = $this->delay;
        $due = match (true) {
            $delay instanceof DateTimeInterface => Carbon::instance($delay),
            $delay instanceof DateInterval => now()->add($delay),
            default => now()->addSeconds((int) $delay),
        };

        return $due->addDays(2);
    }

    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function handle(MessageComposer $composer, EmailSender $sender): void
    {
        // Claim the message atomically so it can never be sent twice.
        $claimed = Message::whereKey($this->messageId)->where('status', 'queued')->update(['status' => 'sending']);
        if ($claimed !== 1) {
            return;
        }

        $message = Message::with(['contact.audience', 'campaign.audience', 'automationStep.automation'])->find($this->messageId);
        $contact = $message?->contact;

        if ($message?->campaign?->status === 'cancelled') {
            $message->forceFill(['status' => 'failed', 'error' => 'Campaign cancelled.'])->save();

            return;
        }

        if (! $message || ! $contact || ! $contact->isSubscribed()) {
            $message?->forceFill(['status' => 'failed', 'error' => 'Contact is no longer subscribed.'])->save();
            $this->finishCampaign($message?->campaign_id);

            return;
        }

        try {
            [$subject, $html] = $composer->sourceFor($message);
            $campaign = $message->campaign;
            $audience = $contact->audience;

            $email = $composer->compose(
                $message,
                $subject,
                $html,
                $campaign ? $campaign->track_opens : true,
                $campaign ? $campaign->track_clicks : true,
            );

            $sender->send(
                toEmail: $contact->email,
                toName: $contact->full_name ?: null,
                fromEmail: $campaign ? $campaign->fromEmail() : $audience->from_email,
                fromName: $campaign ? $campaign->fromName() : $audience->from_name,
                replyTo: $campaign ? $campaign->replyTo() : $audience->reply_to,
                subject: $email['subject'],
                html: $email['html'],
                text: $email['text'],
                unsubscribeUrl: $email['unsubscribe_url'],
                messageUuid: $message->uuid,
            );

            $message->forceFill(['status' => 'sent', 'sent_at' => now(), 'error' => null])->save();
        } catch (Throwable $e) {
            // Put it back so a retry can claim it again.
            $message->forceFill(['status' => 'queued', 'error' => Str::limit($e->getMessage(), 1000)])->save();

            if (MailThrottle::isTemporary($e)) {
                // Hourly limit reached / temporary error / can't log in: pause all sending and
                // retry later. This is not counted as a failure, so the email is not dropped.
                $this->release(MailThrottle::pause($e->getMessage()));

                return;
            }

            throw $e;
        }

        $this->finishCampaign($message->campaign_id);
    }

    public function failed(?Throwable $e): void
    {
        $message = Message::find($this->messageId);
        if ($message && in_array($message->status, ['queued', 'sending'], true)) {
            $message->forceFill(['status' => 'failed', 'error' => Str::limit((string) $e?->getMessage(), 1000)])->save();
            $this->finishCampaign($message->campaign_id);
        }
    }

    private function finishCampaign(?int $campaignId): void
    {
        if (! $campaignId) {
            return;
        }

        $pending = Message::where('campaign_id', $campaignId)->whereIn('status', ['queued', 'sending'])->exists();
        if (! $pending) {
            Campaign::whereKey($campaignId)->where('status', 'sending')->update(['status' => 'sent']);
        }
    }
}
