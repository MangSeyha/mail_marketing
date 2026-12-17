<?php

namespace App\Http\Controllers;

use App\Jobs\SendCampaign;
use App\Models\Audience;
use App\Models\Campaign;
use App\Models\Message;
use App\Models\Segment;
use App\Models\Tag;
use App\Models\Template;
use App\Services\EmailRenderer;
use App\Services\PublicUrl;
use App\Services\SendingRecovery;
use App\Services\TestEmailSender;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CampaignController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->input('status');

        $campaigns = Campaign::with('audience')
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($request->input('q'), fn ($q, $term) => $q->where(fn ($w) => $w->where('name', 'like', "%{$term}%")->orWhere('subject', 'like', "%{$term}%")))
            ->orderByRaw("CASE status WHEN 'sending' THEN 0 WHEN 'scheduled' THEN 1 WHEN 'draft' THEN 2 ELSE 3 END")
            ->latest('updated_at')
            ->paginate(25)
            ->withQueryString();

        $campaigns->getCollection()->each(function (Campaign $c) {
            if (in_array($c->status, ['sent', 'sending'], true)) {
                $c->setAttribute('report', $c->stats());
            }
        });

        $counts = Campaign::selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');

        return view('campaigns.index', compact('campaigns', 'counts', 'status'));
    }

    public function create()
    {
        $audiences = Audience::orderBy('name')->get();
        if ($audiences->isEmpty()) {
            return redirect()->route('audiences.create')->with('status', 'Create an audience first — campaigns are sent to an audience.');
        }

        return view('campaigns.create', [
            'audiences' => $audiences,
            'templates' => Template::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'audience_id' => ['required', 'exists:audiences,id'],
            'template_id' => ['nullable', 'exists:templates,id'],
        ]);

        $audience = Audience::findOrFail($data['audience_id']);
        $template = ! empty($data['template_id']) ? Template::find($data['template_id']) : null;
        $design = $template?->design ?: EmailRenderer::defaultDesign();

        $campaign = Campaign::create([
            'name' => $data['name'],
            'audience_id' => $audience->id,
            'user_id' => $request->user()->id,
            'from_name' => $audience->from_name,
            'from_email' => $audience->from_email,
            'reply_to' => $audience->reply_to,
            'design' => $design,
            'html' => EmailRenderer::render($design),
            'status' => 'draft',
        ]);

        return redirect()->route('campaigns.edit', $campaign)->with('status', 'Campaign created. Fill in the details, then design your email.');
    }

    public function show(Campaign $campaign)
    {
        if (in_array($campaign->status, ['sent', 'sending'], true)) {
            return redirect()->route('reports.campaign', $campaign);
        }

        $campaign->load(['audience', 'segment', 'tag']);

        return view('campaigns.show', [
            'campaign' => $campaign,
            'recipients' => $campaign->recipientsQuery()->count(),
            'problems' => $campaign->readinessProblems(),
            'privateImages' => PublicUrl::privateImages($campaign->html),
        ]);
    }

    public function review(Campaign $campaign)
    {
        return redirect()->route('campaigns.show', $campaign);
    }

    public function edit(Campaign $campaign)
    {
        abort_unless($campaign->isEditable(), 403, 'This campaign was already sent.');

        return view('campaigns.edit', [
            'campaign' => $campaign,
            'audiences' => Audience::orderBy('name')->get(),
            'segments' => Segment::orderBy('name')->get(['id', 'audience_id', 'name']),
            'tags' => Tag::orderBy('name')->get(['id', 'audience_id', 'name']),
        ]);
    }

    public function update(Request $request, Campaign $campaign)
    {
        abort_unless($campaign->isEditable(), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'audience_id' => ['required', 'exists:audiences,id'],
            'segment_id' => ['nullable', Rule::exists('segments', 'id')->where('audience_id', $request->input('audience_id'))],
            'tag_id' => ['nullable', Rule::exists('tags', 'id')->where('audience_id', $request->input('audience_id'))],
            'subject' => ['nullable', 'string', 'max:190'],
            'preview_text' => ['nullable', 'string', 'max:190'],
            'from_name' => ['nullable', 'string', 'max:150'],
            'from_email' => ['nullable', 'email', 'max:190'],
            'reply_to' => ['nullable', 'email', 'max:190'],
            'track_opens' => ['boolean'],
            'track_clicks' => ['boolean'],
        ]);
        $data['track_opens'] = $request->boolean('track_opens');
        $data['track_clicks'] = $request->boolean('track_clicks');

        $campaign->update($data);

        // Keep pre-header in sync with rendered HTML.
        if ($campaign->design) {
            $campaign->update(['html' => EmailRenderer::render($campaign->design, $campaign->preview_text)]);
        }

        return $request->input('next') === 'design'
            ? redirect()->route('builder.edit', ['campaign', $campaign->id])
            : redirect()->route('campaigns.show', $campaign)->with('status', 'Campaign saved.');
    }

    public function destroy(Campaign $campaign)
    {
        abort_if($campaign->status === 'sending', 403, 'Cancel the campaign before deleting it.');
        $campaign->delete();

        return redirect()->route('campaigns.index')->with('status', 'Campaign deleted.');
    }

    public function send(Campaign $campaign)
    {
        $campaign->load('audience');
        if ($problems = $campaign->readinessProblems()) {
            return back()->withErrors(['send' => implode(' ', $problems)]);
        }

        $updated = Campaign::whereKey($campaign->id)->whereIn('status', ['draft', 'scheduled'])->update([
            'status' => 'sending',
            'scheduled_at' => null,
            'sending_started_at' => now(),
            'sent_at' => now(),
        ]);

        if ($updated) {
            SendCampaign::dispatch($campaign->id);
        }

        return redirect()->route('reports.campaign', $campaign)->with('status', 'Your campaign is on its way! 🚀 Stats will update as emails are delivered.');
    }

    /** Send "[Test]" copies to a few addresses from the review page, before the real send. */
    public function sendTest(Request $request, Campaign $campaign, TestEmailSender $tester)
    {
        abort_unless($campaign->isEditable(), 403, 'This campaign was already sent.');

        $data = $request->validate(['test_emails' => ['required', 'string', 'max:1000']], [
            'test_emails.required' => 'Enter at least one email address for the test.',
        ]);

        [$emails, $invalid] = TestEmailSender::parse($data['test_emails']);
        if ($invalid->isNotEmpty()) {
            return back()->withInput()->withErrors(['test_emails' => 'Invalid email: '.$invalid->implode(', ')]);
        }
        if ($emails->isEmpty()) {
            return back()->withInput()->withErrors(['test_emails' => 'Enter at least one email address for the test.']);
        }

        $campaign->load('audience');
        $missing = array_intersect($campaign->readinessProblems(), ['Add a subject line.', 'Design the email content.', 'Set a from email address.']);
        if ($missing) {
            return back()->withInput()->withErrors(['test_emails' => 'Before sending a test: '.implode(' ', $missing)]);
        }

        try {
            $tester->send($emails, (string) $campaign->subject, $campaign->html, $campaign->audience, $campaign->fromEmail(), $campaign->fromName(), $campaign->replyTo());
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput()->withErrors(['test_emails' => 'Test email could not be sent: '.Str::limit($e->getMessage(), 200)]);
        }

        // Remember the addresses for next time.
        $request->session()->put('campaign_test_emails', $emails->implode(', '));

        $status = 'Test email sent to '.$emails->implode(', ').'. Check the inbox, then send to everyone when it looks right.';
        if (config('mail.default') === 'log') {
            $status = 'Test email written to storage/logs/laravel.log (MAIL_MAILER=log, so nothing is actually delivered). Set up a real mailer in .env to receive it in an inbox.';
        }

        return back()->with('status', $status);
    }

    public function schedule(Request $request, Campaign $campaign)
    {
        abort_unless($campaign->isEditable(), 403);
        $campaign->load('audience');

        if ($problems = $campaign->readinessProblems()) {
            return back()->withErrors(['send' => implode(' ', $problems)]);
        }

        $data = $request->validate(['scheduled_at' => ['required', 'date']]);
        $when = Carbon::parse($data['scheduled_at'], config('app.timezone'));

        if ($when->isPast()) {
            return back()->withErrors(['scheduled_at' => 'Pick a time in the future.']);
        }

        $campaign->update(['status' => 'scheduled', 'scheduled_at' => $when]);

        return back()->with('status', 'Scheduled for '.$when->format('D, M j Y \a\t g:i A').'.');
    }

    public function unschedule(Campaign $campaign)
    {
        Campaign::whereKey($campaign->id)->where('status', 'scheduled')->update(['status' => 'draft', 'scheduled_at' => null]);

        return back()->with('status', 'Campaign unscheduled — it is a draft again.');
    }

    public function cancel(Campaign $campaign)
    {
        if ($campaign->status === 'sending') {
            $skipped = Message::where('campaign_id', $campaign->id)->where('status', 'queued')
                ->update(['status' => 'failed', 'error' => 'Campaign cancelled.']);
            $campaign->update(['status' => 'cancelled']);

            return back()->with('status', "Sending cancelled. {$skipped} unsent email(s) were stopped.");
        }

        return back();
    }

    /** "Retry failed / unsent": puts failed, stuck and job-less emails back on the queue. */
    public function retry(Campaign $campaign)
    {
        if (! in_array($campaign->status, ['sending', 'sent'], true)) {
            return back()->withErrors(['retry' => 'Only a campaign that is sending or was sent can be retried.']);
        }

        $c = SendingRecovery::retryCampaign($campaign);
        if ($c['total'] === 0) {
            return back()->with('status', 'Nothing to retry: no failed or unsent emails (unsubscribed contacts are never retried).');
        }

        return back()->with('status', "{$c['total']} email(s) queued again ({$c['failed']} failed, {$c['stuck']} stuck, {$c['orphans']} without a job). "
            .'They go out at the normal sending speed.');
    }

    public function duplicate(Campaign $campaign)
    {
        $copy = $campaign->replicate(['status', 'scheduled_at', 'sending_started_at', 'sent_at', 'recipients_count']);
        $copy->name = $campaign->name.' (copy)';
        $copy->status = 'draft';
        $copy->recipients_count = 0;
        $copy->user_id = auth()->id();
        $copy->save();

        return redirect()->route('campaigns.edit', $copy)->with('status', 'Campaign duplicated.');
    }

    /** JSON: how many subscribed contacts match audience/segment/tag. */
    public function recipientsCount(Request $request, Campaign $campaign)
    {
        $probe = new Campaign([
            'audience_id' => (int) $request->input('audience_id', $campaign->audience_id),
            'segment_id' => $request->integer('segment_id') ?: null,
            'tag_id' => $request->integer('tag_id') ?: null,
        ]);

        return response()->json(['count' => $probe->recipientsQuery()->count()]);
    }
}
