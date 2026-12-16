<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AutomationStep extends Model
{
    public const TYPES = [
        'email' => 'Send email',
        'wait' => 'Wait / delay',
        'add_tag' => 'Add tag',
        'remove_tag' => 'Remove tag',
        'condition' => 'Continue only if…',
    ];

    public const CONDITIONS = [
        'opened_previous' => 'Contact opened the previous email',
        'not_opened_previous' => 'Contact did NOT open the previous email',
        'clicked_previous' => 'Contact clicked in the previous email',
        'not_clicked_previous' => 'Contact did NOT click in the previous email',
        'has_tag' => 'Contact has tag',
        'not_has_tag' => 'Contact does not have tag',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'config' => 'array',
            'position' => 'integer',
            'design' => 'array',
        ];
    }

    public function automation(): BelongsTo
    {
        return $this->belongsTo(Automation::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function cfg(string $key, mixed $default = null): mixed
    {
        return data_get($this->config, $key, $default);
    }

    /** Wait duration in seconds. */
    public function waitSeconds(): int
    {
        $amount = max(0, (int) $this->cfg('amount', 1));

        return match ($this->cfg('unit', 'days')) {
            'minutes' => $amount * 60,
            'hours' => $amount * 3600,
            'weeks' => $amount * 604800,
            default => $amount * 86400,
        };
    }

    public function summary(): string
    {
        return match ($this->type) {
            'email' => $this->subject ? 'Send “'.$this->subject.'”' : 'Send email (not designed yet)',
            'wait' => 'Wait '.(int) $this->cfg('amount', 1).' '.$this->cfg('unit', 'days'),
            'add_tag' => 'Add tag “'.(Tag::find($this->cfg('tag_id'))->name ?? '?').'”',
            'remove_tag' => 'Remove tag “'.(Tag::find($this->cfg('tag_id'))->name ?? '?').'”',
            'condition' => 'Continue only if: '.(self::CONDITIONS[$this->cfg('rule')] ?? '?')
                .(in_array($this->cfg('rule'), ['has_tag', 'not_has_tag'], true) ? ' “'.(Tag::find($this->cfg('tag_id'))->name ?? '?').'”' : ''),
            default => $this->type,
        };
    }

    public function icon(): string
    {
        return match ($this->type) {
            'email' => '✉',
            'wait' => '⏱',
            'add_tag' => '＋',
            'remove_tag' => '－',
            'condition' => '⑂',
            default => '•',
        };
    }
}
