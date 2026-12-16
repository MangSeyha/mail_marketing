<?php

namespace App\Services;

use App\Models\Audience;
use App\Models\Contact;
use App\Models\Message;

/**
 * Builds the final, per-recipient email: merge tags, tracked links,
 * open pixel, plain-text alternative.
 */
class MessageComposer
{
    /**
     * @return array{subject:string, html:string, text:string, unsubscribe_url:string}
     */
    public function compose(Message $message, string $subject, string $html, bool $trackOpens = true, bool $trackClicks = true): array
    {
        $contact = $message->contact;
        $audience = $contact->audience;

        $unsubscribeUrl = route('public.unsubscribe', $message->uuid);
        $webviewUrl = route('public.webview', $message->uuid);

        $subject = $this->mergeTags($subject, $contact, $audience, $unsubscribeUrl, $webviewUrl, false);
        $html = str_replace('{{subject}}', e($subject), $html);
        $html = $this->mergeTags($html, $contact, $audience, $unsubscribeUrl, $webviewUrl, true);

        if ($trackClicks) {
            $html = $this->trackLinks($html, $message, [$unsubscribeUrl, $webviewUrl]);
        }

        if ($trackOpens) {
            $pixel = '<img src="'.e(route('track.open', $message->uuid)).'" width="1" height="1" alt="" style="display:block;width:1px;height:1px;border:0;" />';
            $html = stripos($html, '</body>') !== false
                ? preg_replace('~</body>~i', $pixel.'</body>', $html, 1)
                : $html.$pixel;
        }

        return [
            'subject' => $subject,
            'html' => $html,
            'text' => $this->toText($html),
            'unsubscribe_url' => $unsubscribeUrl,
        ];
    }

    /**
     * Preview / test-send version with sample (or given) contact data and no tracking.
     *
     * @return array{subject:string, html:string, text:string}
     */
    public function preview(string $subject, string $html, ?Audience $audience, ?Contact $contact = null): array
    {
        $audience ??= new Audience(['name' => config('marketing.name'), 'company' => 'Your company', 'address' => 'Your address']);
        $contact ??= new Contact(['email' => 'jane@example.com', 'first_name' => 'Jane', 'last_name' => 'Doe']);

        $subject = $this->mergeTags($subject, $contact, $audience, '#', '#', false);
        $html = str_replace('{{subject}}', e($subject), $html);
        $html = $this->mergeTags($html, $contact, $audience, '#', '#', true);

        return ['subject' => $subject, 'html' => $html, 'text' => $this->toText($html)];
    }

    /** Version shown in the browser ("view in browser"): no tracking. */
    public function webview(Message $message): string
    {
        [$subject, $html] = $this->sourceFor($message);

        return $this->compose($message, $subject, $html, false, false)['html'];
    }

    /** @return array{0:string,1:string} subject + html template for a message */
    public function sourceFor(Message $message): array
    {
        if ($message->campaign) {
            return [(string) $message->campaign->subject, (string) $message->campaign->html];
        }

        $step = $message->automationStep;

        return [(string) ($step->subject ?? ''), (string) ($step->html ?? '')];
    }

    public function mergeTags(string $content, Contact $contact, Audience $audience, string $unsubscribeUrl, string $webviewUrl, bool $html): string
    {
        $esc = fn (?string $v) => $html ? e((string) $v) : (string) $v;

        $first = $contact->first_name ?: '';
        $replacements = [
            '{{first_name}}' => $esc($first !== '' ? $first : 'there'),
            '{{last_name}}' => $esc($contact->last_name),
            '{{full_name}}' => $esc($contact->full_name !== '' ? $contact->full_name : 'there'),
            '{{email}}' => $esc($contact->email),
            '{{audience_name}}' => $esc($audience->name),
            '{{footer_address}}' => $esc($audience->footerLine()),
            '{{unsubscribe_url}}' => $html ? e($unsubscribeUrl) : $unsubscribeUrl,
            '{{webview_url}}' => $html ? e($webviewUrl) : $webviewUrl,
        ];

        // Custom fields: {{field:company}}
        $content = preg_replace_callback('/\{\{\s*field:([A-Za-z0-9_]+)\s*\}\}/', function ($m) use ($contact, $esc) {
            return $esc((string) data_get($contact->fields, $m[1], ''));
        }, $content);

        // Tolerate spaces inside braces: {{ first_name }}
        $content = preg_replace('/\{\{\s*([a-z_]+)\s*\}\}/', '{{$1}}', $content);

        return strtr($content, $replacements);
    }

    protected function trackLinks(string $html, Message $message, array $skip): string
    {
        return preg_replace_callback('~(<a\b[^>]*?\bhref\s*=\s*)(["\'])(.*?)\2~is', function ($m) use ($message, $skip) {
            $url = html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5);
            if (! preg_match('~^https?://~i', $url) || in_array($url, $skip, true)) {
                return $m[0];
            }

            return $m[1].$m[2].e(static::clickUrl($message->uuid, $url)).$m[2];
        }, $html);
    }

    public static function clickUrl(string $uuid, string $url): string
    {
        $encoded = rtrim(strtr(base64_encode($url), '+/', '-_'), '=');

        return route('track.click', ['uuid' => $uuid, 'u' => $encoded, 's' => static::signature($uuid, $url)]);
    }

    public static function signature(string $uuid, string $url): string
    {
        return substr(hash_hmac('sha256', $uuid.'|'.$url, (string) config('app.key')), 0, 20);
    }

    public static function decodeUrl(string $encoded): string
    {
        $pad = strlen($encoded) % 4;
        if ($pad) {
            $encoded .= str_repeat('=', 4 - $pad);
        }

        return (string) base64_decode(strtr($encoded, '-_', '+/'), true);
    }

    public function toText(string $html): string
    {
        $text = preg_replace('~<(style|script|head)\b[^>]*>.*?</\1>~is', '', $html);
        $text = preg_replace('~<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>~is', '$2 ($1)', $text);
        $text = preg_replace('~<(br|/p|/h[1-6]|/tr|/li|/div)\b[^>]*>~i', "\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[\x{034F}\x{200C}\x{00A0}]+/u', ' ', $text);
        $text = preg_replace("/[ \t]+/", ' ', $text);
        $text = preg_replace("/\n\s*\n+/", "\n\n", $text);

        return trim($text);
    }
}
