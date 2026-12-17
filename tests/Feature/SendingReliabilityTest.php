<?php

namespace Tests\Feature;

use App\Jobs\SendCampaign;
use App\Jobs\SendConfirmationEmail;
use App\Jobs\SendMessage;
use App\Models\Audience;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Message;
use App\Models\User;
use App\Services\EmailRenderer;
use App\Services\MailThrottle;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Emails are never silently dropped: stuck sends recover, backlogs don't expire, failures can be retried. */
class SendingReliabilityTest extends TestCase
{
    use RefreshDatabase;

    private Audience $audience;

    protected function setUp(): void
    {
        parent::setUp();
        $this->audience = Audience::create([
            'name' => 'Newsletter', 'from_name' => 'Team', 'from_email' => 'team@example.com',
            'company' => 'teamitcambodia', 'address' => 'Phnom Penh',
        ]);
    }

    private function sentMessages()
    {
        return app('mailer')->getSymfonyTransport()->messages();
    }

    private function campaign(string $status = 'sending', array $attrs = []): Campaign
    {
        return Campaign::create($attrs + [
            'audience_id' => $this->audience->id, 'name' => 'News', 'subject' => 'Hi',
            'html' => EmailRenderer::render(EmailRenderer::defaultDesign()), 'status' => $status,
            'sending_started_at' => now()->subHours(2), 'sent_at' => now()->subHours(2),
        ]);
    }

    private function message(Campaign $campaign, string $status, string $email = null, string $contactStatus = 'subscribed'): Message
    {
        $email ??= uniqid('c').'@example.com';
        $contact = Contact::create(['audience_id' => $this->audience->id, 'email' => $email, 'status' => $contactStatus, 'source' => 'import']);

        return Message::create(['campaign_id' => $campaign->id, 'contact_id' => $contact->id, 'email' => $email, 'status' => $status]);
    }

    /** Sets columns without Eloquent touching updated_at. */
    private function setRow(Message $m, array $values): void
    {
        DB::table('messages')->where('id', $m->id)->update($values);
    }

    public function test_a_send_left_stuck_by_a_killed_worker_is_taken_over_and_delivered(): void
    {
        $campaign = $this->campaign();
        $stale = $this->message($campaign, 'sending');
        $this->setRow($stale, ['claimed_at' => now()->subMinutes(20)]);
        $legacy = $this->message($campaign, 'sending');               // stuck before claimed_at existed
        $this->setRow($legacy, ['claimed_at' => null, 'updated_at' => now()->subHour()]);

        SendMessage::dispatchSync($stale->id);
        SendMessage::dispatchSync($legacy->id);

        foreach ([$stale, $legacy] as $m) {
            $m->refresh();
            $this->assertSame('sent', $m->status);
            $this->assertSame(1, $m->interrupted_count);
            $this->assertNull($m->claimed_at);
        }
        $this->assertCount(2, $this->sentMessages());
        $this->assertSame('sent', $campaign->fresh()->status);
    }

    public function test_a_send_in_progress_elsewhere_is_not_sent_twice(): void
    {
        $campaign = $this->campaign();
        $busy = $this->message($campaign, 'sending');
        $this->setRow($busy, ['claimed_at' => now()->subMinute()]);

        SendMessage::dispatchSync($busy->id);

        $this->assertSame('sending', $busy->fresh()->status);
        $this->assertCount(0, $this->sentMessages());
    }

    public function test_an_email_interrupted_too_often_is_failed_not_looped(): void
    {
        $campaign = $this->campaign();
        $m = $this->message($campaign, 'sending');
        $this->setRow($m, ['claimed_at' => now()->subMinutes(30), 'interrupted_count' => 2]);

        SendMessage::dispatchSync($m->id);

        $m->refresh();
        $this->assertSame('failed', $m->status);
        $this->assertSame(3, $m->interrupted_count);
        $this->assertStringContainsString('interrupted 3 times', $m->error);
        $this->assertCount(0, $this->sentMessages());
    }

