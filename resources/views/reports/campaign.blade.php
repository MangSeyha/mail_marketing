@extends('layouts.app')
@section('title', 'Report: '.$campaign->name)
@section('content')
<div class="crumbs"><a href="{{ route('reports.index') }}">Reports</a> / {{ $campaign->name }}</div>
<div class="page-header">
    <div>
        <h1>{{ $campaign->name }}</h1>
        <p class="sub">
            <span class="badge badge-{{ $campaign->statusColor() }}">{{ ucfirst($campaign->status) }}</span>
            &nbsp;“{{ $campaign->subject }}” · {{ $campaign->audience->name }}@if($campaign->segment) · {{ $campaign->segment->name }}@endif
            @if ($campaign->sent_at) · Sent {{ $campaign->sent_at->format('D, M j Y g:i A') }}@endif
        </p>
    </div>
    <div class="actions">
        @if ($campaign->status === 'sending')
            <form method="POST" action="{{ route('campaigns.cancel', $campaign) }}" data-confirm="Stop sending? Emails already sent can't be recalled.">@csrf<button class="btn btn-danger">Stop sending</button></form>
        @endif
        <a href="{{ route('reports.campaign.export', $campaign) }}" class="btn btn-secondary">⬇ Export CSV</a>
        <form method="POST" action="{{ route('campaigns.duplicate', $campaign) }}">@csrf<button class="btn btn-secondary">Replicate</button></form>
        @if ($campaign->html)<a href="#" class="btn btn-secondary" onclick="document.getElementById('pv').classList.add('open');return false;">View email</a>@endif
    </div>
</div>

@php($open = $stats['queued'] + $stats['sending'])
@php($finished = $stats['total'] - $open)
@if ($campaign->status === 'sending')
    @php($done = $stats['total'] ? round($finished / $stats['total'] * 100) : 0)
    <div class="card mb"><div class="card-body">
        <div class="flex between mb-sm"><strong>Sending… {{ number_format($finished) }} of {{ number_format(max($stats['total'], $campaign->recipients_count)) }} done</strong><span class="muted small">Refreshes every 30 seconds</span></div>
        <div class="progress"><span style="width:{{ $done }}%"></span></div>
    </div></div>
    <meta http-equiv="refresh" content="30">
@endif

@if (in_array($campaign->status, ['sending', 'sent', 'cancelled'], true))
<div class="card mb">
    <div class="card-header"><h2>Delivery</h2><span class="muted small">Speed limit: {{ $delivery['throttle'] }}</span></div>
    <div class="card-body">
        <div class="grid grid-4">
            <div class="stat"><div class="label">Queued</div><div class="value">{{ number_format($stats['queued']) }}</div><div class="sub">waiting their turn</div></div>
            <div class="stat"><div class="label">Sending now</div><div class="value">{{ number_format($stats['sending']) }}</div><div class="sub">with a worker</div></div>
            <div class="stat"><div class="label">Sent</div><div class="value">{{ number_format($stats['sent']) }}</div><div class="sub">{{ number_format($stats['bounced']) }} bounced later</div></div>
            <div class="stat"><div class="label">Failed</div><div class="value">{{ number_format($stats['failed']) }}</div><div class="sub"><a href="{{ route('reports.campaign.recipients', [$campaign, 'filter' => 'failed']) }}">see why</a></div></div>
        </div>

        @if ($delivery['paused_for'])
            <div class="alert alert-warn small mt-sm">
                ⏸ Sending is <strong>paused for {{ (int) ceil($delivery['paused_for'] / 60) }} more minute(s)</strong> because the mail server asked us to slow down. Nothing is lost: queued emails continue automatically.
                @if ($delivery['pause_reason'])<div class="muted">Mail server said: “{{ $delivery['pause_reason'] }}”</div>@endif
            </div>
        @endif

        @if ($campaign->status === 'sending' && $open)
            <p class="small muted mt-sm">
                About {{ $delivery['eta_minutes'] >= 120 ? round($delivery['eta_minutes'] / 60, 1).' hours' : $delivery['eta_minutes'].' minutes' }} left for {{ number_format($open) }} email(s) at the current speed limit.
            </p>
        @endif

        @if ($delivery['retry'] && $delivery['retry']['total'] > 0)
            <form method="POST" action="{{ route('campaigns.retry', $campaign) }}" class="mt-sm"
                  data-confirm="Queue {{ $delivery['retry']['total'] }} email(s) again? Unsubscribed contacts are never retried.">
                @csrf
                <button class="btn btn-secondary">↻ Retry failed / unsent ({{ number_format($delivery['retry']['total']) }})</button>
                <span class="small muted">{{ $delivery['retry']['failed'] }} failed · {{ $delivery['retry']['stuck'] }} stuck sending · {{ $delivery['retry']['orphans'] }} queued without a job</span>
            </form>
        @endif
    </div>
</div>
@endif

<div class="grid grid-4 mb">
    <div class="stat brand"><div class="label">Opens</div><div class="value">{{ $stats['open_rate'] }}%</div><div class="sub">{{ number_format($stats['unique_opens']) }} unique · {{ number_format($stats['total_opens']) }} total</div></div>
    <div class="stat"><div class="label">Clicks</div><div class="value">{{ $stats['click_rate'] }}%</div><div class="sub">{{ number_format($stats['unique_clicks']) }} unique · {{ $stats['click_to_open_rate'] }}% of openers</div></div>
    <div class="stat"><div class="label">Delivered</div><div class="value">{{ number_format($stats['delivered']) }}</div><div class="sub">of {{ number_format($stats['total']) }} recipients · {{ number_format($stats['failed']) }} failed</div></div>
    <div class="stat"><div class="label">Bounces / unsubs</div><div class="value">{{ number_format($stats['bounced']) }} / {{ number_format($stats['unsubscribes']) }}</div><div class="sub">{{ $stats['bounce_rate'] }}% bounce · {{ number_format($stats['complaints']) }} spam reports</div></div>
