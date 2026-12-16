<?php

namespace App\Services;

use App\Models\Audience;
use App\Models\Contact;
use Illuminate\Support\Collection;

/**
 * Sends "[Test]" copies of an email to a few addresses before the real send.
 *
 * Merge tags are filled from the matching contact when the address is in the
 * audience, otherwise with sample data. No tracking, no message rows, no stats.
 */
class TestEmailSender
{
    public const MAX_RECIPIENTS = 5;

    public function __construct(private MessageComposer $composer, private EmailSender $sender)
    {
    }

    /**
     * Split a free-text list ("a@x.com, b@y.com") into unique addresses.
     *
     * @return array{0: Collection<int,string>, 1: Collection<int,string>} [valid, invalid]
     */
    public static function parse(string $input): array
    {
        $emails = collect(preg_split('/[\s,;]+/', $input))
            ->filter()
            ->map(fn ($e) => mb_strtolower(trim($e)))
            ->unique()
            ->values();

        $invalid = $emails->reject(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL));

        return [$emails->diff($invalid)->take(self::MAX_RECIPIENTS)->values(), $invalid->values()];
    }

    /** @param  iterable<string>  $emails */
    public function send(
        iterable $emails,
        string $subject,
        string $html,
        ?Audience $audience,
        string $fromEmail,
        ?string $fromName,
        ?string $replyTo = null,
    ): void {
        foreach ($emails as $email) {
            $contact = $audience
                ? Contact::where('audience_id', $audience->id)->where('email', $email)->first()
                : null;

            $result = $this->composer->preview($subject, $html, $audience, $contact);

            $this->sender->send(
                toEmail: $email,
                toName: null,
                fromEmail: $fromEmail,
                fromName: $fromName,
                replyTo: $replyTo,
                subject: '[Test] '.$result['subject'],
                html: $result['html'],
                text: $result['text'],
            );
        }
    }
}
