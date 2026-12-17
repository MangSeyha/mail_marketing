<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PublicUrl;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Pre-flight check for the live server. Prints PASS / WARN / FAIL per item and never
 * prints secret values (passwords, keys) - only whether they look right.
 */
class CheckProduction extends Command
{
    protected $signature = 'marketing:check-production';

    protected $description = 'Check that the live server is configured safely (no secrets are printed)';

    private int $fails = 0;

    public function handle(): int
    {
        $url = (string) config('app.url');

        $this->check(app()->environment('production'), 'APP_ENV is production', 'APP_ENV='.app()->environment().' (set APP_ENV=production)');
        $this->check(! config('app.debug'), 'APP_DEBUG is off', 'APP_DEBUG=true shows code, paths and settings to visitors on errors - set APP_DEBUG=false');
        $this->check(strlen((string) config('app.key')) >= 32, 'APP_KEY is set', 'APP_KEY missing - run php artisan key:generate');
        $this->check(str_starts_with($url, 'https://') && ! PublicUrl::isPrivate($url), 'APP_URL is a public https address', 'APP_URL must be your https://... address (links in emails use it)');
        $channel = (string) config('logging.default');
        if (config("logging.channels.{$channel}.driver") === 'stack') {
            $channel = (string) (config("logging.channels.{$channel}.channels")[0] ?? 'single');
        }
        $level = (string) config("logging.channels.{$channel}.level", 'debug');
        $this->check(in_array($level, ['warning', 'error', 'critical'], true), "LOG_LEVEL is {$level}", "LOG_LEVEL={$level} fills the disk with detail - set LOG_LEVEL=warning", warnOnly: true);

        $secret = (string) config('marketing.webhook_secret');
        $this->check(strlen($secret) >= 24 && ! str_starts_with($secret, 'change-me'), 'Webhook secret is strong (or webhooks disabled)', 'MARKETING_WEBHOOK_SECRET is the default/short - webhooks are refused until you set a long random value', warnOnly: true);

        $this->check(config('session.secure') === true, 'Session cookie is https-only', 'Set SESSION_SECURE_COOKIE=true');
        $this->check(! config('marketing.open_registration'), 'Public registration is closed', 'MARKETING_OPEN_REGISTRATION=true lets anyone create an account');
        $this->check(! config('marketing.first_user_web_signup'), 'First admin cannot be created from the web', 'Set MARKETING_FIRST_USER_WEB_SIGNUP=false');

        $mailer = (string) config('mail.default');
        $this->check(! in_array($mailer, ['log', 'array'], true), "Mailer sends real email ({$mailer})", "MAIL_MAILER={$mailer} - emails are NOT delivered");
        if ($mailer === 'smtp') {
            $this->check(filled(config('mail.mailers.smtp.password')), 'SMTP password is set', 'MAIL_PASSWORD is empty');
            $this->check(config('mail.mailers.smtp.scheme') === 'smtps' || (int) config('mail.mailers.smtp.port') === 587, 'SMTP uses encryption', 'Use MAIL_SCHEME=smtps with port 465');
        }
        $this->check(config('queue.default') !== 'sync', 'Queue is not sync ('.config('queue.default').')', 'QUEUE_CONNECTION=sync makes Send now block the browser', warnOnly: true);

        $mailConnection = (string) config('marketing.mail_connection');
        $retryAfter = (int) config("queue.connections.{$mailConnection}.retry_after", 0);
        $this->check(
            $mailConnection === 'sync' || ($retryAfter > 60 && $retryAfter <= 600),
            "Mail queue connection \"{$mailConnection}\" retries a dead send after {$retryAfter} s",
            "Mail queue connection \"{$mailConnection}\" has retry_after={$retryAfter} s - use the \"mail\" connection (MAIL_QUEUE_RETRY_AFTER=120)",
            warnOnly: true,
        );

        $this->checkCron();

        try {
            DB::connection()->getPdo();
            $this->check(true, 'Database connection works', '');
            $admins = User::where('is_admin', true)->count();
            $this->check($admins > 0, "Admin account exists ({$admins})", 'No admin yet - run php artisan marketing:create-admin you@example.com');
            $pending = DB::table('jobs')->count();
            $stale = DB::table('jobs')->where('created_at', '<', now()->subHours(2)->timestamp)->where('available_at', '<', now()->timestamp)->count();
            $this->check($stale === 0, "Queue worker is processing ({$pending} waiting)", "{$stale} jobs waiting for over 2 hours - is the cron job running?", warnOnly: true);
        } catch (Throwable $e) {
            $this->check(false, '', 'Database connection failed: '.class_basename($e));
        }

        $this->check(file_exists(public_path('storage')), 'public/storage link exists', 'Run php artisan storage:link (uploaded images 404 otherwise)');
        foreach ([storage_path('framework/sessions'), storage_path('framework/cache'), storage_path('logs'), base_path('bootstrap/cache')] as $dir) {
            $this->check(is_writable($dir), 'Writable: '.str_replace(base_path().DIRECTORY_SEPARATOR, '', $dir), 'Not writable: '.$dir.' (chmod 775)');
        }

        $disk = (string) config('marketing.image_disk');
        $imgUrl = rescue(fn () => Storage::disk($disk)->url('x.png'), '', false);
        $this->check($imgUrl !== '' && ! PublicUrl::isPrivate($imgUrl), "Uploaded images get public URLs ({$disk})", "Images on disk '{$disk}' get a private URL ({$imgUrl}) - recipients won't see them");

        $this->check(! file_exists(public_path('.env')) && ! file_exists(public_path('phpinfo.php')), 'No secrets/debug files in public/', 'Remove .env / phpinfo.php from public/');
        $this->check(app()->configurationIsCached(), 'Config is cached', 'Run php artisan config:cache after editing .env', warnOnly: true);

        $this->newLine();
        if ($this->fails) {
            $this->error("{$this->fails} problem(s) to fix before going live.");

            return self::FAILURE;
        }
        $this->info('All required checks passed.');

        return self::SUCCESS;
    }

