<?php

namespace App\Http\Controllers;

use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\Campaign;
use App\Models\EmailEvent;
use App\Models\Message;
use App\Services\MailThrottle;
use App\Services\SendingRecovery;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        $days = in_array((int) $request->input('days'), [7, 30, 90, 365], true) ? (int) $request->input('days') : 90;
        $since = now()->subDays($days);

        $campaigns = Campaign::with('audience')
            ->whereIn('status', ['sent', 'sending', 'cancelled'])
            ->where('sent_at', '>=', $since)
            ->latest('sent_at')
            ->get()
            ->each(fn (Campaign $c) => $c->setAttribute('report', $c->stats()));

        $overall = Message::statsFor(Message::query()->whereNotNull('campaign_id')->where('sent_at', '>=', $since));
        $automationOverall = Message::statsFor(Message::query()->whereNotNull('automation_step_id')->where('sent_at', '>=', $since));

        $automations = Automation::with('audience')->get()->each(function (Automation $a) {
            $a->setAttribute('report', Message::statsFor(Message::query()->whereIn('automation_step_id', $a->steps()->select('id'))));
            $a->setAttribute('runs_total', $a->runs()->count());
        });

        $trend = $campaigns->sortBy('sent_at')->values()->map(fn ($c) => [
            'label' => $c->name,
            'date' => $c->sent_at?->format('M j'),
            'open' => $c->report['open_rate'],
            'click' => $c->report['click_rate'],
        ]);

        return view('reports.index', compact('campaigns', 'overall', 'automationOverall', 'automations', 'trend', 'days'));
    }

    public function campaign(Campaign $campaign)
    {
        $campaign->load(['audience', 'segment', 'tag']);
        $stats = $campaign->stats();

        $messageIds = Message::where('campaign_id', $campaign->id)->select('id');
        $start = ($campaign->sent_at ?? $campaign->created_at)->copy();
        $hourly = now()->diffInHours($start, true) <= 72;

        // Opens / clicks over time.
        $bucketSql = $hourly
            ? (DB::getDriverName() === 'sqlite' ? "strftime('%Y-%m-%d %H:00:00', created_at)" : "DATE_FORMAT(created_at, '%Y-%m-%d %H:00:00')")
            : 'DATE(created_at)';

        $rows = EmailEvent::query()
            ->whereIn('message_id', $messageIds)
            ->whereIn('type', ['open', 'click'])
            ->selectRaw("{$bucketSql} as bucket, type, COUNT(*) as c")
            ->groupBy(DB::raw($bucketSql), 'type')
            ->get();

        $buckets = [];
        $cursor = $hourly ? $start->copy()->startOfHour() : $start->copy()->startOfDay();
        $end = $hourly ? min(now(), $start->copy()->addHours(72)) : min(now(), $start->copy()->addDays(30));
        while ($cursor <= $end && count($buckets) < 400) {
            $key = $hourly ? $cursor->format('Y-m-d H:00:00') : $cursor->toDateString();
            $buckets[$key] = ['label' => $hourly ? $cursor->format('M j, ga') : $cursor->format('M j'), 'open' => 0, 'click' => 0];
            $hourly ? $cursor->addHour() : $cursor->addDay();
        }
        foreach ($rows as $row) {
            $key = $hourly ? Carbon::parse($row->bucket)->format('Y-m-d H:00:00') : Carbon::parse($row->bucket)->toDateString();
            if (isset($buckets[$key])) {
                $buckets[$key][$row->type] = (int) $row->c;
            }
        }

        $links = EmailEvent::query()
            ->whereIn('message_id', $messageIds)
            ->where('type', 'click')
            ->selectRaw('url, COUNT(*) as total, COUNT(DISTINCT message_id) as unique_clicks')
            ->groupBy('url')
            ->orderByDesc('unique_clicks')
            ->take(20)
            ->get();

        // Inbox-provider breakdown (MySQL / MariaDB).
        $domains = DB::getDriverName() !== 'mysql' && DB::getDriverName() !== 'mariadb' ? collect() : Message::where('campaign_id', $campaign->id)
            ->whereIn('status', ['sent', 'bounced'])
            ->selectRaw("SUBSTRING_INDEX(email, '@', -1) as domain, COUNT(*) as sent, SUM(CASE WHEN opened_at IS NOT NULL THEN 1 ELSE 0 END) as opens, SUM(CASE WHEN clicked_at IS NOT NULL THEN 1 ELSE 0 END) as clicks, SUM(CASE WHEN status = 'bounced' THEN 1 ELSE 0 END) as bounces")
            ->groupBy('domain')
            ->orderByDesc('sent')
            ->take(8)
            ->get();

        $activity = EmailEvent::query()
            ->whereIn('message_id', $messageIds)
            ->with('message.contact')
            ->latest('created_at')
            ->take(15)
            ->get();

        // Sending progress: speed limit, provider pause and what "Retry failed / unsent" would re-queue.
        $open = $stats['queued'] + $stats['sending'];
        $perHour = MailThrottle::perHour() ?? max(1, (int) config('marketing.send_rate_per_minute')) * 60;
        $delivery = [
            'throttle' => MailThrottle::describe(),
            'paused_for' => MailThrottle::pausedFor(),
            'pause_reason' => MailThrottle::pauseReason(),
            'eta_minutes' => $open ? (int) ceil($open / $perHour * 60) : 0,
            'retry' => in_array($campaign->status, ['sending', 'sent'], true) ? SendingRecovery::retryableCounts($campaign) : null,
        ];

        return view('reports.campaign', [
            'campaign' => $campaign,
            'stats' => $stats,
            'delivery' => $delivery,
            'timeline' => array_values($buckets),
            'hourly' => $hourly,
            'links' => $links,
            'domains' => $domains,
            'activity' => $activity,
        ]);
    }

    public function recipients(Request $request, Campaign $campaign)
    {
        $filter = $request->input('filter', 'all');

        $messages = Message::with('contact')
            ->where('campaign_id', $campaign->id)
            ->when($filter === 'opened', fn ($q) => $q->whereNotNull('opened_at'))
            ->when($filter === 'not_opened', fn ($q) => $q->whereNull('opened_at')->where('status', 'sent'))
            ->when($filter === 'clicked', fn ($q) => $q->whereNotNull('clicked_at'))
            ->when($filter === 'bounced', fn ($q) => $q->where('status', 'bounced'))
            ->when($filter === 'unsubscribed', fn ($q) => $q->whereNotNull('unsubscribed_at'))
            ->when($filter === 'failed', fn ($q) => $q->where('status', 'failed'))
            ->when($request->input('q'), fn ($q, $term) => $q->where('email', 'like', '%'.$term.'%'))
            ->orderByDesc('opens_count')
            ->orderBy('id')
            ->paginate(50)
            ->withQueryString();

        return view('reports.recipients', compact('campaign', 'messages', 'filter'));
    }

    public function export(Campaign $campaign): StreamedResponse
    {
        $filename = str($campaign->name)->slug().'-report-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($campaign) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Email', 'First name', 'Last name', 'Status', 'Sent at', 'Opens', 'First opened', 'Clicks', 'First clicked', 'Bounced', 'Unsubscribed']);

            Message::with('contact')->where('campaign_id', $campaign->id)->chunkById(1000, function ($messages) use ($out) {
                foreach ($messages as $m) {
                    \App\Services\CsvSafe::put($out, [
                        $m->email, $m->contact?->first_name, $m->contact?->last_name, $m->status,
                        $m->sent_at?->toDateTimeString(), $m->opens_count, $m->opened_at?->toDateTimeString(),
                        $m->clicks_count, $m->clicked_at?->toDateTimeString(),
                        $m->bounced_at ? 'yes' : '', $m->unsubscribed_at ? 'yes' : '',
                    ]);
                }
            });
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function automation(Automation $automation)
    {
        $automation->load(['audience', 'steps']);

        $overall = Message::statsFor(Message::query()->whereIn('automation_step_id', $automation->steps->pluck('id')));
        $steps = $automation->steps->map(function ($step) {
            $step->setAttribute('report', $step->type === 'email' ? Message::statsFor(Message::query()->where('automation_step_id', $step->id)) : null);

            return $step;
        });

        $runCounts = AutomationRun::where('automation_id', $automation->id)
            ->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');

        $recentRuns = AutomationRun::with('contact')->where('automation_id', $automation->id)->latest()->take(25)->get();

        return view('reports.automation', compact('automation', 'overall', 'steps', 'runCounts', 'recentRuns'));
    }
}
