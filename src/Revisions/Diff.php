<?php

declare(strict_types=1);

namespace Crom\Revisions;

/**
 * Field-by-field comparison between two entry snapshots.
 */
final class Diff
{
    /**
     * @return list<array{field: string, from: mixed, to: mixed, type: string, summary: string}>
     */
    public static function compare(array $a, array $b): array
    {
        $left = self::flatten($a);
        $right = self::flatten($b);
        $keys = array_unique([...array_keys($left), ...array_keys($right)]);
        sort($keys);

        $changes = [];

        foreach ($keys as $key) {
            $from = $left[$key] ?? null;
            $to = $right[$key] ?? null;

            if (self::same($from, $to)) {
                continue;
            }

            $changes[] = [
                'field' => $key,
                'from' => $from,
                'to' => $to,
                'type' => self::type($from, $to),
                'summary' => self::summary($key, $from, $to),
            ];
        }

        return $changes;
    }

    /**
     * @return array<string, mixed>
     */
    private static function flatten(array $snapshot): array
    {
        $flat = [
            'slug' => $snapshot['slug'] ?? null,
            'status' => $snapshot['status'] ?? null,
            'date' => $snapshot['date'] ?? null,
            'parent' => $snapshot['parent'] ?? null,
            'order' => $snapshot['order'] ?? null,
            'blueprint' => $snapshot['blueprint'] ?? null,
        ];

        foreach ((array) ($snapshot['data'] ?? []) as $key => $value) {
            self::flattenInto($flat, (string) $key, $value);
        }

        return $flat;
    }

    private static function flattenInto(array &$flat, string $prefix, mixed $value): void
    {
        if (is_array($value) && $value !== [] && ! array_is_list($value)) {
            foreach ($value as $k => $v) {
                self::flattenInto($flat, $prefix.'.'.$k, $v);
            }

            return;
        }

        $flat[$prefix] = $value;
    }

    private static function same(mixed $a, mixed $b): bool
    {
        if (is_array($a) || is_array($b)) {
            return json_encode($a) === json_encode($b);
        }

        return $a === $b;
    }

    private static function type(mixed $from, mixed $to): string
    {
        if (is_string($from) || is_string($to)) {
            return 'text';
        }

        return 'structured';
    }

    private static function summary(string $field, mixed $from, mixed $to): string
    {
        if (is_string($from) && is_string($to)) {
            return sprintf('%s: "%s" → "%s"', $field, self::clip($from), self::clip($to));
        }

        if ($from === null) {
            return sprintf('%s: added', $field);
        }

        if ($to === null) {
            return sprintf('%s: removed', $field);
        }

        return sprintf('%s: changed', $field);
    }

    private static function clip(string $value): string
    {
        $value = preg_replace('/\s+/', ' ', $value) ?? $value;

        return mb_strlen($value) > 80 ? mb_substr($value, 0, 77).'…' : $value;
    }
}
