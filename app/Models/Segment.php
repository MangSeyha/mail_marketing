<?php

namespace App\Models;

use App\Services\SegmentQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Segment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'conditions' => 'array',
        ];
    }

    public function audience(): BelongsTo
    {
        return $this->belongsTo(Audience::class);
    }

    /** Contacts (any status) of the audience matching this segment. */
    public function contactsQuery(): Builder
    {
        return SegmentQuery::apply(
            Contact::query()->where('audience_id', $this->audience_id),
            $this->conditions ?? [],
            $this->match ?? 'all'
        );
    }
}
