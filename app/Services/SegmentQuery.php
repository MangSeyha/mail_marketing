<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Turns segment conditions (stored as JSON) into an Eloquent query on contacts.
 *
 * Condition shape: ['field' => 'email', 'operator' => 'contains', 'value' => 'gmail.com']
 */
class SegmentQuery
{
    public const FIELDS = [
        'email' => ['label' => 'Email address', 'type' => 'text'],
        'first_name' => ['label' => 'First name', 'type' => 'text'],
        'last_name' => ['label' => 'Last name', 'type' => 'text'],
        'phone' => ['label' => 'Phone', 'type' => 'text'],
        'custom' => ['label' => 'Custom field', 'type' => 'custom'],
        'status' => ['label' => 'Status', 'type' => 'status'],
        'tag' => ['label' => 'Tag', 'type' => 'tag'],
        'created_at' => ['label' => 'Date added', 'type' => 'date'],
        'campaign' => ['label' => 'Campaign activity', 'type' => 'campaign'],
        'source' => ['label' => 'Signup source', 'type' => 'source'],
    ];

    public const OPERATORS = [
        'text' => [
            'contains' => 'contains',
            'not_contains' => 'does not contain',
            'equals' => 'is',
            'not_equals' => 'is not',
            'starts_with' => 'starts with',
            'ends_with' => 'ends with',
            'blank' => 'is blank',
            'not_blank' => 'is not blank',
        ],
        'status' => ['equals' => 'is', 'not_equals' => 'is not'],
        'source' => ['equals' => 'is', 'not_equals' => 'is not'],
        'tag' => ['has' => 'has tag', 'not_has' => 'does not have tag'],
        'date' => [
            'within_days' => 'is within the last (days)',
            'not_within_days' => 'is NOT within the last (days)',
            'after' => 'is after',
            'before' => 'is before',
        ],
        'campaign' => [
            'opened' => 'opened',
            'not_opened' => 'did not open',
            'clicked' => 'clicked',
            'not_clicked' => 'did not click',
            'was_sent' => 'was sent',
            'not_sent' => 'was not sent',
        ],
    ];

    public static function apply(Builder $query, array $conditions, string $match = 'all'): Builder
    {
        $conditions = array_values(array_filter($conditions, fn ($c) => is_array($c) && ! empty($c['field'])));
        if (! $conditions) {
            return $query;
        }

        $method = $match === 'any' ? 'orWhere' : 'where';

        return $query->where(function (Builder $group) use ($conditions, $method) {
            foreach ($conditions as $condition) {
                $group->{$method}(function (Builder $q) use ($condition) {
                    static::applyOne($q, $condition);
                });
            }
        });
    }

    protected static function applyOne(Builder $q, array $c): void
    {
        $field = $c['field'];
        $op = $c['operator'] ?? 'equals';
        $value = $c['value'] ?? null;

        switch ($field) {
            case 'email':
            case 'first_name':
            case 'last_name':
            case 'phone':
                static::text($q, $field, $op, (string) $value);
                break;

            case 'custom':
                $key = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($c['key'] ?? ''));
                if ($key === '') {
                    $q->whereRaw('1 = 0');
                    break;
                }
                static::text($q, 'fields->'.$key, $op, (string) $value);
                break;

            case 'status':
            case 'source':
                $op === 'not_equals' ? $q->where($field, '!=', $value) : $q->where($field, $value);
                break;

            case 'tag':
                $has = fn (Builder $t) => $t->where('tags.id', (int) $value);
                $op === 'not_has' ? $q->whereDoesntHave('tags', $has) : $q->whereHas('tags', $has);
                break;

            case 'created_at':
                static::date($q, 'contacts.created_at', $op, $value);
                break;

            case 'campaign':
                static::campaign($q, $op, $value);
                break;

            default:
                $q->whereRaw('1 = 0');
        }
    }

    protected static function text(Builder $q, string $column, string $op, string $value): void
    {
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $value);

        match ($op) {
            'contains' => $q->where($column, 'like', "%{$escaped}%"),
            'not_contains' => $q->where(fn ($w) => $w->whereNull($column)->orWhere($column, 'not like', "%{$escaped}%")),
            'not_equals' => $q->where(fn ($w) => $w->whereNull($column)->orWhere($column, '!=', $value)),
            'starts_with' => $q->where($column, 'like', "{$escaped}%"),
            'ends_with' => $q->where($column, 'like', "%{$escaped}"),
            'blank' => $q->where(fn ($w) => $w->whereNull($column)->orWhere($column, '')),
            'not_blank' => $q->whereNotNull($column)->where($column, '!=', ''),
            default => $q->where($column, $value),
        };
    }

    protected static function date(Builder $q, string $column, string $op, mixed $value): void
    {
        match ($op) {
            'within_days' => $q->where($column, '>=', now()->subDays((int) $value)),
            'not_within_days' => $q->where($column, '<', now()->subDays((int) $value)),
            'after' => $q->where($column, '>', static::parseDate($value)->endOfDay()),
            'before' => $q->where($column, '<', static::parseDate($value)->startOfDay()),
            default => null,
        };
    }

    protected static function campaign(Builder $q, string $op, mixed $campaignId): void
    {
        $scope = function (Builder $m) use ($campaignId, $op) {
            if ($campaignId && $campaignId !== 'any') {
                $m->where('campaign_id', (int) $campaignId);
            } else {
                $m->whereNotNull('campaign_id');
            }
            if (in_array($op, ['opened', 'not_opened'], true)) {
                $m->whereNotNull('opened_at');
            }
            if (in_array($op, ['clicked', 'not_clicked'], true)) {
                $m->whereNotNull('clicked_at');
            }
        };

        str_starts_with($op, 'not_')
            ? $q->whereDoesntHave('messages', $scope)
            : $q->whereHas('messages', $scope);
    }

    protected static function parseDate(mixed $value): Carbon
    {
        try {
            return Carbon::parse((string) $value);
        } catch (\Throwable) {
            return now();
        }
    }
}
