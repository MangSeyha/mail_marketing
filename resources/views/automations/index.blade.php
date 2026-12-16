@extends('layouts.app')
@section('title', 'Automations')
@section('content')
<div class="page-header">
    <div><h1>Automations</h1><p class="sub">Customer journeys that send the right email at the right time — automatically.</p></div>
    <a href="{{ route('automations.create') }}" class="btn btn-primary">＋ Create automation</a>
</div>

<div class="card">
    @if ($automations->isEmpty())
        <div class="empty">
            <div class="big">⚡</div>
            <h3>No automations yet</h3>
            <p>Start with a welcome series: greet every new subscriber, then follow up a few days later.</p>
            <a href="{{ route('automations.create') }}" class="btn btn-primary">Create automation</a>
        </div>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Automation</th><th>Status</th><th>Trigger</th><th class="num">Steps</th><th class="num">In progress</th><th class="num">Completed</th><th></th></tr></thead>
                <tbody>
                @foreach ($automations as $a)
                    <tr>
                        <td><a class="title" href="{{ route('automations.show', $a) }}">{{ $a->name }}</a><div class="meta">{{ $a->audience->name }}</div></td>
                        <td><span class="badge badge-{{ ['active' => 'green', 'paused' => 'amber'][$a->status] ?? 'gray' }}">{{ ucfirst($a->status) }}</span></td>
                        <td class="small">{{ $a->triggerLabel() }}</td>
                        <td class="num">{{ $a->steps_count }}</td>
                        <td class="num">{{ number_format($a->active_runs) }}</td>
                        <td class="num">{{ number_format($a->completed_runs) }}</td>
                        <td class="text-right nowrap"><a href="{{ route('reports.automation', $a) }}" class="btn btn-ghost btn-sm">Report</a> <a href="{{ route('automations.show', $a) }}" class="btn btn-secondary btn-sm">Edit</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
