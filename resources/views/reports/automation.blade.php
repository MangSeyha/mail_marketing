@extends('layouts.app')
@section('title', 'Report: '.$automation->name)
@section('content')
<div class="crumbs"><a href="{{ route('reports.index') }}">Reports</a> / {{ $automation->name }}</div>
<div class="page-header">
    <div><h1>{{ $automation->name }}</h1><p class="sub">{{ $automation->triggerLabel() }}</p></div>
    <a href="{{ route('automations.show', $automation) }}" class="btn btn-secondary">Edit automation</a>
</div>

<div class="grid grid-4 mb">
    <div class="stat brand"><div class="label">Contacts entered</div><div class="value">{{ number_format($runCounts->sum()) }}</div><div class="sub">{{ number_format($runCounts['active'] ?? 0) }} in progress</div></div>
    <div class="stat"><div class="label">Completed</div><div class="value">{{ number_format($runCounts['completed'] ?? 0) }}</div><div class="sub">{{ number_format($runCounts['exited'] ?? 0) }} exited early</div></div>
    <div class="stat"><div class="label">Open rate</div><div class="value">{{ $overall['open_rate'] }}%</div><div class="sub">{{ number_format($overall['sent']) }} emails sent</div></div>
    <div class="stat"><div class="label">Click rate</div><div class="value">{{ $overall['click_rate'] }}%</div><div class="sub">{{ number_format($overall['unsubscribes']) }} unsubscribed</div></div>
</div>

<div class="card">
    <div class="card-header"><h2>Step performance</h2></div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>#</th><th>Step</th><th class="num">Sent</th><th class="num">Open rate</th><th class="num">Click rate</th><th class="num">Unsubs</th></tr></thead>
            <tbody>
            @foreach ($steps as $s)
                <tr>
                    <td class="muted">{{ $loop->iteration }}</td>
                    <td>{{ $s->icon() }} {{ $s->summary() }}</td>
                    @if ($s->report)
                        <td class="num">{{ number_format($s->report['sent']) }}</td>
                        <td class="num">{{ $s->report['open_rate'] }}%</td>
                        <td class="num">{{ $s->report['click_rate'] }}%</td>
                        <td class="num">{{ number_format($s->report['unsubscribes']) }}</td>
                    @else
                        <td colspan="4" class="muted small">—</td>
                    @endif
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><h2>Recent contacts</h2></div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Contact</th><th>Status</th><th>Current step</th><th>Next action</th><th>Entered</th></tr></thead>
            <tbody>
            @forelse ($recentRuns as $r)
                <tr>
                    <td>@if ($r->contact)<a href="{{ route('contacts.show', $r->contact) }}">{{ $r->contact->email }}</a>@else <span class="muted">deleted</span> @endif</td>
                    <td><span class="badge badge-{{ ['active' => 'blue', 'completed' => 'green', 'exited' => 'gray'][$r->status] ?? 'gray' }}">{{ ucfirst($r->status) }}</span></td>
                    <td class="small">{{ $r->status === 'active' ? 'Step '.($r->position + 1) : '—' }}</td>
                    <td class="small muted">{{ $r->status === 'active' && $r->next_run_at ? $r->next_run_at->diffForHumans() : '—' }}</td>
                    <td class="small muted nowrap">{{ $r->created_at->format('M j, Y g:i A') }}</td>
                </tr>
            @empty
                <tr><td colspan="5"><div class="empty">No contacts have entered yet.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
