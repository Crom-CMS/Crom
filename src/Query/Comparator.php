<?php

declare(strict_types=1);

namespace Crom\Query;

use Stringable;

/**
 * In-memory value comparison that mirrors SQL semantics (NULL never matches,
 * numbers compare numerically, LIKE is case-insensitive).
 */
final class Comparator
{
    public static function matches(mixed $actual, string $operator, mixed $expected): bool
    {
        if ($actual === null || is_array($actual)) {
            return false;
        }

        return match ($operator) {
            '=' => self::compare($actual, $expected) === 0,
            '!=' => self::compare($actual, $expected) !== 0,
            '>' => self::compare($actual, $expected) > 0,
            '>=' => self::compare($actual, $expected) >= 0,
            '<' => self::compare($actual, $expected) < 0,
            '<=' => self::compare($actual, $expected) <= 0,
            'like' => self::like($actual, (string) $expected),
            'in' => self::in($actual, (array) $expected),
            default => false,
        };
    }

    public static function in(mixed $actual, array $values): bool
    {
        if ($actual === null || is_array($actual)) {
            return false;
        }

        foreach ($values as $value) {
            if (self::compare($actual, $value) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Three-way comparison. NULL sorts before everything (as in SQLite and MySQL).
     */
    public static function compare(mixed $a, mixed $b): int
    {
        $a = self::scalar($a);
        $b = self::scalar($b);

        if ($a === null || $b === null) {
            return ($a === null ? 0 : 1) <=> ($b === null ? 0 : 1);
        }

        if (is_numeric($a) && is_numeric($b)) {
            return (float) $a <=> (float) $b;
        }

        return strcmp((string) $a, (string) $b) <=> 0;
    }

    private static function scalar(mixed $value): mixed
    {
        return match (true) {
            is_bool($value) => (int) $value,
            $value instanceof Stringable => (string) $value,
            is_array($value), is_object($value) => null,
            default => $value,
        };
    }

    private static function like(mixed $actual, string $pattern): bool
    {
        $regex = '';
        $length = strlen($pattern);

        for ($i = 0; $i < $length; $i++) {
            $char = $pattern[$i];
            $regex .= match ($char) {
                '%' => '.*',
                '_' => '.',
                default => preg_quote($char, '/'),
            };
        }

        return (bool) preg_match('/^'.$regex.'$/isu', (string) self::scalar($actual));
    }
}
