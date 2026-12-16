<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Bounce & complaint feedback from email service providers.
 *
 * URL to configure at your ESP:  https://your-app/webhooks/{provider}/{MARKETING_WEBHOOK_SECRET}
 * provider = ses | sendgrid | mailgun | postmark | generic
 * generic payload: {"events":[{"type":"bounce|complaint","email":"x@y.com","message_id":"<uuid>","reason":"..."}]}
 */
class WebhookController extends Controller
{
    public function __invoke(Request $request, string $provider, string $secret)
    {
        $expected = (string) config('marketing.webhook_secret');
        // A missing, short or still-default secret means webhooks are switched off: otherwise anyone
        // who read the README could mark your contacts as bounced/complained.
        $weak = strlen($expected) < 24 || str_starts_with($expected, 'change-me');
        abort_if($weak || ! hash_equals($expected, $secret), 403);

        $payload = json_decode($request->getContent(), true) ?? $request->all();

        $events = match ($provider) {
            'ses' => $this->ses($payload),
            'sendgrid' => $this->sendgrid($payload),
            'mailgun' => $this->mailgun($payload),
            'postmark' => $this->postmark($payload),
            default => $payload['events'] ?? [],
        };

        foreach ($events as $event) {
            $this->apply($event);
        }

        return response()->json(['processed' => count($events)]);
    }

    /** @param array{type:string,email?:string,message_id?:string,reason?:string} $event */
    private function apply(array $event): void
    {
        $email = mb_strtolower(trim((string) ($event['email'] ?? '')));
        $type = $event['type'] ?? '';

        $message = null;
        if (! empty($event['message_id'])) {
            $message = Message::with('contact')->where('uuid', $event['message_id'])->first();
        }
        if (! $message && $email) {
            $message = Message::with('contact')->where('email', $email)->whereNotNull('sent_at')->latest('sent_at')->first();
        }

        if ($type === 'bounce') {
            $message?->recordBounce($event['reason'] ?? null);
            // A hard bounce means the address is bad in every audience.
            if ($email) {
                Contact::where('email', $email)->where('status', '!=', 'cleaned')->get()->each->markCleaned();
            }
        } elseif ($type === 'complaint') {
            $message?->recordComplaint();
            if ($email) {
                Contact::where('email', $email)->where('status', 'subscribed')->get()->each->unsubscribe();
            }
        }
    }

    private function ses(array $payload): array
    {
        // SNS subscription handshake.
        if (($payload['Type'] ?? null) === 'SubscriptionConfirmation') {
            $url = (string) ($payload['SubscribeURL'] ?? '');
            $host = (string) parse_url($url, PHP_URL_HOST);
            if (str_starts_with($url, 'https://') && preg_match('/^sns\.[a-z0-9-]+\.amazonaws\.com(\.cn)?$/', $host)) {
                rescue(fn () => Http::timeout(10)->get($url));
            }

            return [];
        }

        $notification = isset($payload['Message']) ? json_decode((string) $payload['Message'], true) : $payload;
        $type = $notification['notificationType'] ?? $notification['eventType'] ?? null;
        $uuid = $this->sesHeader($notification, 'X-TIC-Message-ID');
        $events = [];

        if ($type === 'Bounce' && ($notification['bounce']['bounceType'] ?? '') === 'Permanent') {
            foreach ($notification['bounce']['bouncedRecipients'] ?? [] as $r) {
                $events[] = ['type' => 'bounce', 'email' => $r['emailAddress'] ?? '', 'message_id' => $uuid, 'reason' => $r['diagnosticCode'] ?? 'Permanent bounce'];
            }
        } elseif ($type === 'Complaint') {
            foreach ($notification['complaint']['complainedRecipients'] ?? [] as $r) {
                $events[] = ['type' => 'complaint', 'email' => $r['emailAddress'] ?? '', 'message_id' => $uuid];
            }
        }

        return $events;
    }

    private function sesHeader(array $notification, string $name): ?string
    {
        foreach ($notification['mail']['headers'] ?? [] as $h) {
            if (strcasecmp($h['name'] ?? '', $name) === 0) {
                return $h['value'] ?? null;
            }
        }

        return null;
    }

    private function sendgrid(array $payload): array
    {
        $events = [];
        foreach (array_is_list($payload) ? $payload : [] as $e) {
            $type = match ($e['event'] ?? '') {
                'bounce' => ($e['type'] ?? 'bounce') === 'blocked' ? null : 'bounce',
                'dropped' => str_contains(strtolower((string) ($e['reason'] ?? '')), 'bounced') ? 'bounce' : null,
                'spamreport' => 'complaint',
                default => null,
            };
            if ($type) {
                $events[] = ['type' => $type, 'email' => $e['email'] ?? '', 'reason' => $e['reason'] ?? null];
            }
        }

        return $events;
    }

    private function mailgun(array $payload): array
    {
        $data = $payload['event-data'] ?? [];
        $event = $data['event'] ?? '';
        $uuid = $data['message']['headers']['x-tic-message-id'] ?? null;

        if ($event === 'failed' && ($data['severity'] ?? '') === 'permanent') {
            return [['type' => 'bounce', 'email' => $data['recipient'] ?? '', 'message_id' => $uuid, 'reason' => $data['delivery-status']['description'] ?? 'Permanent failure']];
        }
        if ($event === 'complained') {
            return [['type' => 'complaint', 'email' => $data['recipient'] ?? '', 'message_id' => $uuid]];
        }

        return [];
    }

    private function postmark(array $payload): array
    {
        $record = $payload['RecordType'] ?? '';
        if ($record === 'Bounce' && in_array($payload['Type'] ?? '', ['HardBounce', 'BadEmailAddress', 'ManuallyDeactivated'], true)) {
            return [['type' => 'bounce', 'email' => $payload['Email'] ?? '', 'reason' => $payload['Description'] ?? 'Hard bounce']];
        }
        if ($record === 'SpamComplaint') {
            return [['type' => 'complaint', 'email' => $payload['Email'] ?? '']];
        }

        Log::debug('Unhandled Postmark webhook', ['type' => $record]);

        return [];
    }
}