    /**
     * The scheduler heartbeat (routes/console.php) records the last runs of schedule:run.
     * Every minute is best. Some shared hosts (Namecheap) allow every 5 minutes at most: that is
     * fine too, as long as the email worker the cron starts keeps running for most of the gap
     * (MARKETING_SCHEDULER_WORKER_SECONDS), so sending is not idle between runs.
     */
    private function checkCron(): void
    {
        $runs = (array) Cache::get('scheduler:runs', []);
        if (count($runs) < 3) {
            $this->check(false, '', 'The scheduler has not run (enough) yet - add the cron job "cd '.base_path().' && php artisan schedule:run" (every minute, or every 5 minutes if your host allows no less), then check again in 15 minutes', warnOnly: true);

            return;
        }

        $gaps = [];
        for ($i = 1; $i < count($runs); $i++) {
            $gaps[] = $runs[$i] - $runs[$i - 1];
        }
        sort($gaps);
        $typical = $gaps[intdiv(count($gaps), 2)];
        $minutes = max(1, (int) round($typical / 60));
        $last = time() - (int) end($runs);

        if ($last > max(180, $typical + 120)) {
            $this->check(false, '', 'The scheduler last ran '.intdiv($last, 60).' min ago - is the cron job still set up?');

            return;
        }

        if ($typical <= 90) {
            $this->check(true, 'Cron runs schedule:run every minute', '');

            return;
        }

        $late = "scheduled campaigns and automations can start up to {$minutes} min late";
        if (! config('marketing.queue_via_scheduler')) {
            $this->check(true, "Cron runs schedule:run about every {$minutes} min (queue workers run on their own; {$late})", '');

            return;
        }

        $seconds = (int) config('marketing.scheduler_worker_seconds');
        $suggested = max(50, (int) floor(($typical - 30) / 10) * 10);
        $this->check(
            $seconds >= 0.8 * $typical,
            "Cron runs schedule:run about every {$minutes} min and the email worker keeps running {$seconds} s of each run ({$late})",
            "Cron runs schedule:run about every {$minutes} min but the email worker stops after {$seconds} s, so sending is idle most of the time - set MARKETING_SCHEDULER_WORKER_SECONDS={$suggested} in .env and run php artisan optimize (or set the cron to every minute if your host allows it)",
        );
    }

    private function check(bool $ok, string $pass, string $fail, bool $warnOnly = false): void
    {
        if ($ok) {
            $this->line("  <fg=green>PASS</> {$pass}");
        } elseif ($warnOnly) {
            $this->line("  <fg=yellow>WARN</> {$fail}");
        } else {
            $this->fails++;
            $this->line("  <fg=red>FAIL</> {$fail}");
        }
    }
}
