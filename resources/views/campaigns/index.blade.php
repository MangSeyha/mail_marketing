@extends('layouts.app')
@section('title', 'Campaigns')
@section('content')
<div class="page-header">
    <div><h1>Campaigns</h1><p class="sub">Design, schedule and send email campaigns to your audiences.</p></div>
    <a href="{{ route('campaigns.create') }}" class="btn btn-primary">＋ Create campaign</a>
</div>

<nav class="tabs">
    <a href="{{ route('campaigns.index') }}" class="{{ ! $status ? 'active' : '' }}">All<span class="count">{{ $counts->sum() }}</span></a>
    @foreach (['draft' => 'Drafts', 'scheduled' => 'Scheduled', 'sending' => 'Sending', 'sent' => 'Sent', 'cancelled' => 'Cancelled'] as $key => $label)
        @if ($key !== 'cancelled' || ($counts[$key] ?? 0))
            <a href="{{ route('campaigns.index', ['status' => $key]) }}" class="{{ $status === $key ? 'active' : '' }}">{{ $label }}<span class="count">{{ $counts[$key] ?? 0 }}</span></a>
        @endif
    @endforeach
</nav>

<div class="card">
    <div class="card-header">
        <form method="GET" class="filters">
            @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Search campaigns…">
            <button class="btn btn-secondary">Search</button>
        </form>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Campaign</th><th>Status</th><th class="num">Recipients</th><th class="num">Opens</th><th class="num">Clicks</th><th></th></tr></thead>
            <tbody>
            @forelse ($campaigns as $c)
                <tr>
                    <td>
                        <a class="title" href="{{ route('campaigns.show', $c) }}">{{ $c->name }}</a>
                        <div class="meta">
                            {{ $c->audience->name ?? '—' }}
                            @if ($c->status === 'scheduled') · 🗓 {{ $c->scheduled_at->format('M j, Y g:i A') }}
                            @elseif ($c->sent_at) · Sent {{ $c->sent_at->format('M j, Y g:i A') }}
                            @else · Edited {{ $c->updated_at->diffForHumans() }}
                            @endif
                        </div>
                    </td>
                    <td><span class="badge badge-{{ $c->statusColor() }}">{{ ucfirst($c->status) }}</span></td>
                    @if (isset($c->report))
                        <td class="num">{{ number_format($c->report['sent']) }}</td>
                        <td class="num">{{ $c->report['open_rate'] }}% <span class="mini-bar"><span style="width:{{ min(100, $c->report['open_rate']) }}%"></span></span></td>
                        <td class="num">{{ $c->report['click_rate'] }}%</td>
                    @else
                        <td class="num muted">—</td><td class="num muted">—</td><td class="num muted">—</td>
                    @endif
                    <td class="text-right">
                        <div class="dropdown">
                            <button class="btn btn-ghost btn-sm" data-dropdown>•••</button>
                            <div class="dropdown-menu">
                                @if ($c->isEditable())
                                    <a href="{{ route('campaigns.edit', $c) }}">Edit settings</a>
                                    <a href="{{ route('builder.edit', ['campaign', $c->id]) }}">Edit design</a>
                                @else
                                    <a href="{{ route('reports.campaign', $c) }}">View report</a>
                                @endif
                                <form method="POST" action="{{ route('campaigns.duplicate', $c) }}">@csrf<button>Duplicate</button></form>
                                @if ($c->status !== 'sending')
                                    <form method="POST" action="{{ route('campaigns.destroy', $c) }}" data-confirm="Delete “{{ $c->name }}”{{ $c->status === 'sent' ? ' and its report' : '' }}?">@csrf @method('DELETE')<button class="danger">Delete</button></form>
                                @endif
                            </div>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6"><div class="empty"><div class="big">✉️</div><h3>No campaigns here</h3><a href="{{ route('campaigns.create') }}" class="btn btn-primary">Create a campaign</a></div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $campaigns->links() }}
</div>
@endsection
