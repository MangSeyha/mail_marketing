<?php

namespace App\Services;

use Illuminate\Mail\Message as MailMessage;
use Illuminate\Support\Facades\Mail;

/**
 * Thin wrapper over Laravel's mailer so every transport (SMTP, SES,
 * Mailgun, Postmark, log) receives the same headers.
 */
class EmailSender
{
    public function send(
        string $toEmail,
        ?string $toName,
        string $fromEmail,
        ?string $fromName,
        ?string $replyTo,
        string $subject,
        string $html,
        string $text,
        ?string $unsubscribeUrl = null,
        ?string $messageUuid = null,
    ): void {
        Mail::html($html, function (MailMessage $mail) use ($toEmail, $toName, $fromEmail, $fromName, $replyTo, $subject, $text, $unsubscribeUrl, $messageUuid) {
            $mail->to($toEmail, $toName ?: null)
                ->from($fromEmail, $fromName ?: null)
                ->subject($subject);

            if ($replyTo) {
                $mail->replyTo($replyTo);
            }

            $symfony = $mail->getSymfonyMessage();
            $symfony->text($text);

            $headers = $symfony->getHeaders();
            if ($unsubscribeUrl) {
                // RFC 8058 one-click unsubscribe (required by Gmail / Yahoo bulk sender rules).
                $headers->addTextHeader('List-Unsubscribe', '<'.$unsubscribeUrl.'>');
                $headers->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            }
            if ($messageUuid) {
                $headers->addTextHeader('X-TIC-Message-ID', $messageUuid);
            }
        });
    }
}
