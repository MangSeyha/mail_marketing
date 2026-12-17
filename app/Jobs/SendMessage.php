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
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** Sends one email (campaign or automation) to one contact. */
class SendMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Real errors (bad address, server rejects the email) allowed before the message is marked failed. */
    public int $maxExceptions = 3;

    /**
     * One email takes a few seconds. A hung SMTP connection is cut after this (needs the pcntl
     * extension; MAIL_TIMEOUT in config/mail.php also limits each SMTP wait). Must stay below
     * the mail connection's retry_after (120 s).
     */
    public int $timeout = 60;

    public function __construct(public int $messageId)
    {
        $this->onConnection(config('marketing.mail_connection'));
        $this->onQueue(config('marketing.mail_queue'));
    }

    public function middleware(): array
    {
        return [new WaitWhileSendingPaused, new RateLimited('outgoing-mail')];
    }

    /**
     * Keep retrying (rate-limit waits, provider pauses) for MARKETING_MESSAGE_EXPIRY_DAYS after
     * the job is due. Counted from the dispatch delay, because campaign sends are spread out over
     * hours. When that runs out while the campaign is still sending, failed() re-queues the email.
     */
    public function retryUntil(): DateTimeInterface
    {
        $delay = $this->delay;
        $due = match (true) {
            $delay instanceof DateTimeInterface => Carbon::instance($delay),
            $delay instanceof DateInterval => now()->add($delay),
            default => now()->addSeconds((int) $delay),
        };

        return $due->addDays((int) config('marketing.message_expiry_days', 7));
    }

    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function handle(MessageComposer $composer, EmailSender $sender): void
    {
        if (! $this->claim()) {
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

            $message->forceFill(['status' => 'sent', 'sent_at' => now(), 'error' => null, 'claimed_at' => null])->save();
        } catch (Throwable $e) {
            // Put it back so a retry can claim it again.
            $message->forceFill(['status' => 'queued', 'claimed_at' => null, 'error' => Str::limit($e->getMessage(), 1000)])->save();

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

    /**
     * Atomically take the message so it is never sent twice by two workers. A message left in
     * "sending" by a worker that was killed (stale) can be taken over; one that is still fresh
     * may really be in progress elsewhere, so this job looks again once it would be stale.
     */
    private function claim(): bool
    {
        $claimed = Message::whereKey($this->messageId)->where('status', 'queued')
            ->update(['status' => 'sending', 'claimed_at' => now()]);
        if ($claimed === 1) {
            return true;
        }

        $current = Message::query()->select(['id', 'status', 'claimed_at', 'updated_at', 'interrupted_count'])->find($this->messageId);
        if (! $current || $current->status !== 'sending') {
            return false; // already sent, failed or deleted
        }

        $staleAfter = (int) config('marketing.stale_sending_minutes', 10) * 60;
        $since = $current->claimed_at ?? $current->updated_at;
        $age = $since ? (int) $since->diffInSeconds(now(), true) : PHP_INT_MAX;

        if ($age < $staleAfter) {
            $this->release($staleAfter - $age + random_int(5, 30));

            return false;
        }

        if (Message::interruptedTooOften($current->interrupted_count + 1)) {
            $current->forceFill([
                'status' => 'failed',
                'claimed_at' => null,
                'interrupted_count' => $current->interrupted_count + 1,
                'error' => Message::interruptedError($current->interrupted_count + 1),
            ])->save();
            $this->finishCampaign(Message::whereKey($this->messageId)->value('campaign_id'));

            return false;
        }

        // Take over the stale row. Matching the exact timestamp it had makes sure only one job
        // (or the recovery command) wins when several notice it at the same time.
        $query = Message::whereKey($this->messageId)->where('status', 'sending');
        $current->claimed_at
            ? $query->where('claimed_at', $current->claimed_at)
            : $query->whereNull('claimed_at')->where('updated_at', $current->updated_at);

        return $query->update(['claimed_at' => now(), 'interrupted_count' => DB::raw('interrupted_count + 1')]) === 1;
    }

    public function failed(?Throwable $e): void
    {
        $message = Message::with('campaign')->find($this->messageId);
        if (! $message || ! in_array($message->status, ['queued', 'sending'], true)) {
            return;
        }

        // Ran out of waiting time (slow backlog, long pause) - not a delivery problem. While the
        // campaign is still sending, keep the recipient: put the email back in the queue.
        if ($e instanceof MaxAttemptsExceededException && $message->campaign?->status === 'sending') {
            $message->forceFill(['status' => 'queued', 'claimed_at' => null, 'error' => 'Still waiting to be sent (re-queued after a long wait).'])->save();
            static::dispatch($message->id)->delay(now()->addMinutes(5));

            return;
        }

        $message->forceFill(['status' => 'failed', 'claimed_at' => null, 'error' => Str::limit((string) $e?->getMessage(), 1000)])->save();
        $this->finishCampaign($message->campaign_id);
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