    public function test_recover_command_requeues_stuck_and_jobless_emails_and_closes_finished_campaigns(): void
    {
        config(['marketing.mail_connection' => 'mail']);   // database queue, so jobs can be inspected
        $campaign = $this->campaign();
        $stuck = $this->message($campaign, 'sending');
        $this->setRow($stuck, ['claimed_at' => now()->subMinutes(15)]);
        $orphan = $this->message($campaign, 'queued');
        $this->setRow($orphan, ['updated_at' => now()->subHour()]);
        $waiting = $this->message($campaign, 'queued');
        $this->setRow($waiting, ['updated_at' => now()->subHour()]);
        Queue::connection('mail')->push(new SendMessage($waiting->id));   // has a real job: leave alone
        $fresh = $this->message($campaign, 'sending');
        $this->setRow($fresh, ['claimed_at' => now()->subMinute()]);

        $done = $this->campaign('sending', ['name' => 'Done', 'recipients_count' => 1]);
        $this->message($done, 'sent');

        Queue::fake();
        $this->artisan('messages:recover-stuck', ['--dry-run' => true])->expectsOutputToContain('1 would be re-queued')->assertSuccessful();
        $this->assertSame('sending', $stuck->fresh()->status);
        Queue::assertNothingPushed();

        $this->artisan('messages:recover-stuck')->assertSuccessful();

        $this->assertSame('queued', $stuck->fresh()->status);
        $this->assertSame(1, $stuck->fresh()->interrupted_count);
        $this->assertSame('sending', $fresh->fresh()->status);
        $pushed = Queue::pushed(SendMessage::class)->map(fn ($job) => $job->messageId)->sort()->values()->all();
        $this->assertSame([$stuck->id, $orphan->id], $pushed);
        Queue::assertPushed(SendMessage::class, fn ($job) => $job->connection === 'mail' && $job->queue === 'mail');
        $this->assertSame('sent', $done->fresh()->status);
        $this->assertSame('sending', $campaign->fresh()->status);
    }

