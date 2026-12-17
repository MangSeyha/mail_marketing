<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Message extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'claimed_at' => 'datetime',
            'interrupted_count' => 'integer',
            'opened_at' => 'datetime',
            'clicked_at' => 'datetime',
            'bounced_at' => 'datetime',
            'complained_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
        ];
    }

    /**
     * Messages left in "sending" by a worker that stopped mid-send (killed, timed out, server
     * restart). Rows from before claimed_at existed fall back to updated_at.
     */
    public function scopeStuckSending(Builder $query): Builder
    {
        $cutoff = now()->subMinutes((int) config('marketing.stale_sending_minutes', 10));

        return $query->where('status', 'sending')->where(fn ($q) => $q
            ->where('claimed_at', '<', $cutoff)
            ->orWhere(fn ($q) => $q->whereNull('claimed_at')->where('updated_at', '<', $cutoff)));
    }

    /** After this many interruptions an email is not retried automatically (it may have gone out). */
    public static function interruptedTooOften(int $interruptions): bool
    {
        return $interruptions >= (int) config('marketing.max_interrupted_sends', 3);
    }

    public static function interruptedError(int $interruptions): string
    {
        return "Sending was interrupted {$interruptions} times (the worker stopped mid-send). Not retried automatically, "
            .'because the email may already have been delivered. Use "Retry failed" to send it anyway.';
    }

    protected static function booted(): void
    {
        static::creating(function (Message $message) {
            $message->uuid ??= (string) Str::uuid();
        });
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function automationStep(): BelongsTo
    {
        return $this->belongsTo(AutomationStep::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(EmailEvent::class);
    }

    /** Record an open (first open sets opened_at). */
    public function recordOpen(?string $ip, ?string $userAgent): void
    {
        $this->events()->create(['type' => 'open', 'ip' => $ip, 'user_agent' => Str::limit((string) $userAgent, 490, '')]);

        static::whereKey($this->id)->update([
            'opens_count' => DB::raw('opens_count + 1'),
            'opened_at' => $this->opened_at ?? now(),
        ]);
    }

    /** Record a click. A click implies an open (images may be blocked). */
    public function recordClick(string $url, ?string $ip, ?string $userAgent): void
    {
        $this->events()->create(['type' => 'click', 'url' => $url, 'ip' => $ip, 'user_agent' => Str::limit((string) $userAgent, 490, '')]);

        static::whereKey($this->id)->update([
            'clicks_count' => DB::raw('clicks_count + 1'),
            'clicked_at' => $this->clicked_at ?? now(),
            'opened_at' => $this->opened_at ?? now(),
        ]);
    }

    public function recordUnsubscribe(): void
    {
        if (! $this->unsubscribed_at) {
            $this->events()->create(['type' => 'unsubscribe']);
            $this->forceFill(['unsubscribed_at' => now()])->save();
        }
        $this->contact?->unsubscribe();
    }

    public function recordBounce(?string $reason = null): void
    {
        if (! $this->bounced_at) {
            $this->events()->create(['type' => 'bounce', 'url' => $reason ? Str::limit($reason, 1000) : null]);
            $this->forceFill(['status' => 'bounced', 'bounced_at' => now(), 'error' => $reason])->save();
        }
        $this->contact?->markCleaned();
    }

    public function recordComplaint(): void
    {
        if (! $this->complained_at) {
            $this->events()->create(['type' => 'complaint']);
            $this->forceFill(['complained_at' => now(), 'unsubscribed_at' => $this->unsubscribed_at ?? now()])->save();
        }
        $this->contact?->unsubscribe();
    }

    /**
     * Aggregate delivery statistics for any set of messages.
     */
    public static function statsFor(Builder $query): array
    {
        $row = (clone $query)->toBase()->selectRaw("
            COUNT(*) as total,
            SUM(CASE WHEN status = 'queued' THEN 1 ELSE 0 END) as queued,
            SUM(CASE WHEN status = 'sending' THEN 1 ELSE 0 END) as sending,
            SUM(CASE WHEN status IN ('sent','bounced') THEN 1 ELSE 0 END) as sent,
            SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as delivered,
            SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed,
            SUM(CASE WHEN status = 'bounced' THEN 1 ELSE 0 END) as bounced,
            SUM(CASE WHEN opened_at IS NOT NULL THEN 1 ELSE 0 END) as unique_opens,
            SUM(CASE WHEN clicked_at IS NOT NULL THEN 1 ELSE 0 END) as unique_clicks,
            SUM(CASE WHEN unsubscribed_at IS NOT NULL THEN 1 ELSE 0 END) as unsubscribes,
            SUM(CASE WHEN complained_at IS NOT NULL THEN 1 ELSE 0 END) as complaints,
            COALESCE(SUM(opens_count), 0) as total_opens,
            COALESCE(SUM(clicks_count), 0) as total_clicks
        ")->first();

        $s = array_map(fn ($v) => (int) $v, (array) $row);
        $delivered = max($s['delivered'], 0);
        $sent = max($s['sent'], 0);

        $s['open_rate'] = $delivered ? round($s['unique_opens'] / $delivered * 100, 1) : 0.0;
        $s['click_rate'] = $delivered ? round($s['unique_clicks'] / $delivered * 100, 1) : 0.0;
        $s['click_to_open_rate'] = $s['unique_opens'] ? round($s['unique_clicks'] / $s['unique_opens'] * 100, 1) : 0.0;
        $s['bounce_rate'] = $sent ? round($s['bounced'] / $sent * 100, 1) : 0.0;
        $s['unsubscribe_rate'] = $delivered ? round($s['unsubscribes'] / $delivered * 100, 2) : 0.0;

        return $s;
    }
}
