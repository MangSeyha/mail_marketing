<?php

namespace Tests\Feature;

use App\Models\Audience;
use App\Models\Automation;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Segment;
use App\Models\Tag;
use App\Models\User;
use App\Jobs\SendMessage;
use App\Services\EmailRenderer;
use App\Services\EmailSender;
use App\Services\EmailTypoChecker;
use App\Services\MailThrottle;
use App\Services\MessageComposer;
use App\Services\PublicUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class PlatformTest extends TestCase
{
    use RefreshDatabase;

    private function sentMessages()
    {
        return app('mailer')->getSymfonyTransport()->messages();
    }

    private function audience(array $attrs = []): Audience
    {
        return Audience::create($attrs + [
            'name' => 'Newsletter',
            'from_name' => 'Team',
            'from_email' => 'team@example.com',
            'company' => 'teamitcambodia',
            'address' => 'Phnom Penh',
        ]);
    }

    public function test_first_user_becomes_admin_and_registration_then_closes(): void
    {
        $this->get('/login')->assertRedirect('/register');

        $this->post('/register', [
            'name' => 'Admin', 'email' => 'admin@example.com',
            'password' => 'secret-pass', 'password_confirmation' => 'secret-pass',
        ])->assertRedirect('/dashboard');

        $this->assertTrue(User::first()->is_admin);
        $this->get('/dashboard')->assertOk()->assertSee('Subscribed contacts');

        auth()->logout();
        $this->get('/register')->assertForbidden();
    }

    public function test_renderer_and_composer_personalize_and_track(): void
    {
        $audience = $this->audience();
        $contact = Contact::create(['audience_id' => $audience->id, 'email' => 'sok@example.com', 'first_name' => 'Sok', 'status' => 'subscribed', 'source' => 'import']);
        $html = EmailRenderer::render(['blocks' => [
            ['type' => 'heading', 'text' => 'Hi {{first_name}}'],
            ['type' => 'text', 'html' => '<p onclick="x()">Read <a href="https://example.com/post">this</a><script>alert(1)</script></p>'],
        ]]);

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('onclick', $html);

        $message = Message::create(['contact_id' => $contact->id, 'email' => $contact->email]);
        $out = app(MessageComposer::class)->compose($message->load('contact.audience'), 'Hello {{first_name}}', $html);

        $this->assertSame('Hello Sok', $out['subject']);
        $this->assertStringContainsString('Hi Sok', $out['html']);
        $this->assertStringContainsString(route('track.open', $message->uuid), $out['html']);
        $this->assertStringNotContainsString('href="https://example.com/post"', $out['html']);
        $this->assertStringContainsString(route('public.unsubscribe', $message->uuid), $out['html']);
        $this->assertStringContainsString('Phnom Penh', $out['html']);
    }

    public function test_campaign_is_sent_to_subscribed_contacts_only_and_stats_update(): void
    {
        $user = User::factory()->create();
        $audience = $this->audience();
        foreach (['a@example.com' => 'subscribed', 'b@example.com' => 'subscribed', 'c@example.com' => 'unsubscribed'] as $email => $status) {
            Contact::create(['audience_id' => $audience->id, 'email' => $email, 'status' => $status, 'source' => 'import']);
        }
        $design = EmailRenderer::defaultDesign();
        $campaign = Campaign::create([
            'audience_id' => $audience->id, 'name' => 'Test', 'subject' => 'Hi {{first_name}}',
            'design' => $design, 'html' => EmailRenderer::render($design), 'status' => 'draft',
        ]);

        $this->actingAs($user)->post(route('campaigns.send', $campaign))->assertRedirect(route('reports.campaign', $campaign));

        $campaign->refresh();
        $this->assertSame('sent', $campaign->status);
        $this->assertSame(2, $campaign->recipients_count);
        $this->assertCount(2, $this->sentMessages());

        $sent = $this->sentMessages()->first()->getOriginalMessage();
        $this->assertStringContainsString('Hi there', $sent->getSubject());
        $this->assertNotNull($sent->getHeaders()->get('List-Unsubscribe'));

        // Open + click tracking
        $message = $campaign->messages()->first();
        $this->get(route('track.open', $message->uuid))->assertOk()->assertHeader('Content-Type', 'image/gif');
        $this->get(MessageComposer::clickUrl($message->uuid, 'https://example.com'))->assertRedirect('https://example.com');
        $this->get(route('track.click', ['uuid' => $message->uuid, 'u' => 'aHR0cHM6Ly9ldmlsLmNvbQ', 's' => 'bad']))->assertNotFound();

        $stats = $campaign->stats();
        $this->assertSame(2, $stats['delivered']);
        $this->assertSame(1, $stats['unique_opens']);
        $this->assertSame(1, $stats['unique_clicks']);
        $this->assertEquals(50.0, $stats['open_rate']);

        $this->actingAs($user)->get(route('reports.campaign', $campaign))->assertOk()->assertSee('Top links clicked');
    }

    public function test_test_email_goes_only_to_given_addresses_and_campaign_stays_draft(): void
    {
        $user = User::factory()->create();
        $audience = $this->audience();
        Contact::create(['audience_id' => $audience->id, 'email' => 'real@example.com', 'status' => 'subscribed', 'source' => 'import']);
        Contact::create(['audience_id' => $audience->id, 'email' => 'me@example.com', 'first_name' => 'Seyha', 'status' => 'subscribed', 'source' => 'import']);
        $design = EmailRenderer::defaultDesign();
        $campaign = Campaign::create([
            'audience_id' => $audience->id, 'name' => 'News', 'subject' => 'Hi {{first_name}}',
            'design' => $design, 'html' => EmailRenderer::render($design), 'status' => 'draft',
        ]);

        // Invalid address: nothing sent.
        $this->actingAs($user)->from(route('campaigns.show', $campaign))
            ->post(route('campaigns.test', $campaign), ['test_emails' => 'me@example.com, not-an-email'])
            ->assertRedirect(route('campaigns.show', $campaign))
            ->assertSessionHasErrors('test_emails');
        $this->assertCount(0, $this->sentMessages());

        // Valid: one email each, merge tags from the matching contact, "[Test]" prefix.
        $this->actingAs($user)->from(route('campaigns.show', $campaign))
            ->post(route('campaigns.test', $campaign), ['test_emails' => 'me@example.com; boss@example.com'])
            ->assertRedirect(route('campaigns.show', $campaign))
            ->assertSessionHasNoErrors();

        $sent = $this->sentMessages()->map(fn ($m) => $m->getOriginalMessage());
        $this->assertCount(2, $sent);
        $this->assertSame(['me@example.com', 'boss@example.com'], $sent->map(fn ($m) => $m->getTo()[0]->getAddress())->all());
        $this->assertSame('[Test] Hi Seyha', $sent[0]->getSubject());
        $this->assertSame('[Test] Hi Jane', $sent[1]->getSubject()); // not a contact: sample data

        // The real audience was not emailed and nothing was recorded.
        $this->assertSame('draft', $campaign->fresh()->status);
        $this->assertSame(0, $campaign->messages()->count());

        // The address is remembered on the review page.
        $this->get(route('campaigns.show', $campaign))->assertOk()->assertSee('me@example.com, boss@example.com');
    }

    public function test_hourly_rate_limit_spaces_emails_evenly(): void
    {
        config(['marketing.send_rate_per_hour' => 45]);

        $this->assertSame(80, MailThrottle::secondsBetween());
        $limit = MailThrottle::limit();
        $this->assertSame(1, $limit->maxAttempts);
        $this->assertSame(80, $limit->decaySeconds);

        // A job due in 20 hours must still be allowed to retry after it becomes due.
        $job = (new SendMessage(1))->delay(now()->addHours(20));
        $this->assertTrue(Carbon::instance($job->retryUntil())->greaterThan(now()->addHours(60)));

        config(['marketing.send_rate_per_hour' => 0]);
        $this->assertSame(0, MailThrottle::secondsBetween());
    }

    public function test_provider_hourly_limit_pauses_sending_without_dropping_the_email(): void
    {
        $audience = $this->audience();
        $contact = Contact::create(['audience_id' => $audience->id, 'email' => 'a@example.com', 'status' => 'subscribed', 'source' => 'import']);
        $campaign = Campaign::create([
            'audience_id' => $audience->id, 'name' => 'News', 'subject' => 'Hi',
            'html' => EmailRenderer::render(EmailRenderer::defaultDesign()), 'status' => 'sending',
        ]);
        $message = Message::create(['campaign_id' => $campaign->id, 'contact_id' => $contact->id, 'email' => $contact->email, 'status' => 'queued']);

        // Namecheap/Exim rejects with a 550 when the hourly cap is reached.
        $this->mock(EmailSender::class)->shouldReceive('send')->once()->andThrow(
            new TransportException('Expected response code "250" but got code "550", with message "550 Domain teamitcambodia.com has exceeded the max emails per hour (50/50 (100%)) allowed."', 550)
        );

        SendMessage::dispatchSync($message->id);

        $message->refresh();
        $this->assertSame('queued', $message->status, 'The email must wait for a retry, not be marked failed.');
        $this->assertStringContainsString('exceeded the max emails per hour', $message->error);
        $this->assertGreaterThan(0, MailThrottle::pausedFor());
        $this->assertSame('sending', $campaign->fresh()->status);

        // While paused, the job goes back on the queue without trying the mail server (send() is expected once only).
        SendMessage::dispatchSync($message->id);
        $this->assertSame('queued', $message->fresh()->status);

        // After the pause, it is delivered.
        MailThrottle::resume();
        $this->app->forgetInstance(EmailSender::class);
        $this->app->offsetUnset(EmailSender::class);
        SendMessage::dispatchSync($message->id);
        $this->assertSame('sent', $message->fresh()->status);
        $this->assertSame('sent', $campaign->fresh()->status);
        $this->assertCount(1, $this->sentMessages());
    }

    public function test_cancelled_campaign_does_not_send_remaining_messages(): void
    {
        $audience = $this->audience();
        $contact = Contact::create(['audience_id' => $audience->id, 'email' => 'a@example.com', 'status' => 'subscribed', 'source' => 'import']);
        $campaign = Campaign::create([
            'audience_id' => $audience->id, 'name' => 'News', 'subject' => 'Hi',
            'html' => EmailRenderer::render(EmailRenderer::defaultDesign()), 'status' => 'cancelled',
        ]);
        $message = Message::create(['campaign_id' => $campaign->id, 'contact_id' => $contact->id, 'email' => $contact->email, 'status' => 'queued']);

        SendMessage::dispatchSync($message->id);

        $this->assertSame('failed', $message->fresh()->status);
        $this->assertCount(0, $this->sentMessages());
    }

    public function test_typo_email_domains_are_detected(): void
    {
        foreach ([
            'jane@gamil.com' => 'jane@gmail.com',
            'jane@gmai.com' => 'jane@gmail.com',
            'jane@gmeil.com' => 'jane@gmail.com',
            'jane@gmail.c' => 'jane@gmail.com',
            'jane@gmail.co' => 'jane@gmail.com',
            'jane@gmail.con' => 'jane@gmail.com',
            'jane@icoud.com' => 'jane@icloud.com',
            'jane@iclod.com' => 'jane@icloud.com',
            'jane@yaho.com' => 'jane@yahoo.com',
            'jane@hotmial.com' => 'jane@hotmail.com',
            'jane@outlok.com' => 'jane@outlook.com',
            'Jane@GAMIL.com' => 'jane@gmail.com',
        ] as $typo => $fix) {
            $this->assertSame($fix, EmailTypoChecker::suggest($typo), $typo);
        }

        foreach ([
            'jane@gmail.com', 'jane@icloud.com', 'jane@yahoo.com', 'jane@yahoo.fr', 'jane@yahoo.com.kh',
            'jane@hotmail.co.uk', 'jane@mail.com', 'jane@email.com', 'jane@ymail.com', 'jane@mail.ru',
            'jane@live.com', 'jane@love.com', 'jane@teamitcambodia.com', 'jane@gmx.com', 'jane@me.com',
        ] as $ok) {
            $this->assertNull(EmailTypoChecker::suggest($ok), $ok);
        }
    }

    public function test_typo_emails_are_rejected_on_create_signup_and_import(): void
    {
        $user = User::factory()->create();
        $audience = $this->audience();

        // Manual create
        $this->actingAs($user)->post(route('audiences.contacts.store', $audience), ['email' => 'jane@gamil.com', 'status' => 'subscribed'])
            ->assertSessionHasErrors(['email' => 'This email looks mistyped. Did you mean jane@gmail.com?']);

        // Public signup form
        $this->postJson(route('public.subscribe', $audience->uuid), ['email' => 'bob@icoud.com'])->assertStatus(422)->assertJsonValidationErrors('email');
        $this->assertSame(0, Contact::count());

        // CSV import: typo rows are skipped and reported
        Storage::fake('local');
        Storage::disk('local')->put('imports/t.csv', "email,first_name\nok@gmail.com,Ok\ntypo@gmail.c,Typo\nother@gmeil.com,Other\n");
        $import = \App\Models\ContactImport::create([
            'audience_id' => $audience->id, 'file_path' => 'imports/t.csv', 'original_name' => 't.csv',
            'mapping' => ['email', 'first_name'], 'status' => 'pending',
        ]);
        \App\Jobs\ImportContacts::dispatchSync($import->id);

        $import->refresh();
        $this->assertSame('completed', $import->status);
        $this->assertSame(1, $import->created_count);
        $this->assertSame(2, $import->skipped_count);
        $this->assertStringContainsString('did you mean typo@gmail.com', implode(' ', $import->errors));
        $this->assertSame(['ok@gmail.com'], Contact::pluck('email')->all());
    }

    public function test_email_html_is_outlook_safe_and_khmer_friendly(): void
    {
        $html = EmailRenderer::render([
            'settings' => ['font' => 'Khmer UI, Noto Sans Khmer, Khmer Sangam MN, Arial, sans-serif'],
            'blocks' => [
                ['type' => 'text', 'html' => '<p>សួស្តី</p><ul><li>One</li></ul><h2>Title</h2><a href="https://x.com">x</a>'],
                ['type' => 'button', 'text' => 'Read the full post', 'url' => 'https://teamitcambodia.com', 'background' => '#032ea1', 'align' => 'center'],
                ['type' => 'social', 'align' => 'center', 'links' => ['website' => 'https://teamitcambodia.com', 'facebook' => 'https://facebook.com/x', 'instagram' => 'https://', 'youtube' => 'https://youtube.com/x', 'tiktok' => 'https://tiktok.com/@x', 'telegram' => 'https://t.me/x']],
                ['type' => 'columns', 'left_html' => '<p>L</p>', 'right_html' => '<p>R</p>'],
            ],
        ]);

        $stack = "'Khmer UI', 'Noto Sans Khmer', 'Khmer Sangam MN', Arial, sans-serif";
        $font = e($stack);

        // Font, colour, size and Khmer-safe line height on the elements themselves.
        $this->assertStringContainsString('<p style="margin:0 0 12px 0;font-family:'.$font.';color:#1f2937;font-size:16px;line-height:1.7;">សួស្តី</p>', $html);
        $this->assertMatchesRegularExpression('~<li style="[^"]*font-family:'.preg_quote($font, '~').'~', $html);
        $this->assertMatchesRegularExpression('~<h2 style="[^"]*font-family:'.preg_quote($font, '~').'[^"]*line-height:1.5~', $html);
        $this->assertMatchesRegularExpression('~<td class="col"[^>]*style="[^"]*font-family:'.preg_quote($font, '~').'~', $html);
        $this->assertStringContainsString('<a style="color:#1d4ed8;font-family:'.$font.';" href="https://x.com"', $html);
        // Outlook gets the first font Windows actually has.
        $this->assertStringContainsString("<!--[if mso]>\n<style>td,th,p,h1,h2,h3,h4,li,a,span,div,strong,em,b,i{font-family:'Khmer UI', Arial, sans-serif !important;}</style>", $html);

        // Bulletproof button: bgcolor + padding on the td, plain link inside.
        $this->assertMatchesRegularExpression('~<td align="center" valign="middle" bgcolor="#032ea1" style="background:#032ea1;border-radius:6px;padding:13px 26px;[^"]*"><a href="https://teamitcambodia.com"[^>]*>Read the full post</a></td>~', $html);
        $this->assertDoesNotMatchRegularExpression('~<a [^>]*padding:13px~', $html);

        // Social: one coloured td per link, "https://" placeholder skipped.
        foreach (['Website' => '#032ea1', 'Facebook' => '#1877f2', 'YouTube' => '#ff0000', 'TikTok' => '#000000', 'Telegram' => '#229ed9'] as $label => $color) {
            $this->assertMatchesRegularExpression('~<td class="pill" bgcolor="'.$color.'"[^>]*><a [^>]*color:#ffffff[^>]*>'.$label.'</a></td>~', $html, $label);
        }
        $this->assertStringNotContainsString('>Instagram<', $html);

        // Kantumruy Pro: web font link for capable clients, Khmer UI for Outlook.
        $kantumruy = EmailRenderer::render(['settings' => ['font' => 'Kantumruy Pro, Khmer UI, Noto Sans Khmer, Arial, sans-serif'], 'blocks' => []]);
        $this->assertStringContainsString('fonts.googleapis.com/css2?family=Kantumruy+Pro', $kantumruy);
        $this->assertStringContainsString("font-family:'Khmer UI', Arial, sans-serif !important", $kantumruy);

        // Khmer OS fonts: first choice everywhere, Google Fonts look-alike loaded, and Outlook
        // uses the Khmer OS font itself (installed on most Cambodian PCs) so it matches the design.
        foreach ([
            'Khmer OS Siemreap, Siemreap, Khmer UI, Noto Sans Khmer, Arial, sans-serif' => ["'Khmer OS Siemreap', Siemreap, 'Khmer UI'", 'family=Siemreap&amp;display=swap', 'Khmer OS Siemreap'],
            'Khmer OS Siemreap-Kh Auto, Khmer OS Siemreap, Siemreap, Khmer UI, Noto Sans Khmer, Arial, sans-serif' => ["'Khmer OS Siemreap-Kh Auto', 'Khmer OS Siemreap'", 'family=Siemreap&amp;display=swap', 'Khmer OS Siemreap-Kh Auto'],
            'Khmer OS Battambang, Battambang, Khmer UI, Noto Sans Khmer, Arial, sans-serif' => ["'Khmer OS Battambang', Battambang", 'family=Battambang:wght@400;700', 'Khmer OS Battambang'],
            'Khmer OS Battambang-Kh Auto, Khmer OS Battambang, Battambang, Khmer UI, Noto Sans Khmer, Arial, sans-serif' => ["'Khmer OS Battambang-Kh Auto', 'Khmer OS Battambang'", 'family=Battambang:wght@400;700', 'Khmer OS Battambang-Kh Auto'],
            'Khmer OS Muol Light, Moul, Khmer UI, Noto Sans Khmer, Arial, sans-serif' => ["'Khmer OS Muol Light', Moul", 'family=Moul&amp;display=swap', 'Khmer OS Muol Light'],
        ] as $stack => [$expectedStack, $expectedLink, $outlook]) {
            $this->assertSame($stack, EmailRenderer::normalize(['settings' => ['font' => $stack]])['settings']['font'], 'font survives normalize');
            $out = EmailRenderer::render(['settings' => ['font' => $stack], 'blocks' => [['type' => 'text', 'html' => '<p>សួស្តី</p>']]]);
            $this->assertStringContainsString(e($expectedStack), $out, $stack);
            $this->assertStringContainsString($expectedLink, $out, $stack);
            $this->assertStringContainsString("font-family:'{$outlook}', 'Khmer UI', Arial, sans-serif !important", $out, $stack);
        }
    }

    public function test_private_image_urls_are_detected(): void
    {
        foreach (['http://localhost:8000/storage/a.jpg', 'http://127.0.0.1:8000/a.png', 'http://192.168.1.5/a.png', 'http://[::1]/a.png', 'http://myapp.test/a.png'] as $u) {
            $this->assertTrue(PublicUrl::isPrivate($u), $u);
        }
        foreach (['https://teamitcambodia.com/email-images/a.jpg', 'https://cdn.example.com/a.png', '{{webview_url}}', ''] as $u) {
            $this->assertFalse(PublicUrl::isPrivate($u), $u);
        }

        $user = User::factory()->create();
        $design = ['blocks' => [['type' => 'image', 'src' => 'http://localhost:8000/storage/uploads/x.jpg']]];
        $campaign = Campaign::create([
            'audience_id' => $this->audience()->id, 'name' => 'Img', 'subject' => 'S', 'status' => 'draft',
            'design' => $design, 'html' => EmailRenderer::render($design),
        ]);
        $this->actingAs($user)->get(route('campaigns.show', $campaign))->assertOk()->assertSee('recipients won’t see them', false);
    }

    public function test_image_upload_uses_the_configured_public_disk(): void
    {
        Storage::fake('email_ftp', ['url' => 'https://teamitcambodia.com/email-images']);
        config(['marketing.image_disk' => 'email_ftp']);

        $this->actingAs(User::factory()->create())
            ->post(route('builder.upload'), ['image' => \Illuminate\Http\UploadedFile::fake()->image('photo.jpg')], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJson(['public' => true])
            ->assertJsonPath('url', fn ($url) => str_starts_with($url, 'https://teamitcambodia.com/email-images/uploads/'));
    }

    public function test_test_email_is_refused_for_sent_campaigns(): void
    {
        $user = User::factory()->create();
        $campaign = Campaign::create([
            'audience_id' => $this->audience()->id, 'name' => 'Old', 'subject' => 'S',
            'html' => EmailRenderer::render(EmailRenderer::defaultDesign()), 'status' => 'sent',
        ]);

        $this->actingAs($user)->post(route('campaigns.test', $campaign), ['test_emails' => 'me@example.com'])->assertForbidden();
        $this->assertCount(0, $this->sentMessages());
    }

    public function test_one_click_unsubscribe_and_bounce_webhook(): void
    {
        $audience = $this->audience();
        $contact = Contact::create(['audience_id' => $audience->id, 'email' => 'x@example.com', 'status' => 'subscribed', 'source' => 'import']);
        $message = Message::create(['contact_id' => $contact->id, 'email' => $contact->email, 'status' => 'sent', 'sent_at' => now()]);

        $this->get(route('public.unsubscribe', $message->uuid))->assertOk()->assertSee('Yes, unsubscribe me');
        $this->assertSame('subscribed', $contact->fresh()->status); // GET must not unsubscribe (link scanners)

        $this->post(route('public.unsubscribe.store', $message->uuid))->assertOk();
        $this->assertSame('unsubscribed', $contact->fresh()->status);

        $other = Contact::create(['audience_id' => $audience->id, 'email' => 'bad@example.com', 'status' => 'subscribed', 'source' => 'import']);
        $this->postJson('/webhooks/generic/wrong', [])->assertForbidden();
        $this->postJson('/webhooks/generic/test-secret-0123456789abcdef', ['events' => [['type' => 'bounce', 'email' => 'bad@example.com']]])->assertOk();
        $this->assertSame('cleaned', $other->fresh()->status);
    }

    public function test_segments_filter_contacts(): void
    {
        $audience = $this->audience();
        $vip = Tag::create(['audience_id' => $audience->id, 'name' => 'VIP']);
        $a = Contact::create(['audience_id' => $audience->id, 'email' => 'a@gmail.com', 'status' => 'subscribed', 'source' => 'import']);
        Contact::create(['audience_id' => $audience->id, 'email' => 'b@yahoo.com', 'status' => 'subscribed', 'source' => 'import']);
        $a->tags()->attach($vip->id);

        $segment = Segment::create(['audience_id' => $audience->id, 'name' => 'Gmail VIPs', 'match' => 'all', 'conditions' => [
            ['field' => 'email', 'operator' => 'ends_with', 'value' => 'gmail.com'],
            ['field' => 'tag', 'operator' => 'has', 'value' => $vip->id],
        ]]);
        $this->assertSame(['a@gmail.com'], $segment->contactsQuery()->pluck('email')->all());

        $segment->update(['match' => 'any', 'conditions' => [
            ['field' => 'email', 'operator' => 'contains', 'value' => 'yahoo'],
            ['field' => 'tag', 'operator' => 'has', 'value' => $vip->id],
        ]]);
        $this->assertSame(2, $segment->fresh()->contactsQuery()->count());
    }

    public function test_welcome_automation_runs_through_wait_step(): void
    {
        $audience = $this->audience();
        $design = EmailRenderer::defaultDesign();
        $automation = Automation::create(['audience_id' => $audience->id, 'name' => 'Welcome', 'trigger' => 'subscribed', 'status' => 'active']);
        $automation->steps()->createMany([
            ['position' => 0, 'type' => 'email', 'subject' => 'Welcome!', 'design' => $design, 'html' => EmailRenderer::render($design)],
            ['position' => 1, 'type' => 'wait', 'config' => ['amount' => 2, 'unit' => 'days']],
            ['position' => 2, 'type' => 'email', 'subject' => 'Day 2', 'design' => $design, 'html' => EmailRenderer::render($design)],
        ]);

        // Subscribe through the public signup form.
        $this->post(route('public.subscribe', $audience->uuid), ['email' => 'new@example.com', 'first_name' => 'Dara'])->assertOk();

        $this->assertCount(1, $this->sentMessages());
        $run = $automation->runs()->first();
        $this->assertSame('active', $run->status);
        $this->assertSame(2, $run->position);

        $this->travel(3)->days();
        $this->artisan('automations:run')->assertSuccessful();

        $this->assertCount(2, $this->sentMessages());
        $this->assertSame('completed', $run->fresh()->status);
    }

    public function test_double_opt_in_keeps_contact_pending_until_confirmed(): void
    {
        $audience = $this->audience(['double_opt_in' => true]);
        $this->post(route('public.subscribe', $audience->uuid), ['email' => 'p@example.com'])->assertOk()->assertSee('check your inbox');

        $contact = Contact::where('email', 'p@example.com')->first();
        $this->assertSame('pending', $contact->status);
        $this->assertCount(1, $this->sentMessages());

        // Opening the link (as a link scanner would) must not confirm on its own.
        $this->get(route('public.confirm', $contact->confirm_token))->assertOk()->assertSee('Yes, subscribe me');
        $this->assertSame('pending', $contact->fresh()->status);

        $this->post(route('public.confirm.store', $contact->confirm_token))->assertOk()->assertSee('Subscription confirmed');
        $this->assertSame('subscribed', $contact->fresh()->status);
    }

    public function test_main_pages_render(): void
    {
        $user = User::factory()->create();
        $audience = $this->audience();
        $contact = Contact::create(['audience_id' => $audience->id, 'email' => 'v@example.com', 'status' => 'subscribed', 'source' => 'import']);
        $segment = Segment::create(['audience_id' => $audience->id, 'name' => 'S', 'match' => 'all', 'conditions' => [['field' => 'status', 'operator' => 'equals', 'value' => 'subscribed']]]);
        $campaign = Campaign::create(['audience_id' => $audience->id, 'name' => 'Draft', 'design' => EmailRenderer::defaultDesign(), 'html' => EmailRenderer::render(EmailRenderer::defaultDesign()), 'status' => 'draft']);
        $automation = Automation::create(['audience_id' => $audience->id, 'name' => 'A', 'trigger' => 'manual']);
        $step = $automation->steps()->create(['position' => 0, 'type' => 'email', 'design' => EmailRenderer::defaultDesign()]);
        $template = \App\Models\Template::create(['name' => 'T', 'design' => EmailRenderer::defaultDesign(), 'html' => EmailRenderer::render(EmailRenderer::defaultDesign())]);

        $this->actingAs($user);
        foreach ([
            route('dashboard'), route('audiences.index'), route('audiences.create'), route('audiences.show', $audience),
            route('audiences.edit', $audience), route('audiences.signup-form', $audience), route('audiences.contacts.index', $audience),
            route('audiences.contacts.create', $audience), route('contacts.show', $contact), route('contacts.edit', $contact),
            route('audiences.tags.index', $audience), route('audiences.segments.index', $audience), route('audiences.segments.create', $audience),
            route('segments.show', $segment), route('segments.edit', $segment), route('imports.create', $audience),
            route('campaigns.index'), route('campaigns.create'), route('campaigns.edit', $campaign), route('campaigns.show', $campaign),
            route('builder.edit', ['campaign', $campaign->id]), route('builder.edit', ['template', $template->id]), route('builder.edit', ['step', $step->id]),
            route('templates.index'), route('templates.create'),
            route('automations.index'), route('automations.create'), route('automations.show', $automation),
            route('reports.index'), route('reports.automation', $automation), route('team.index'), route('account.edit'),
            route('public.form', $audience->uuid),
        ] as $url) {
            $this->get($url)->assertOk();
        }

        $this->putJson(route('builder.save', ['campaign', $campaign->id]), [
            'design' => ['blocks' => [['type' => 'heading', 'text' => 'Saved!']]], 'subject' => 'New subject',
        ])->assertOk();
        $this->assertStringContainsString('Saved!', $campaign->fresh()->html);
        $this->assertSame('New subject', $campaign->fresh()->subject);
    }
}
