@extends('layouts.app')
@section('title', $audience->name)
@section('content')
@include('audiences._tabs', ['active' => 'overview', 'subtitle' => 'From '.$audience->from_name.' <'.$audience->from_email.'>'])

<div class="grid grid-4 mb">
    <div class="stat brand"><div class="label">Subscribed</div><div class="value">{{ number_format($counts['subscribed'] ?? 0) }}</div><div class="sub">+{{ number_format($newThisMonth) }} in the last 30 days</div></div>
    <div class="stat"><div class="label">Unsubscribed</div><div class="value">{{ number_format($counts['unsubscribed'] ?? 0) }}</div><div class="sub">{{ number_format($unsubsThisMonth) }} in the last 30 days</div></div>
    <div class="stat"><div class="label">Pending / cleaned</div><div class="value">{{ number_format(($counts['pending'] ?? 0)) }} / {{ number_format(($counts['cleaned'] ?? 0)) }}</div><div class="sub">Awaiting confirmation / bounced</div></div>
    <div class="stat"><div class="label">Audience engagement</div><div class="value">{{ $stats['open_rate'] }}%</div><div class="sub">open rate · {{ $stats['click_rate'] }}% click rate</div></div>
</div>

<div class="grid grid-3">
    <div class="card span-2">
        <div class="card-header"><h2>Newest contacts</h2><a href="{{ route('audiences.contacts.index', $audience) }}" class="btn btn-ghost btn-sm">View all →</a></div>
        <div class="table-wrap">
            <table class="table">
                <tbody>
                @forelse ($recentContacts as $c)
                    <tr>
                        <td><a class="title" href="{{ route('contacts.show', $c) }}">{{ $c->email }}</a><div class="meta">{{ $c->full_name }}</div></td>
                        <td>@include('contacts._status', ['status' => $c->status])</td>
                        <td class="muted small">{{ $c->source ?? '—' }}</td>
                        <td class="muted small nowrap text-right">{{ $c->created_at->diffForHumans() }}</td>
                    </tr>
                @empty
                    <tr><td><div class="empty">No contacts yet. <a href="{{ route('imports.create', $audience) }}">Import a CSV</a> or <a href="{{ route('audiences.signup-form', $audience) }}">share your signup form</a>.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div>
        <div class="card">
            <div class="card-header"><h3>Top tags</h3><a href="{{ route('audiences.tags.index', $audience) }}" class="small">Manage</a></div>
            <div class="card-body">
                @forelse ($topTags as $t)
                    <div class="flex between small" style="padding:4px 0">
                        <a href="{{ route('audiences.contacts.index', [$audience, 'tag' => $t->id]) }}" class="chip">{{ $t->name }}</a>
                        <span class="muted">{{ number_format($t->contacts_count) }}</span>
                    </div>
                @empty
                    <p class="muted small">No tags yet.</p>
                @endforelse
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3>Segments</h3><a href="{{ route('audiences.segments.create', $audience) }}" class="small">＋ New</a></div>
            <div class="card-body">
                @forelse ($segments as $s)
                    <div style="padding:3px 0"><a href="{{ route('segments.show', $s) }}">{{ $s->name }}</a></div>
                @empty
                    <p class="muted small">Segments group contacts by rules, e.g. “opened last campaign” or “joined in the last 30 days”.</p>
                @endforelse
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3>Signup form</h3></div>
            <div class="card-body">
                <p class="small muted">Share this link to grow your audience:</p>
                <input type="text" id="formlink" readonly value="{{ route('public.form', $audience->uuid) }}" onclick="this.select()">
                <div class="flex mt-sm"><button type="button" class="btn btn-secondary btn-sm" data-copy="#formlink">Copy link</button><a href="{{ route('public.form', $audience->uuid) }}" target="_blank" class="btn btn-ghost btn-sm">Open ↗</a></div>
            </div>
        </div>
    </div>
</div>
@endsection
