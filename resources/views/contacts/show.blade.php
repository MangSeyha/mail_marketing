@extends('layouts.app')
@section('title', $contact->email)
@section('content')
<div class="crumbs"><a href="{{ route('audiences.index') }}">Audiences</a> / <a href="{{ route('audiences.contacts.index', $contact->audience) }}">{{ $contact->audience->name }}</a> / Contact</div>
<div class="page-header">
    <div>
        <h1>{{ $contact->display_name }}</h1>
        <p class="sub">{{ $contact->email }} · @include('contacts._status', ['status' => $contact->status])</p>
    </div>
    <div class="actions">
        <a href="{{ route('contacts.edit', $contact) }}" class="btn btn-secondary">Edit</a>
        <form method="POST" action="{{ route('contacts.destroy', $contact) }}" data-confirm="Permanently delete this contact and their history?">
            @csrf @method('DELETE')
            <button class="btn btn-danger">Delete</button>
        </form>
    </div>
</div>

@php($opens = $messages->whereNotNull('opened_at')->count())
@php($clicks = $messages->whereNotNull('clicked_at')->count())
<div class="grid grid-4 mb">
    <div class="stat"><div class="label">Emails received</div><div class="value">{{ $messages->whereIn('status', ['sent', 'bounced'])->count() }}</div></div>
    <div class="stat"><div class="label">Opened</div><div class="value">{{ $opens }}</div></div>
    <div class="stat"><div class="label">Clicked</div><div class="value">{{ $clicks }}</div></div>
    <div class="stat"><div class="label">Subscriber since</div><div class="value" style="font-size:18px">{{ optional($contact->subscribed_at ?? $contact->created_at)->format('M j, Y') }}</div><div class="sub">Source: {{ $contact->source ?? 'unknown' }}</div></div>
</div>

<div class="grid grid-3">
    <div class="span-2">
        <div class="card">
            <div class="card-header"><h2>Activity</h2></div>
            <div class="card-body">
                @if ($activity->isEmpty())
                    <p class="muted">No email activity yet.</p>
                @else
                    <ul class="timeline">
                        @foreach ($activity as $e)
                            @php($src = $e->message->campaign->name ?? (($e->message->automationStep->automation->name ?? 'Automation').' (automation)'))
                            <li class="{{ $e->type }}">
                                <strong>{{ ['open' => 'Opened', 'click' => 'Clicked', 'bounce' => 'Bounced', 'complaint' => 'Marked as spam', 'unsubscribe' => 'Unsubscribed from'][$e->type] ?? $e->type }}</strong>
                                {{ $src }}
                                @if ($e->type === 'click' && $e->url)<div class="small muted" style="word-break:break-all">{{ \Illuminate\Support\Str::limit($e->url, 90) }}</div>@endif
                                <div class="small muted">{{ $e->created_at->format('M j, Y g:i A') }}</div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h2>Emails sent</h2></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Email</th><th>Status</th><th>Sent</th><th class="num">Opens</th><th class="num">Clicks</th></tr></thead>
                    <tbody>
                    @forelse ($messages as $m)
                        <tr>
                            <td>{{ $m->campaign->name ?? (($m->automationStep->automation->name ?? 'Automation').': '.($m->automationStep->subject ?? '')) }}</td>
                            <td><span class="badge badge-{{ ['sent' => 'green', 'queued' => 'blue', 'sending' => 'blue', 'failed' => 'red', 'bounced' => 'red'][$m->status] ?? 'gray' }}">{{ ucfirst($m->status) }}</span></td>
                            <td class="muted small nowrap">{{ optional($m->sent_at)->format('M j, Y g:i A') ?? '—' }}</td>
                            <td class="num">{{ $m->opens_count }}</td>
                            <td class="num">{{ $m->clicks_count }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="muted">Nothing sent to this contact yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div>
        <div class="card">
            <div class="card-header"><h3>Profile</h3></div>
            <div class="card-body">
                <dl class="kv">
                    <dt>Email</dt><dd>{{ $contact->email }}</dd>
                    <dt>Name</dt><dd>{{ $contact->full_name ?: '—' }}</dd>
                    <dt>Phone</dt><dd>{{ $contact->phone ?: '—' }}</dd>
                    @foreach (($contact->fields ?? []) as $k => $v)
                        <dt>{{ $k }}</dt><dd>{{ $v }}</dd>
                    @endforeach
                    <dt>Added</dt><dd>{{ $contact->created_at->format('M j, Y') }}</dd>
                    @if ($contact->unsubscribed_at)<dt>Unsubscribed</dt><dd>{{ $contact->unsubscribed_at->format('M j, Y') }}</dd>@endif
                </dl>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3>Tags</h3></div>
            <div class="card-body">
                <div class="mb-sm">
                    @forelse ($contact->tags as $t)
                        <span class="chip">{{ $t->name }}
                            <form method="POST" action="{{ route('contacts.tags', $contact) }}" class="inline-form">@csrf<input type="hidden" name="remove" value="{{ $t->id }}"><button title="Remove">×</button></form>
                        </span>
                    @empty
                        <span class="muted small">No tags.</span>
                    @endforelse
                </div>
                <form method="POST" action="{{ route('contacts.tags', $contact) }}" class="flex">
                    @csrf
                    <input type="text" name="add" list="taglist" placeholder="Add a tag…" style="padding:6px 9px">
                    <datalist id="taglist">@foreach ($allTags as $t)<option value="{{ $t->name }}">@endforeach</datalist>
                    <button class="btn btn-secondary btn-sm">Add</button>
                </form>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3>Automations</h3></div>
            <div class="card-body">
                @forelse ($runs as $r)
                    <div class="flex between small" style="padding:3px 0">
                        <a href="{{ route('automations.show', $r->automation_id) }}">{{ $r->automation->name ?? 'Deleted' }}</a>
                        <span class="badge badge-{{ ['active' => 'blue', 'completed' => 'green', 'exited' => 'gray'][$r->status] ?? 'gray' }}">{{ ucfirst($r->status) }}</span>
                    </div>
                @empty
                    <p class="muted small">Not in any automation.</p>
                @endforelse
                @if ($automations->isNotEmpty() && $contact->isSubscribed())
                    <form method="POST" action="{{ route('audiences.contacts.bulk', $contact->audience) }}" class="flex mt-sm">
                        @csrf
                        <input type="hidden" name="action" value="enroll">
                        <input type="hidden" name="ids[]" value="{{ $contact->id }}">
                        <select name="automation_id" style="padding:6px 9px">@foreach ($automations as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select>
                        <button class="btn btn-secondary btn-sm">Add</button>
                    </form>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
