<?php

namespace App\Models;

use App\Services\SegmentQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Campaign extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'design' => 'array',
            'track_opens' => 'boolean',
            'track_clicks' => 'boolean',
            'scheduled_at' => 'datetime',
            'sending_started_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function audience(): BelongsTo
    {
        return $this->belongsTo(Audience::class);
    }

    public function segment(): BelongsTo
    {
        return $this->belongsTo(Segment::class);
    }

    public function tag(): BelongsTo
    {
        return $this->belongsTo(Tag::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'scheduled'], true);
    }

    /** Subscribed contacts this campaign will be sent to. */
    public function recipientsQuery(): Builder
    {
        $query = Contact::query()
            ->where('audience_id', $this->audience_id)
            ->where('status', 'subscribed');

        if ($this->segment) {
            $query = SegmentQuery::apply($query, $this->segment->conditions ?? [], $this->segment->match);
        }

        if ($this->tag_id) {
            $query->whereHas('tags', fn ($q) => $q->where('tags.id', $this->tag_id));
        }

        return $query;
    }

    public function fromName(): string
    {
        return $this->from_name ?: $this->audience->from_name;
    }

    public function fromEmail(): string
    {
        return $this->from_email ?: $this->audience->from_email;
    }

    public function replyTo(): ?string
    {
        return $this->reply_to ?: $this->audience->reply_to;
    }

    /** Problems that prevent sending; empty array means ready. */
    public function readinessProblems(): array
    {
        $problems = [];
        if (! $this->subject) {
            $problems[] = 'Add a subject line.';
        }
        if (! $this->html) {
            $problems[] = 'Design the email content.';
        }
        if (! $this->fromEmail()) {
            $problems[] = 'Set a from email address.';
        }
        if (! $this->audience) {
            $problems[] = 'Choose an audience.';
        }

        return $problems;
    }

    public function stats(): array
    {
        return Message::statsFor($this->messages()->getQuery());
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            'sent' => 'green',
            'sending' => 'blue',
            'scheduled' => 'amber',
            'cancelled' => 'red',
            default => 'gray',
        };
    }
}
