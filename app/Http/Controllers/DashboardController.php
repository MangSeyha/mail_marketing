<?php

namespace App\Http\Controllers;

use App\Models\Audience;
use App\Models\Automation;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Message;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $since = now()->subDays(29)->startOfDay();

        $totals = [
            'audiences' => Audience::count(),
            'subscribed' => Contact::where('status', 'subscribed')->count(),
            'new_30d' => Contact::where('status', 'subscribed')->where('subscribed_at', '>=', $since)->count(),
            'unsubscribed_30d' => Contact::where('status', 'unsubscribed')->where('unsubscribed_at', '>=', $since)->count(),
            'campaigns_sent' => Campaign::where('status', 'sent')->count(),
            'automations_active' => Automation::where('status', 'active')->count(),
        ];

        $stats30 = Message::statsFor(Message::query()->where('sent_at', '>=', $since));

        // Daily subscriber growth for the last 30 days.
        $growthRows = Contact::query()
            ->where('subscribed_at', '>=', $since)
            ->selectRaw('DATE(subscribed_at) as d, COUNT(*) as c')
            ->groupBy(DB::raw('DATE(subscribed_at)'))
            ->pluck('c', 'd');

        $growth = collect(range(0, 29))->map(function ($i) use ($since, $growthRows) {
            $day = $since->copy()->addDays($i)->toDateString();

            return ['date' => Carbon::parse($day)->format('M j'), 'count' => (int) ($growthRows[$day] ?? 0)];
        });

        $recentCampaigns = Campaign::with('audience')
            ->whereIn('status', ['sent', 'sending'])
            ->latest('sent_at')
            ->take(5)
            ->get()
            ->each(fn (Campaign $c) => $c->setAttribute('report', $c->stats()));

        $upcoming = Campaign::with('audience')->where('status', 'scheduled')->orderBy('scheduled_at')->take(5)->get();
        $drafts = Campaign::with('audience')->where('status', 'draft')->latest('updated_at')->take(5)->get();

        return view('dashboard.index', compact('totals', 'stats30', 'growth', 'recentCampaigns', 'upcoming', 'drafts'));
    }
}
