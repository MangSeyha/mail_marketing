@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
<div class="page-header">
    <div>
        <h1>Hello, {{ \Illuminate\Support\Str::before(auth()->user()->name, ' ') }} 👋</h1>
        <p class="sub">Here's how your email marketing is doing over the last 30 days.</p>
    </div>
    <div class="actions">
        <a href="{{ route('audiences.index') }}" class="btn btn-secondary">Manage audience</a>
        <a href="{{ route('campaigns.create') }}" class="btn btn-primary">＋ Create campaign</a>
    </div>
</div>

@if ($totals['audiences'] === 0)
    <div class="card mb">
        <div class="card-body">
            <h2>Get started in 3 steps</h2>
            <ol style="margin:8px 0 0 18px;padding:0;line-height:2">
                <li><a href="{{ route('audiences.create') }}">Create an audience</a> (your contact list, with your sender name and address)</li>
                <li>Add contacts — import a CSV, add them one by one, or share your signup form</li>
                <li><a href="{{ route('campaigns.create') }}">Create a campaign</a>, design it with the drag-and-drop builder and send it</li>
            </ol>
        </div>
    </div>
@endif

<div class="grid grid-4 mb">
    <div class="stat brand">
        <div class="label">Subscribed contacts</div>
        <div class="value">{{ number_format($totals['subscribed']) }}</div>
        <div class="sub">+{{ number_format($totals['new_30d']) }} new · −{{ number_format($totals['unsubscribed_30d']) }} unsubscribed (30d)</div>
    </div>
    <div class="stat">
        <div class="label">Emails sent (30d)</div>
        <div class="value">{{ number_format($stats30['sent']) }}</div>
        <div class="sub">{{ $totals['campaigns_sent'] }} campaigns sent all time</div>
    </div>
    <div class="stat">
        <div class="label">Avg. open rate</div>
        <div class="value">{{ $stats30['open_rate'] }}%</div>
        <div class="sub">{{ number_format($stats30['unique_opens']) }} unique opens</div>
    </div>
    <div class="stat">
        <div class="label">Avg. click rate</div>
        <div class="value">{{ $stats30['click_rate'] }}%</div>
        <div class="sub">{{ $totals['automations_active'] }} automation(s) running</div>
    </div>
</div>

<div class="grid grid-3">
    <div class="card span-2">
        <div class="card-header"><h2>Audience growth</h2><span class="muted small">New subscribers per day</span></div>
        <div class="card-body"><div class="chart-box"><canvas id="growthChart"></canvas></div></div>
    </div>
    <div class="card">
        <div class="card-header"><h2>Coming up</h2></div>
        <div class="card-body tight">
            @forelse ($upcoming as $c)
                <div style="padding:12px 18px;border-bottom:1px solid var(--line)">
                    <a href="{{ route('campaigns.show', $c) }}" class="title"><strong>{{ $c->name }}</strong></a>
                    <div class="small muted">🗓 {{ $c->scheduled_at->format('D, M j · g:i A') }} · {{ $c->audience->name }}</div>
                </div>
            @empty
                <div class="empty" style="padding:24px">No scheduled campaigns.</div>
            @endforelse
            @if ($drafts->isNotEmpty())
                <div style="padding:10px 18px" class="small muted"><strong>Drafts</strong></div>
                @foreach ($drafts as $c)
                    <div style="padding:6px 18px"><a href="{{ route('campaigns.show', $c) }}">{{ $c->name }}</a> <span class="small muted">· edited {{ $c->updated_at->diffForHumans() }}</span></div>
                @endforeach
            @endif
        </div>
    </div>
</div>

<div class="card mt">
    <div class="card-header"><h2>Recent campaigns</h2><a href="{{ route('reports.index') }}" class="btn btn-ghost btn-sm">All reports →</a></div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Campaign</th><th>Sent</th><th class="num">Recipients</th><th class="num">Opens</th><th class="num">Clicks</th><th class="num">Unsubs</th></tr></thead>
            <tbody>
            @forelse ($recentCampaigns as $c)
                <tr>
                    <td><a class="title" href="{{ route('reports.campaign', $c) }}">{{ $c->name }}</a><div class="meta">{{ $c->audience->name }}</div></td>
                    <td class="nowrap">{{ optional($c->sent_at)->format('M j, Y') }} @if($c->status==='sending')<span class="badge badge-blue">Sending</span>@endif</td>
                    <td class="num">{{ number_format($c->report['sent']) }}</td>
                    <td class="num">{{ $c->report['open_rate'] }}%</td>
                    <td class="num">{{ $c->report['click_rate'] }}%</td>
                    <td class="num">{{ number_format($c->report['unsubscribes']) }}</td>
                </tr>
            @empty
                <tr><td colspan="6"><div class="empty">No campaigns sent yet. <a href="{{ route('campaigns.create') }}">Create your first one →</a></div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
  (function () {
    var data = {{ \Illuminate\Support\Js::from($growth) }};
    new Chart(document.getElementById('growthChart'), {
      type: 'bar',
      data: { labels: data.map(function (d) { return d.date; }), datasets: [{ label: 'New subscribers', data: data.map(function (d) { return d.count; }), backgroundColor: '#2447d6', borderRadius: 4, maxBarThickness: 18 }] },
      options: { maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#eef0f4' } }, x: { grid: { display: false } } } }
    });
  })();
</script>
@endpush
