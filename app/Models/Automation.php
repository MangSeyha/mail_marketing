<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Automation extends Model
{
    public const TRIGGERS = [
        'subscribed' => 'Contact subscribes to the audience',
        'tag_added' => 'Tag is added to a contact',
        'manual' => 'Added manually / in bulk',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'allow_reentry' => 'boolean',
            'audience_id' => 'integer',
            'trigger_tag_id' => 'integer',
        ];
    }

    public function audience(): BelongsTo
    {
        return $this->belongsTo(Audience::class);
    }

    public function triggerTag(): BelongsTo
    {
        return $this->belongsTo(Tag::class, 'trigger_tag_id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(AutomationStep::class)->orderBy('position')->orderBy('id');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(AutomationRun::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function triggerLabel(): string
    {
        return match ($this->trigger) {
            'tag_added' => 'When tag "'.($this->triggerTag->name ?? '?').'" is added',
            'subscribed' => 'When someone subscribes to '.($this->audience->name ?? 'the audience'),
            default => 'When contacts are added manually',
        };
    }

    /** Re-number steps 0..n after inserts / deletes / reorders. */
    public function normalizePositions(): void
    {
        $this->steps()->get()->values()->each(function (AutomationStep $step, int $i) {
            if ((int) $step->position !== $i) {
                $step->forceFill(['position' => $i])->saveQuietly();
            }
        });
    }
}
