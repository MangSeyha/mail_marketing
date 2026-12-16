@extends('layouts.app')
@section('title', $campaign->name)
@section('content')
<div class="crumbs"><a href="{{ route('campaigns.index') }}">Campaigns</a> / {{ $campaign->name }}</div>
<div class="page-header">
    <div>
        <h1>{{ $campaign->name }}</h1>
        <p class="sub"><span class="badge badge-{{ $campaign->statusColor() }}">{{ ucfirst($campaign->status) }}</span>
            @if ($campaign->status === 'scheduled') &nbsp;Scheduled for <strong>{{ $campaign->scheduled_at->format('D, M j Y \a\t g:i A') }}</strong> ({{ config('app.timezone') }}) @endif
        </p>
    </div>
    <div class="actions">
        <form method="POST" action="{{ route('campaigns.duplicate', $campaign) }}">@csrf<button class="btn btn-ghost">Duplicate</button></form>
        @if ($campaign->status === 'cancelled')
            <a href="{{ route('reports.campaign', $campaign) }}" class="btn btn-secondary">View report</a>
        @endif
    </div>
</div>

@if ($campaign->isEditable())
<div class="grid grid-3">
    <div class="card span-2">
        <ul class="checklist">
            <li>
                <span class="tick {{ $recipients > 0 ? 'ok' : 'todo' }}">{{ $recipients > 0 ? '✓' : '!' }}</span>
                <div class="body">
                    <h3>To</h3>
                    <div class="muted">
                        <strong>{{ number_format($recipients) }}</strong> subscribed contact(s) in <strong>{{ $campaign->audience->name }}</strong>
                        @if ($campaign->segment) · segment “{{ $campaign->segment->name }}” @endif
                        @if ($campaign->tag) · tagged “{{ $campaign->tag->name }}” @endif
                    </div>
                </div>
                <a href="{{ route('campaigns.edit', $campaign) }}" class="btn btn-secondary btn-sm">Edit recipients</a>
            </li>
            <li>
                <span class="tick ok">✓</span>
                <div class="body">
                    <h3>From</h3>
                    <div class="muted">{{ $campaign->fromName() }} &lt;{{ $campaign->fromEmail() }}&gt;@if ($campaign->replyTo()) · reply-to {{ $campaign->replyTo() }}@endif</div>
                </div>
                <a href="{{ route('campaigns.edit', $campaign) }}" class="btn btn-secondary btn-sm">Edit from</a>
            </li>
            <li>
                <span class="tick {{ $campaign->subject ? 'ok' : 'todo' }}">{{ $campaign->subject ? '✓' : '!' }}</span>
                <div class="body">
                    <h3>Subject</h3>
                    <div class="muted">{{ $campaign->subject ?: 'What’s the subject line for this campaign?' }}</div>
                    @if ($campaign->preview_text)<div class="small muted">Preview: {{ $campaign->preview_text }}</div>@endif
                </div>
                <a href="{{ route('campaigns.edit', $campaign) }}" class="btn btn-secondary btn-sm">{{ $campaign->subject ? 'Edit subject' : 'Add subject' }}</a>
            </li>
            <li>
                <span class="tick {{ $campaign->html ? 'ok' : 'todo' }}">{{ $campaign->html ? '✓' : '!' }}</span>
                <div class="body">
                    <h3>Content</h3>
                    <div class="muted">{{ count($campaign->design['blocks'] ?? []) }} content block(s) · opens {{ $campaign->track_opens ? 'tracked' : 'not tracked' }}, clicks {{ $campaign->track_clicks ? 'tracked' : 'not tracked' }}</div>
                    @if ($privateImages)
                        <div class="alert alert-warn small mt-sm">
                            ⚠ {{ count($privateImages) }} image(s) are stored on this computer ({{ parse_url($privateImages[0], PHP_URL_HOST) }}), so <strong>recipients won’t see them</strong>.
                            Set up public image hosting (see README → “Images in emails”), then re-upload them in the builder.
                        </div>
                    @endif
                </div>
                <a href="{{ route('builder.edit', ['campaign', $campaign->id]) }}" class="btn btn-primary btn-sm">Edit design</a>
            </li>
        </ul>
    </div>

    <div>
        <div class="card">
            <div class="card-header"><h3>1. Send a test first</h3></div>
            <div class="card-body">
                <form method="POST" action="{{ route('campaigns.test', $campaign) }}">
                    @csrf
                    <label for="test_emails">Send a test to</label>
                    <input type="text" id="test_emails" name="test_emails"
                           value="{{ old('test_emails', session('campaign_test_emails', auth()->user()->email)) }}"
                           placeholder="you@example.com, colleague@example.com">
                    @error('test_emails')<div class="help" style="color:#b91c1c">{{ $message }}</div>@enderror
                    <div class="help">Up to 5 addresses, separated by commas. The subject starts with “[Test]”. Only these addresses get it, and it doesn’t count in your reports.</div>
                    @if (config('mail.default') === 'log')
                        <div class="alert alert-warn small mt-sm">Email delivery is off (<code>MAIL_MAILER=log</code>). Tests are written to <code>storage/logs/laravel.log</code> instead of an inbox.</div>
                    @endif
                    <button class="btn btn-secondary mt-sm" style="width:100%" @disabled(! $campaign->html || ! $campaign->subject)>Send test email</button>
                </form>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3>2. Send to everyone</h3></div>
            <div class="card-body">
                @if ($problems)
                    <div class="alert alert-warn small"><ul>@foreach ($problems as $p)<li>{{ $p }}</li>@endforeach</ul></div>
                @endif

                @if ($campaign->status === 'scheduled')
                    <form method="POST" action="{{ route('campaigns.unschedule', $campaign) }}">
                        @csrf<button class="btn btn-secondary" style="width:100%">Unschedule</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('campaigns.send', $campaign) }}" data-confirm="Send “{{ $campaign->name }}” to {{ number_format($recipients) }} contact(s) now? This cannot be undone.">
                        @csrf
                        <button class="btn btn-success btn-lg" style="width:100%" @disabled($problems || $recipients === 0)>Send now 🚀</button>
                    </form>
                    <hr>
                    <form method="POST" action="{{ route('campaigns.schedule', $campaign) }}">
                        @csrf
                        <label>Or schedule for later</label>
                        <input type="datetime-local" name="scheduled_at" value="{{ now()->addDay()->setTime(9, 0)->format('Y-m-d\TH:i') }}" min="{{ now()->format('Y-m-d\TH:i') }}">
                        <div class="help">Time zone: {{ config('app.timezone') }}</div>
                        <button class="btn btn-secondary mt-sm" style="width:100%" @disabled($problems)>Schedule</button>
                    </form>
                @endif
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3>Preview</h3><a href="{{ route('builder.edit', ['campaign', $campaign->id]) }}" class="small">Open builder</a></div>
            <div class="tpl-thumb" style="height:300px">
                @if ($campaign->html)
                    <iframe srcdoc="{{ app(\App\Services\MessageComposer::class)->preview((string) $campaign->subject, $campaign->html, $campaign->audience)['html'] }}" style="margin-left:-120px" sandbox></iframe>
                @endif
            </div>
        </div>
    </div>
</div>
@else
    <div class="card"><div class="card-body">
        <p>This campaign was {{ $campaign->status }}. It can no longer be edited.</p>
        <a href="{{ route('reports.campaign', $campaign) }}" class="btn btn-primary">View report</a>
    </div></div>
@endif
@endsection
