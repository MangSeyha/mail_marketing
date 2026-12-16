<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AccountController extends Controller
{
    public function edit(Request $request)
    {
        return view('team.account', [
            'user' => $request->user(),
            'mailer' => config('mail.default'),
            'webhookBase' => url('/webhooks'),
            'webhookSecretSet' => filled(config('marketing.webhook_secret')) && config('marketing.webhook_secret') !== 'change-me-to-a-long-random-string',
        ]);
    }

    public function update(Request $request)
    {
        $user = $request->user();

        // Changing the login email or password needs the current password, so a left-open
        // session can't be used to take over the account.
        $emailChanged = strtolower(trim((string) $request->input('email'))) !== strtolower($user->email);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users')->ignore($user->id)],
            'current_password' => [$emailChanged ? 'required' : 'nullable', 'required_with:password', 'current_password'],
            'password' => ['nullable', 'confirmed', Password::min(8)],
        ], ['current_password.required' => 'Enter your current password to change your email.']);

        $user->name = $data['name'];
        $user->email = $data['email'];
        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }
        $user->save();

        return back()->with('status', 'Account updated.');
    }
}
