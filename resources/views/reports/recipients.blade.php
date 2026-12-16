@extends('layouts.app')
@section('title', 'Recipients: '.$campaign->name)
@section('content')
<div class="crumbs"><a href="{{ route('reports.index') }}">Reports</a> / <a href="{{ route('reports.campaign', $campaign) }}">{{ $campaign->name }}</a> / Recipients</div>
<div class="page-header">
    <div><h1>Recipient activity</h1><p class="sub">{{ number_format($messages->total()) }} recipient(s)</p></div>
    <a href="{{ route('reports.campaign.export', $campaign) }}" class="btn btn-secondary">⬇ Export CSV</a>
</div>

<nav class="tabs">
    @foreach (['all' => 'All', 'opened' => 'Opened', 'not_opened' => 'Didn’t open', 'clicked' => 'Clicked', 'bounced' => 'Bounced', 'unsubscribed' => 'Unsubscribed', 'failed' => 'Failed'] as $key => $label)
        <a href="{{ route('reports.campaign.recipients', [$campaign, 'filter' => $key]) }}" class="{{ $filter === $key ? 'active' : '' }}">{{ $label }}</a>
    @endforeach
</nav>

<div class="card">
    <div class="card-header">
        <form method="GET" class="filters">
            <input type="hidden" name="filter" value="{{ $filter }}">
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Search email…">
            <button class="btn btn-secondary">Search</button>
        </form>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Email</th><th>Status</th><th class="num">Opens</th><th class="num">Clicks</th><th>First opened</th><th>Notes</th></tr></thead>
            <tbody>
            @forelse ($messages as $m)
                <tr>
                    <td>@if ($m->contact)<a class="title" href="{{ route('contacts.show', $m->contact) }}">{{ $m->email }}</a>@else {{ $m->email }} @endif<div class="meta">{{ $m->contact?->full_name }}</div></td>
                    <td><span class="badge badge-{{ ['sent' => 'green', 'queued' => 'blue', 'sending' => 'blue', 'failed' => 'red', 'bounced' => 'red'][$m->status] ?? 'gray' }}">{{ ucfirst($m->status) }}</span></td>
                    <td class="num">{{ $m->opens_count }}</td>
                    <td class="num">{{ $m->clicks_count }}</td>
                    <td class="muted small nowrap">{{ $m->opened_at?->format('M j, g:i A') ?? '—' }}</td>
                    <td class="small muted">
                        @if ($m->unsubscribed_at) Unsubscribed @endif
                        @if ($m->complained_at) · Spam report @endif
                        @if ($m->error) {{ \Illuminate\Support\Str::limit($m->error, 80) }} @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6"><div class="empty">Nobody here.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $messages->links() }}
</div>
@endsection
