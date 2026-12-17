<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeaders;
use App\Models\Audience;
use App\Models\Contact;
use App\Models\Message;
use App\Models\User;
use App\Services\CsvSafe;
use App\Services\EmailRenderer;
use App\Services\HtmlSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Checks for the pre-hosting security hardening. */
class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private function audience(): Audience
    {
        return Audience::create([
            'name' => 'Newsletter', 'from_name' => 'Team', 'from_email' => 'team@example.com',
            'company' => 'teamitcambodia', 'address' => 'Phnom Penh',
        ]);
    }

    public function test_raw_html_block_loses_scripts_and_event_handlers(): void
    {
        $evil = '<table style="width:100%"><tr><td style="color:#111">Keep me</td></tr></table>'
            .'<img/onerror=alert(1) src=x><img src=x/onerror=alert(1)>'
            .'<img src="a.png" ONLOAD="alert(2)">'
            .'<a href="jav&#x61;script:alert(3)">x</a>'
            .'<a href=" javascript:alert(4)">y</a>'
            .'<a href="data:text/html;base64,PHNjcmlwdD4=">z</a>'
            .'<svg onload="alert(5)"></svg><script>alert(6)</script><iframe src="https://evil"></iframe>'
            .'<form action="https://evil"><input name="p"></form><div style="background:url(javascript:alert(7))">d</div>';

        $out = HtmlSanitizer::stripDangerous($evil);

        $this->assertStringContainsString('Keep me', $out);
        $this->assertStringContainsString('style="width:100%"', $out);
        $this->assertDoesNotMatchRegularExpression('/<[^>]*\son[a-z]+=/i', $out);
        foreach (['onload', 'javascript:', 'data:text', '<svg', '<script', '<iframe', '<form', '<input', 'alert(7)'] as $bad) {
            $this->assertStringNotContainsStringIgnoringCase($bad, $out, "Found {$bad}");
        }
    }

    public function test_builder_fields_cannot_break_out_of_attributes(): void
    {
        $inject = '"><script>alert(1)</script><x y="';
        $html = EmailRenderer::render([
            'settings' => ['font' => ['not', 'scalar'], 'text_color' => $inject],
            'blocks' => [
                ['type' => 'heading', 'text' => 'Hi', 'align' => $inject, 'color' => $inject, 'level' => '1" onclick="x'],
                ['type' => 'button', 'text' => 'Go', 'url' => 'javascript:alert(1)', 'background' => $inject, 'color' => $inject, 'radius' => $inject],
                ['type' => 'image', 'src' => 'https://example.com/a.png', 'width' => $inject, 'url' => 'javascript:alert(2)'],
                ['type' => 'divider', 'color' => $inject, 'thickness' => $inject],
                ['type' => 'spacer', 'height' => $inject],
                ['type' => 'social', 'links' => ['facebook' => 'javascript:alert(3)', 'evil' => 'https://x']],
                ['type' => 'html', 'html' => '<p onmouseover="alert(4)">raw</p>'],
                ['type' => 'nope', 'html' => '<script>alert(5)</script>'],
            ],
        ]);

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('onmouseover', $html);
        $this->assertStringNotContainsStringIgnoringCase('javascript:', $html);
        $this->assertStringContainsString('raw', $html);
    }

    public function test_security_headers_and_email_pages_are_sandboxed(): void
    {
        $login = $this->get('/login');
        $login->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $login->assertHeader('X-Content-Type-Options', 'nosniff');
        $login->assertHeader('Referrer-Policy');

        $audience = $this->audience();
        // The hosted signup form may be embedded on the company website.
        $form = $this->get(route('public.form', $audience->uuid));
        $form->assertOk();
        $this->assertFalse($form->headers->has('X-Frame-Options'));

        $contact = Contact::create(['audience_id' => $audience->id, 'email' => 'w@example.com', 'status' => 'subscribed', 'source' => 'import']);
        $message = Message::create(['contact_id' => $contact->id, 'email' => $contact->email, 'status' => 'sent', 'sent_at' => now()]);
        $view = $this->get(route('public.webview', $message->uuid));
        $view->assertOk();
        $view->assertHeader('Content-Security-Policy', SecurityHeaders::EMAIL_CSP);
        $this->assertStringStartsWith('sandbox', SecurityHeaders::EMAIL_CSP);
        $this->assertStringNotContainsString('allow-scripts', SecurityHeaders::EMAIL_CSP);
        $this->assertStringNotContainsString('allow-same-origin', SecurityHeaders::EMAIL_CSP);

        $this->actingAs(User::factory()->create());
        $this->post(route('builder.preview'), ['design' => ['blocks' => []], 'subject' => 'x'])
            ->assertOk()->assertHeader('Content-Security-Policy', SecurityHeaders::EMAIL_CSP);
    }

    public function test_csv_export_neutralises_formulas_but_keeps_phone_numbers(): void
    {
        $this->assertSame("'=HYPERLINK(\"http://evil\")", CsvSafe::cell('=HYPERLINK("http://evil")'));
        $this->assertSame("'@SUM(A1)", CsvSafe::cell('@SUM(A1)'));
        $this->assertSame("'+cmd|' /C calc'!A0", CsvSafe::cell("+cmd|' /C calc'!A0"));
        $this->assertSame('+855 12 345 678', CsvSafe::cell('+855 12 345 678'));
        $this->assertSame('Sok', CsvSafe::cell('Sok'));
        $this->assertSame(5, CsvSafe::cell(5));

        $audience = $this->audience();
        Contact::create(['audience_id' => $audience->id, 'email' => 'c@example.com', 'first_name' => '=1+1', 'phone' => '+85512345678', 'status' => 'subscribed', 'source' => 'import']);
        $this->actingAs(User::factory()->create());
        $csv = $this->get(route('audiences.contacts.export', $audience))->assertOk()->streamedContent();

        $this->assertStringContainsString("'=1+1", $csv);
        $this->assertStringContainsString('+85512345678', $csv);
        $this->assertStringNotContainsString("'+855", $csv);
    }

    public function test_webhook_refuses_placeholder_or_short_secret(): void
    {
        foreach (['', 'short', 'change-me-to-a-long-random-string'] as $secret) {
            config(['marketing.webhook_secret' => $secret]);
            $this->postJson('/webhooks/generic/'.($secret ?: 'x'), ['events' => []])->assertForbidden();
        }
    }

    public function test_first_admin_is_not_created_from_the_web_in_production(): void
    {
        config(['marketing.first_user_web_signup' => false]);

        $this->get('/login')->assertOk();
        $this->get('/register')->assertForbidden();
        $this->post('/register', [
            'name' => 'Intruder', 'email' => 'x@example.com', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass',
        ])->assertForbidden();
        $this->assertSame(0, User::count());

        $this->artisan('marketing:create-admin', ['email' => 'Admin@Example.com'])
            ->expectsQuestion('Password (min 12 characters, hidden)', 'Str0ng-pass-123')
            ->expectsQuestion('Repeat password', 'Str0ng-pass-123')
            ->assertSuccessful();

        $admin = User::first();
        $this->assertSame('admin@example.com', $admin->email);
        $this->assertTrue((bool) $admin->is_admin);
        $this->assertTrue(Hash::check('Str0ng-pass-123', $admin->password));

        $this->artisan('marketing:create-admin', ['email' => 'b@example.com'])
            ->expectsQuestion('Password (min 12 characters, hidden)', 'short')
            ->expectsQuestion('Repeat password', 'short')
            ->assertFailed();
    }

    public function test_changing_email_requires_current_password(): void
    {
        $user = User::factory()->create(['email' => 'me@example.com', 'password' => 'old-password-1']);
        $this->actingAs($user);

        $this->from('/account')->put(route('account.update'), ['name' => 'Me', 'email' => 'attacker@example.com'])
            ->assertSessionHasErrors('current_password');
        $this->assertSame('me@example.com', $user->fresh()->email);

        $this->put(route('account.update'), ['name' => 'New name', 'email' => 'me@example.com'])->assertSessionHasNoErrors();
        $this->put(route('account.update'), ['name' => 'Me', 'email' => 'new@example.com', 'current_password' => 'old-password-1'])->assertSessionHasNoErrors();
        $this->assertSame('new@example.com', $user->fresh()->email);
    }

    public function test_uploaded_images_are_world_readable_and_storage_route_is_off(): void
    {
        $this->assertSame(0644, config('filesystems.disks.public.permissions.file.public'));
        $this->assertSame(0755, config('filesystems.disks.public.permissions.dir.public'));
        $this->assertSame('public', config('filesystems.disks.public.visibility'));
        $this->assertStringEndsWith('/storage', config('filesystems.disks.public.url'));
        // Laravel's private-disk route would answer /storage/... with 403 and shadow public images.
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('storage.local'));
    }

    public function test_check_production_fails_on_local_env_and_debug_mode(): void
    {
        // The values the live server had: APP_ENV=local, APP_DEBUG=true, LOG_LEVEL=debug.
        $this->app['env'] = 'local';
        config(['app.debug' => true, 'logging.default' => 'single', 'logging.channels.single.level' => 'debug']);

        $this->artisan('marketing:check-production')
            ->expectsOutputToContain('APP_ENV=local (set APP_ENV=production)')
            ->expectsOutputToContain('APP_DEBUG=true shows code')
            ->expectsOutputToContain('LOG_LEVEL=debug')
            ->assertFailed();
    }

    public function test_login_is_limited_per_account_across_ips(): void
    {
        User::factory()->create(['email' => 'target@example.com', 'password' => 'right-password']);

        for ($i = 0; $i < 20; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.($i + 1)])
                ->post('/login', ['email' => 'target@example.com', 'password' => 'wrong-'.$i]);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.99'])
            ->post('/login', ['email' => 'target@example.com', 'password' => 'right-password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
