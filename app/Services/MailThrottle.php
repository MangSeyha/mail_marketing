<?php

namespace App\Services;

use Carbon\CarbonInterval;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/**
 * Outgoing-mail throughput: the global send rate, and a shared "pause" that
 * every mail job respects when the mail server asks us to slow down.
 */
class MailThrottle
{
    private const PAUSE_KEY = 'outgoing-mail:paused-until';

    private const REASON_KEY = 'outgoing-mail:paused-reason';

    /** Emails per hour (MARKETING_SEND_RATE_PER_HOUR), or null when the per-minute limit applies. */
    public static function perHour(): ?int
    {
        $perHour = (int) config('marketing.send_rate_per_hour');

        return $perHour > 0 ? $perHour : null;
    }

    /** Seconds between two emails under a per-hour limit; 0 when there is none. */
    public static function secondsBetween(): int
    {
        $perHour = static::perHour();

        return $perHour ? (int) ceil(3600 / $perHour) : 0;
    }

    /** Limit for the "outgoing-mail" rate limiter used by the mail jobs. */
    public static function limit(): Limit
    {
        if (static::perHour()) {
            // One email every N seconds: evenly spread, never a burst that trips an hourly cap.
            return new Limit('', 1, static::secondsBetween());
        }

        return Limit::perMinute(max(1, (int) config('marketing.send_rate_per_minute')));
    }

    public static function describe(): string
    {
        if ($perHour = static::perHour()) {
            return number_format($perHour).' emails / hour (one every '.CarbonInterval::seconds(static::secondsBetween())->cascade()->forHumans(['short' => true]).')';
        }

        return number_format(max(1, (int) config('marketing.send_rate_per_minute'))).' emails / minute';
    }

    /** Seconds left in the current pause, 0 if sending is not paused. */
    public static function pausedFor(): int
    {
        $until = (int) Cache::get(self::PAUSE_KEY, 0);

        return max(0, $until - time());
    }

    /** Pause all outgoing mail; returns the pause length in seconds. */
    public static function pause(string $reason): int
    {
        $seconds = max(60, (int) config('marketing.provider_pause_minutes', 15) * 60);
        Cache::put(self::PAUSE_KEY, time() + $seconds, $seconds);
        Cache::put(self::REASON_KEY, Str::limit($reason, 300), $seconds);

        Log::warning('Email sending paused for '.intdiv($seconds, 60).' min; queued emails will be retried.', [
            'reason' => Str::limit($reason, 300),
        ]);

        return $seconds;
    }

    /** The mail server's message that caused the current pause, if any. */
    public static function pauseReason(): ?string
    {
        return static::pausedFor() ? Cache::get(self::REASON_KEY) : null;
    }

    public static function resume(): void
    {
        Cache::forget(self::PAUSE_KEY);
        Cache::forget(self::REASON_KEY);
    }

    /**
     * True when a send error means "try again later" rather than "this email can't be delivered":
     * hourly/rate limits, temporary (4xx) SMTP replies, connection problems, and login failures
     * (so emails wait until the password is fixed instead of failing).
     */
    public static function isTemporary(Throwable $e): bool
    {
        if (! $e instanceof TransportExceptionInterface) {
            return false;
        }

        $text = strtolower($e->getMessage());
        foreach (['exceeded the max', 'per hour', 'rate limit', 'too many', 'try again later', 'temporarily', 'quota'] as $needle) {
            if (str_contains($text, $needle)) {
                return true;
            }
        }

        $code = (int) $e->getCode();

        return $code === 0                       // could not connect / timed out
            || ($code >= 400 && $code < 500)     // 4xx = temporary SMTP failure
            || in_array($code, [530, 535], true); // authentication required / failed
    }
}