</div>

<div class="card mb">
    <div class="card-header"><h2>{{ $hourly ? 'First 72 hours' : 'Activity by day' }}</h2><span class="muted small">Opens and clicks over time</span></div>
    <div class="card-body"><div class="chart-box"><canvas id="timeline"></canvas></div></div>
</div>

<div class="grid grid-2">
    <div class="card">
        <div class="card-header"><h2>Top links clicked</h2></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>URL</th><th class="num">Unique</th><th class="num">Total</th></tr></thead>
                <tbody>
                @forelse ($links as $l)
                    <tr>
                        <td style="max-width:320px;word-break:break-all"><a href="{{ $l->url }}" target="_blank" rel="noopener">{{ \Illuminate\Support\Str::limit($l->url, 70) }}</a></td>
                        <td class="num">{{ number_format($l->unique_clicks) }}</td>
                        <td class="num">{{ number_format($l->total) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="muted">No clicks yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h2>Recipients</h2><a href="{{ route('reports.campaign.recipients', $campaign) }}" class="btn btn-ghost btn-sm">See all →</a></div>
        <div class="card-body">
            @php($pct = fn ($n) => $stats['total'] ? min(100, round($n / $stats['total'] * 100, 1)) : 0)
            @foreach ([
                ['Opened', $stats['unique_opens'], 'opened', ''],
                ['Clicked', $stats['unique_clicks'], 'clicked', 'green'],
                ['Did not open', max(0, $stats['delivered'] - $stats['unique_opens']), 'not_opened', ''],
                ['Bounced', $stats['bounced'], 'bounced', ''],
                ['Unsubscribed', $stats['unsubscribes'], 'unsubscribed', ''],
            ] as [$label, $n, $filter, $color])
                <div class="mb-sm">
                    <div class="flex between small"><a href="{{ route('reports.campaign.recipients', [$campaign, 'filter' => $filter]) }}">{{ $label }}</a><span>{{ number_format($n) }} <span class="muted">({{ $pct($n) }}%)</span></span></div>
                    <div class="progress {{ $color }}"><span style="width:{{ $pct($n) }}%"></span></div>
                </div>
            @endforeach
        </div>
    </div>
</div>

<div class="grid grid-2 mt">
    @if ($domains->isNotEmpty())
    <div class="card">
        <div class="card-header"><h2>By email provider</h2></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Domain</th><th class="num">Sent</th><th class="num">Opens</th><th class="num">Clicks</th><th class="num">Bounces</th></tr></thead>
                <tbody>
                @foreach ($domains as $d)
                    <tr>
                        <td>{{ $d->domain }}</td>
                        <td class="num">{{ number_format($d->sent) }}</td>
                        <td class="num">{{ $d->sent ? round($d->opens / $d->sent * 100, 1) : 0 }}%</td>
                        <td class="num">{{ $d->sent ? round($d->clicks / $d->sent * 100, 1) : 0 }}%</td>
                        <td class="num">{{ number_format($d->bounces) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif
    <div class="card">
        <div class="card-header"><h2>Latest activity</h2></div>
        <div class="card-body">
            @if ($activity->isEmpty())
                <p class="muted">No activity yet.</p>
            @else
                <ul class="timeline">
                    @foreach ($activity as $e)
                        <li class="{{ $e->type }}">
                            @if ($e->message?->contact)<a href="{{ route('contacts.show', $e->message->contact) }}">{{ $e->message->contact->email }}</a>@else {{ $e->message?->email }} @endif
                            <strong>{{ ['open' => 'opened', 'click' => 'clicked', 'bounce' => 'bounced', 'complaint' => 'marked as spam', 'unsubscribe' => 'unsubscribed'][$e->type] ?? $e->type }}</strong>
                            <span class="small muted">· {{ $e->created_at->diffForHumans() }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</div>

@if ($campaign->html)
<div class="modal-backdrop" id="pv" onclick="if(event.target===this)this.classList.remove('open')">
    <div class="modal">
        <div class="modal-head"><strong>{{ $campaign->subject }}</strong><button class="btn btn-ghost btn-sm" onclick="document.getElementById('pv').classList.remove('open')">✕</button></div>
        <div class="modal-body"><iframe sandbox srcdoc="{{ app(\App\Services\MessageComposer::class)->preview((string) $campaign->subject, $campaign->html, $campaign->audience)['html'] }}"></iframe></div>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
  var t = {{ \Illuminate\Support\Js::from($timeline) }};
  new Chart(document.getElementById('timeline'), {
    type: 'line',
    data: {
      labels: t.map(function (r) { return r.label; }),
      datasets: [
        { label: 'Opens', data: t.map(function (r) { return r.open; }), borderColor: '#2447d6', backgroundColor: 'rgba(36,71,214,.12)', fill: true, tension: .3, pointRadius: 0 },
        { label: 'Clicks', data: t.map(function (r) { return r.click; }), borderColor: '#16a34a', backgroundColor: 'rgba(22,163,74,.1)', fill: true, tension: .3, pointRadius: 0 }
      ]
    },
    options: { maintainAspectRatio: false, interaction: { mode: 'index', intersect: false }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } }, x: { ticks: { maxTicksLimit: 12 } } } }
  });
})();
</script>
@endpush
