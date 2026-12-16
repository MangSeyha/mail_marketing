<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Audience extends Model
{
    use HasFactory;

    protected $guarded = ['id', 'uuid'];

    protected function casts(): array
    {
        return [
            'double_opt_in' => 'boolean',
            'form_ask_name' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Audience $audience) {
            $audience->uuid ??= (string) Str::uuid();
        });
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    public function tags(): HasMany
    {
        return $this->hasMany(Tag::class)->orderBy('name');
    }

    public function segments(): HasMany
    {
        return $this->hasMany(Segment::class)->orderBy('name');
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    public function automations(): HasMany
    {
        return $this->hasMany(Automation::class);
    }

    public function imports(): HasMany
    {
        return $this->hasMany(ContactImport::class)->latest();
    }

    public function footerLine(): string
    {
        return collect([$this->company, $this->address])->filter()->implode(' · ');
    }
}
