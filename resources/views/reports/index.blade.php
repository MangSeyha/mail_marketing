@extends('layouts.app')
@section('title', 'Reports')
@section('content')
<div class="page-header">
    <div><h1>Reports</h1><p class="sub">Campaign and automation performance.</p></div>
    <form method="GET" class="filters">
        <select name="days" onchange="this.form.submit()">
            @foreach ([7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days', 365 => 'Last 12 months'] as $d => $label)
                <option value="{{ $d }}" @selected($days === $d)>{{ $label }}</option>
            @endforeach
        </select>
    </form>
</div>

<div class="grid grid-6 mb">
    <div class="stat"><div class="label">Campaigns</div><div class="value">{{ $campaigns->count() }}</div></div>
    <div class="stat"><div class="label">Emails sent</div><div class="value">{{ number_format($overall['sent']) }}</div></div>
    <div class="stat"><div class="label">Open rate</div><div class="value">{{ $overall['open_rate'] }}%</div></div>
    <div class="stat"><div class="label">Click rate</div><div class="value">{{ $overall['click_rate'] }}%</div></div>
    <div class="stat"><div class="label">Bounce rate</div><div class="value">{{ $overall['bounce_rate'] }}%</div></div>
    <div class="stat"><div class="label">Unsubscribes</div><div class="value">{{ number_format($overall['unsubscribes']) }}</div></div>
</div>

@if ($trend->count() > 1)
<div class="card mb">
    <div class="card-header"><h2>Open & click rate by campaign</h2></div>
    <div class="card-body"><div class="chart-box"><canvas id="trendChart"></canvas></div></div>
</div>
@endif

<div class="card">
    <div class="card-header"><h2>Campaigns</h2><span class="muted small">Sent in the selected period</span></div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Campaign</th><th>Sent</th><th class="num">Recipients</th><th class="num">Opens</th><th class="num">Clicks</th><th class="num">Bounces</th><th class="num">Unsubs</th></tr></thead>
            <tbody>
            @forelse ($campaigns as $c)
                <tr>
                    <td><a class="title" href="{{ route('reports.campaign', $c) }}">{{ $c->name }}</a><div class="meta">{{ $c->audience->name }} · {{ $c->subject }}</div></td>
                    <td class="nowrap muted small">{{ $c->sent_at?->format('M j, Y') }}</td>
                    <td class="num">{{ number_format($c->report['sent']) }}</td>
                    <td class="num">{{ $c->report['open_rate'] }}%<div class="meta">{{ number_format($c->report['unique_opens']) }}</div></td>
                    <td class="num">{{ $c->report['click_rate'] }}%<div class="meta">{{ number_format($c->report['unique_clicks']) }}</div></td>
                    <td class="num">{{ number_format($c->report['bounced']) }}</td>
                    <td class="num">{{ number_format($c->report['unsubscribes']) }}</td>
                </tr>
            @empty
                <tr><td colspan="7"><div class="empty">No campaigns sent in this period.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><h2>Automations</h2><span class="muted small">All time · {{ number_format($automationOverall['sent']) }} automated emails in this period</span></div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Automation</th><th>Status</th><th class="num">Contacts entered</th><th class="num">Emails sent</th><th class="num">Open rate</th><th class="num">Click rate</th></tr></thead>
            <tbody>
            @forelse ($automations as $a)
                <tr>
                    <td><a class="title" href="{{ route('reports.automation', $a) }}">{{ $a->name }}</a><div class="meta">{{ $a->audience->name }}</div></td>
                    <td><span class="badge badge-{{ ['active' => 'green', 'paused' => 'amber'][$a->status] ?? 'gray' }}">{{ ucfirst($a->status) }}</span></td>
                    <td class="num">{{ number_format($a->runs_total) }}</td>
                    <td class="num">{{ number_format($a->report['sent']) }}</td>
                    <td class="num">{{ $a->report['open_rate'] }}%</td>
                    <td class="num">{{ $a->report['click_rate'] }}%</td>
                </tr>
            @empty
                <tr><td colspan="6"><div class="empty">No automations yet.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
@if ($trend->count() > 1)
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
  var t = {{ \Illuminate\Support\Js::from($trend) }};
  new Chart(document.getElementById('trendChart'), {
    type: 'line',
    data: {
      labels: t.map(function (r) { return r.date; }),
      datasets: [
        { label: 'Open rate %', data: t.map(function (r) { return r.open; }), borderColor: '#2447d6', backgroundColor: 'rgba(36,71,214,.1)', fill: true, tension: .3 },
        { label: 'Click rate %', data: t.map(function (r) { return r.click; }), borderColor: '#16a34a', backgroundColor: 'rgba(22,163,74,.08)', fill: true, tension: .3 }
      ]
    },
    options: {
      maintainAspectRatio: false,
      plugins: { tooltip: { callbacks: { title: function (items) { return t[items[0].dataIndex].label; } } } },
      scales: { y: { beginAtZero: true, ticks: { callback: function (v) { return v + '%'; } } } }
    }
  });
})();
</script>
@endif
@endpush
