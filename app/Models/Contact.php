<?php

namespace App\Models;

use App\Services\AutomationEngine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contact extends Model
{
    use HasFactory;

    public const STATUSES = ['subscribed', 'unsubscribed', 'pending', 'cleaned'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'fields' => 'array',
            'audience_id' => 'integer',
            'subscribed_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
        ];
    }

    public function audience(): BelongsTo
    {
        return $this->belongsTo(Audience::class);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->withPivot('created_at');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function automationRuns(): HasMany
    {
        return $this->hasMany(AutomationRun::class);
    }

    public function scopeSubscribed(Builder $query): Builder
    {
        return $query->where('status', 'subscribed');
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (! $term) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
            $q->where('email', 'like', $like)
                ->orWhere('first_name', 'like', $like)
                ->orWhere('last_name', 'like', $like);
        });
    }

    public function getFullNameAttribute(): string
    {
        return trim(($this->first_name ?? '').' '.($this->last_name ?? ''));
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->full_name !== '' ? $this->full_name : $this->email;
    }

    public function isSubscribed(): bool
    {
        return $this->status === 'subscribed';
    }

    public function unsubscribe(): void
    {
        if ($this->status === 'unsubscribed') {
            return;
        }

        $this->forceFill(['status' => 'unsubscribed', 'unsubscribed_at' => now()])->save();
    }

    public function markCleaned(): void
    {
        $this->forceFill(['status' => 'cleaned'])->save();
    }

    /**
     * Attach tags and fire "tag added" automations for newly added ones.
     *
     * @param  array<int>  $tagIds
     */
    public function addTags(array $tagIds): void
    {
        $tagIds = Tag::where('audience_id', $this->audience_id)->whereIn('id', $tagIds)->pluck('id')->all();
        if (! $tagIds) {
            return;
        }

        $result = $this->tags()->syncWithoutDetaching(
            collect($tagIds)->mapWithKeys(fn ($id) => [$id => ['created_at' => now()]])->all()
        );

        foreach ($result['attached'] as $tagId) {
            app(AutomationEngine::class)->trigger($this, 'tag_added', (int) $tagId);
        }
    }

    /** @param  array<int>  $tagIds */
    public function removeTags(array $tagIds): void
    {
        $this->tags()->detach($tagIds);
    }
}