    public function test_recovery_is_scheduled_every_five_minutes(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'messages:recover-stuck'));

        $this->assertNotNull($event);
        $this->assertSame('*/5 * * * *', $event->expression);
    }

    public function test_a_long_backlog_does_not_drop_recipients_while_the_campaign_is_sending(): void
    {
        $job = (new SendMessage(1))->delay(now()->addHours(30));
        $this->assertTrue(Carbon::instance($job->retryUntil())->between(now()->addHours(30)->addDays(7)->subMinute(), now()->addHours(30)->addDays(7)->addMinute()));

        $campaign = $this->campaign();
        $m = $this->message($campaign, 'queued');
        Queue::fake();

        (new SendMessage($m->id))->failed(new MaxAttemptsExceededException('App\Jobs\SendMessage has been attempted too many times.'));

        $this->assertSame('queued', $m->fresh()->status);
        Queue::assertPushed(SendMessage::class, fn ($job) => $job->messageId === $m->id);

        // A real delivery error, or a campaign that is no longer sending, still fails the email.
        $cancelled = $this->campaign('cancelled');
        $m2 = $this->message($cancelled, 'queued');
        (new SendMessage($m2->id))->failed(new MaxAttemptsExceededException('timed out'));
        $this->assertSame('failed', $m2->fresh()->status);

        $m3 = $this->message($campaign, 'queued');
        (new SendMessage($m3->id))->failed(new \RuntimeException('550 No such user'));
        $this->assertSame('failed', $m3->fresh()->status);
    }

    public function test_retry_button_requeues_failed_emails_of_subscribed_contacts(): void
    {
        $campaign = $this->campaign('sent');
        $failed = $this->message($campaign, 'failed', 'retry-me@example.com');
        $this->setRow($failed, ['error' => 'App\Jobs\SendMessage has been attempted too many times.']);
        $gone = $this->message($campaign, 'failed', 'left@example.com', 'unsubscribed');
        $this->message($campaign, 'sent', 'done@example.com');

        $this->artisan('campaigns:retry', ['campaign' => $campaign->id, '--dry-run' => true])
            ->expectsOutputToContain('1 email(s) would be re-queued')->assertSuccessful();
        $this->assertSame('failed', $failed->fresh()->status);

        $this->actingAs(User::factory()->create())
            ->post(route('campaigns.retry', $campaign))
            ->assertSessionHas('status', fn ($s) => str_contains($s, '1 email(s) queued again'));

        // The test queue runs jobs immediately: the email goes out and the campaign is done again.
        $this->assertSame('sent', $failed->fresh()->status);
        $this->assertSame('failed', $gone->fresh()->status);
        $this->assertCount(1, $this->sentMessages());
        $this->assertSame('retry-me@example.com', $this->sentMessages()->first()->getOriginalMessage()->getTo()[0]->getAddress());
        $this->assertSame('sent', $campaign->fresh()->status);

        $this->post(route('campaigns.retry', $this->campaign('cancelled')))->assertSessionHasErrors('retry');
        $this->artisan('campaigns:retry', ['campaign' => 999999])->assertFailed();
    }

    public function test_mail_jobs_use_their_own_connection_with_timeouts(): void
    {
        config(['marketing.mail_connection' => 'mail']);   // the default outside tests (tests run mail jobs with sync)

        foreach ([new SendMessage(1), new SendConfirmationEmail(1)] as $job) {
            $this->assertSame('mail', $job->connection);
            $this->assertSame('mail', $job->queue);
            $this->assertSame(60, $job->timeout);
        }
        $this->assertNull((new SendCampaign(1))->connection);   // long job stays on the default connection
        $this->assertSame(3600, (new SendCampaign(1))->timeout);

        $this->assertSame('database', config('queue.connections.mail.driver'));
        $this->assertSame(120, config('queue.connections.mail.retry_after'));
        $this->assertGreaterThan(60, config('queue.connections.mail.retry_after'));
        $this->assertSame(30, config('mail.mailers.smtp.timeout'));
        $this->assertNotNull(config('mail.mailers.log'), 'Laravel\'s other mailers are still there');
    }

    public function test_report_page_shows_delivery_counts_pause_and_retry(): void
    {
        $campaign = $this->campaign('sending', ['recipients_count' => 4]);
        $this->message($campaign, 'queued');
        $this->message($campaign, 'sending');
        $this->message($campaign, 'sent');
        $this->message($campaign, 'failed');
        MailThrottle::pause('550 Domain teamitcambodia.com has exceeded the max emails per hour (50/50)');

        $this->actingAs(User::factory()->create())
            ->get(route('reports.campaign', $campaign))
            ->assertOk()
            ->assertSee('Delivery')
            ->assertSee('Sending now')
            ->assertSee('2 of 4 done')
            ->assertSee('paused for')
            ->assertSee('exceeded the max emails per hour', false)
            ->assertSee('Retry failed / unsent (1)');

        MailThrottle::resume();
    }

    private function fakeCronRuns(int $every, int $lastAgo = 10): void
    {
        $t = time() - $lastAgo;
        Cache::put('scheduler:runs', [$t - 4 * $every, $t - 3 * $every, $t - 2 * $every, $t - $every, $t], 3600);
    }

    public function test_check_production_fails_when_five_minute_cron_has_a_short_worker(): void
    {
        config(['marketing.queue_via_scheduler' => true, 'marketing.scheduler_worker_seconds' => 50]);
        $this->fakeCronRuns(300);

        $this->artisan('marketing:check-production')
            ->expectsOutputToContain('FAIL Cron runs schedule:run about every 5 min but the email worker stops after 50 s, so sending is idle most of the time - set MARKETING_SCHEDULER_WORKER_SECONDS=270');
    }

    public function test_check_production_accepts_five_minute_cron_with_long_worker(): void
    {
        config(['marketing.queue_via_scheduler' => true, 'marketing.scheduler_worker_seconds' => 270]);
        $this->fakeCronRuns(300);

        $this->artisan('marketing:check-production')
            ->expectsOutputToContain('PASS Cron runs schedule:run about every 5 min and the email worker keeps running 270 s');
    }

    public function test_check_production_accepts_five_minute_cron_with_supervisor_workers(): void
    {
        config(['marketing.queue_via_scheduler' => false, 'marketing.scheduler_worker_seconds' => 50]);
        $this->fakeCronRuns(300);

        $this->artisan('marketing:check-production')
            ->expectsOutputToContain('PASS Cron runs schedule:run about every 5 min (queue workers run on their own');
    }

    public function test_check_production_cron_every_minute_and_stopped_cron(): void
    {
        $this->fakeCronRuns(60);
        $this->artisan('marketing:check-production')
            ->expectsOutputToContain('PASS Cron runs schedule:run every minute');

        config(['marketing.queue_via_scheduler' => true, 'marketing.scheduler_worker_seconds' => 270]);
        $this->fakeCronRuns(300, lastAgo: 1200);
        $this->artisan('marketing:check-production')
            ->expectsOutputToContain('The scheduler last ran 20 min ago');
    }

    public function test_scheduler_lock_outlives_a_long_worker(): void
    {
        config(['marketing.queue_via_scheduler' => true, 'marketing.scheduler_worker_seconds' => 600]);
        require base_path('routes/console.php');

        $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->first(fn ($e) => str_contains($e->command ?? '', '--max-time=600 --sleep=3'));

        $this->assertNotNull($event);
        $this->assertSame(12, $event->expiresAt);
    }
}
