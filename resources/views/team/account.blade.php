@extends('layouts.app')
@section('title', 'Account & sending')
@section('content')
<div class="page-header"><div><h1>Account & sending</h1></div></div>

<div class="grid grid-2">
    <form method="POST" action="{{ route('account.update') }}" class="card">
        @csrf @method('PUT')
        <div class="card-header"><h2>My account</h2></div>
        <div class="card-body">
            <div class="form-group"><label>Name</label><input type="text" name="name" value="{{ old('name', $user->name) }}" required></div>
            <div class="form-group"><label>Email</label><input type="email" name="email" value="{{ old('email', $user->email) }}" required></div>
            <hr>
            <h3>Change password</h3>
            <p class="help">Current password is also required when you change your email.</p>
            <div class="form-group"><label>Current password</label><input type="password" name="current_password" autocomplete="current-password"></div>
            <div class="form-row">
                <div class="form-group"><label>New password</label><input type="password" name="password" autocomplete="new-password"></div>
                <div class="form-group"><label>Confirm</label><input type="password" name="password_confirmation" autocomplete="new-password"></div>
            </div>
            <button class="btn btn-primary">Save</button>
        </div>
    </form>

    <div>
        <div class="card">
            <div class="card-header"><h2>Sending setup</h2></div>
            <div class="card-body">
                <dl class="kv">
                    <dt>Mail driver</dt><dd><code>{{ $mailer }}</code> @if ($mailer === 'log')<span class="badge badge-amber">test mode</span>@endif</dd>
                    <dt>Rate limit</dt><dd>{{ \App\Services\MailThrottle::describe() }}
                        @if ($paused = \App\Services\MailThrottle::pausedFor())
                            <span class="badge badge-amber">paused {{ ceil($paused / 60) }} min</span>
                            <div class="small muted">The mail server asked us to slow down (hourly limit or temporary error). Queued emails resume automatically; see storage/logs/laravel.log for the reason.</div>
                        @endif
                    </dd>
                    <dt>Queue</dt><dd><code>{{ config('queue.default') }}</code></dd>
                </dl>
                @if ($mailer === 'log')
                    <div class="alert alert-warn small mt">Emails are written to <code>storage/logs/laravel.log</code> instead of being delivered. Set <code>MAIL_MAILER</code> to <code>ses</code>, <code>mailgun</code>, <code>postmark</code> or <code>smtp</code> in <code>.env</code> to send for real.</div>
                @endif
                <p class="small muted mt">Sending settings are configured in the server's <code>.env</code> file — see README.md.</p>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h2>Bounce & complaint webhooks</h2></div>
            <div class="card-body">
                @unless ($webhookSecretSet)
                    <div class="alert alert-warn small">Set a long random <code>MARKETING_WEBHOOK_SECRET</code> in <code>.env</code> before configuring webhooks.</div>
                @endunless
                <p class="small">Point your provider's bounce/complaint notifications to:</p>
                <pre>{{ $webhookBase }}/ses/{SECRET}
{{ $webhookBase }}/sendgrid/{SECRET}
{{ $webhookBase }}/mailgun/{SECRET}
{{ $webhookBase }}/postmark/{SECRET}</pre>
                <p class="small muted">Hard bounces mark the contact as <em>cleaned</em>; spam complaints unsubscribe them. Both stop future sends.</p>
            </div>
        </div>
    </div>
</div>
@endsection
