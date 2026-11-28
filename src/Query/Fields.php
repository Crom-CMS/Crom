<?php

declare(strict_types=1);

namespace Crom\Query;

use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Knows which entry fields are system fields and how to normalise query values.
 */
final class Fields
{
    public const SYSTEM = ['id', 'collection', 'site', 'origin', 'slug', 'uri', 'status', 'date', 'parent', 'order', 'blueprint', 'updated_at'];

    public const DATES = ['date', 'updated_at'];

    public static function normalize(string $field): string
    {
        $field = str_replace(':', '.', $field);

        return match ($field) {
            'parent_id' => 'parent',
            'url' => 'uri',
            default => $field,
        };
    }

    public static function isSystem(string $field): bool
    {
        return in_array($field, self::SYSTEM, true);
    }

    public static function normalizeValue(string $field, mixed $value): mixed
    {
        if (in_array($field, self::DATES, true) && $value !== null && $value !== '') {
            return ($value instanceof DateTimeInterface ? Carbon::instance($value) : Carbon::parse((string) $value))
                ->format('Y-m-d H:i:s');
        }

        return $value;
    }
}
