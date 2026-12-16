<?php

namespace App\Http\Controllers;

use App\Jobs\SendConfirmationEmail;
use App\Models\Audience;
use App\Models\Contact;
use App\Models\Message;
use App\Rules\NotTypoEmail;
use App\Services\MessageComposer;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Subscriber-facing pages: signup form, double opt-in, unsubscribe, web view. */
class PublicController extends Controller
{
    public function form(string $uuid)
    {
        $audience = Audience::where('uuid', $uuid)->firstOrFail();

        return view('public.form', compact('audience'));
    }

    public function subscribe(Request $request, string $uuid)
    {
        $audience = Audience::where('uuid', $uuid)->firstOrFail();

        // Honeypot: bots fill every field.
        if ($request->filled('website_url')) {
            return $this->subscribed($request, $audience);
        }

        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:190', new NotTypoEmail],
            'first_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
        ]);

        $email = mb_strtolower(trim($data['email']));
        $contact = Contact::firstOrNew(['audience_id' => $audience->id, 'email' => $email]);

        if ($contact->exists && $contact->status === 'subscribed') {
            return $this->subscribed($request, $audience);
        }

        $contact->fill(array_filter([
            'first_name' => $data['first_name'] ?? null,
            'last_name' => $data['last_name'] ?? null,
        ]));
        $contact->source ??= 'form';

        if ($audience->double_opt_in) {
            $contact->status = 'pending';
            $contact->confirm_token = Str::random(48);
            $contact->save();
            SendConfirmationEmail::dispatch($contact->id);

            return $this->subscribed($request, $audience, pending: true);
        }

        $contact->status = 'subscribed';
        $contact->subscribed_at = now();
        $contact->save();

        return $this->subscribed($request, $audience);
    }

    private function subscribed(Request $request, Audience $audience, bool $pending = false)
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'pending' => $pending]);
        }

        if (! $pending && $audience->form_redirect_url) {
            return redirect()->away($audience->form_redirect_url);
        }

        return view('public.thanks', compact('audience', 'pending'));
    }

    /**
     * Shows a confirm button instead of confirming on GET: email security scanners
     * (Outlook Safe Links, antivirus) open every link and would confirm addresses nobody owns.
     */
    public function confirmForm(string $token)
    {
        $contact = Contact::with('audience')->where('confirm_token', $token)->firstOrFail();

        return response()
            ->view('public.confirm', ['contact' => $contact, 'audience' => $contact->audience, 'token' => $token])
            ->header('X-Robots-Tag', 'noindex');
    }

    public function confirm(string $token)
    {
        $contact = Contact::with('audience')->where('confirm_token', $token)->firstOrFail();

        $contact->forceFill([
            'status' => 'subscribed',
            'subscribed_at' => now(),
            'confirm_token' => null,
        ])->save();

        return view('public.thanks', ['audience' => $contact->audience, 'pending' => false, 'confirmed' => true]);
    }

    public function unsubscribeForm(string $uuid)
    {
        $message = Message::with('contact.audience')->where('uuid', $uuid)->firstOrFail();

        return view('public.unsubscribe', [
            'message' => $message,
            'contact' => $message->contact,
            'done' => $message->contact?->status === 'unsubscribed',
        ]);
    }

    /** Handles both the confirmation button and RFC 8058 one-click POSTs from mailbox providers. */
    public function unsubscribe(Request $request, string $uuid)
    {
        $message = Message::with('contact.audience')->where('uuid', $uuid)->firstOrFail();
        $message->recordUnsubscribe();

        if ($request->has('List-Unsubscribe') || $request->expectsJson()) {
            return response()->noContent();
        }

        return view('public.unsubscribe', [
            'message' => $message,
            'contact' => $message->contact,
            'done' => true,
        ]);
    }

    public function webview(string $uuid, MessageComposer $composer)
    {
        $message = Message::with(['contact.audience', 'campaign', 'automationStep'])->where('uuid', $uuid)->firstOrFail();
        abort_unless($message->contact, 404);

        return response($composer->webview($message))
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('X-Robots-Tag', 'noindex')
            ->header('Content-Security-Policy', \App\Http\Middleware\SecurityHeaders::EMAIL_CSP);
    }
}
