<?php

declare(strict_types=1);

namespace Crom\Addon;

/**
 * Minimal semver constraint matcher (^, ~, >=, <=, >, <, =, * and ranges with || / , / space-and).
 * Avoids a composer/semver dependency on shared hosts that only ship the runtime API.
 */
final class VersionConstraint
{
    public static function matches(?string $constraint, string $version): bool
    {
        $constraint = trim((string) $constraint);
        if ($constraint === '' || $constraint === '*') {
            return true;
        }

        $version = self::normalize($version);

        // OR groups
        foreach (preg_split('/\s*\|\|\s*/', $constraint) ?: [] as $orGroup) {
            if ($orGroup !== '' && self::matchesAndGroup($orGroup, $version)) {
                return true;
            }
        }

        return false;
    }

    private static function matchesAndGroup(string $group, string $version): bool
    {
        $parts = preg_split('/\s*,\s*|\s+(?=[><=!^~])/', trim($group)) ?: [];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '' || $part === '*') {
                continue;
            }
            if (! self::matchesSingle($part, $version)) {
                return false;
            }
        }

        return true;
    }

    private static function matchesSingle(string $constraint, string $version): bool
    {
        if (preg_match('/^\^(.+)$/', $constraint, $m)) {
            $base = self::normalize($m[1]);
            $parts = array_map('intval', explode('.', $base));
            $major = $parts[0];
            $minor = $parts[1] ?? 0;
            if ($major === 0) {
                return self::compare($version, '>=', $base)
                    && self::compare($version, '<', '0.'.($minor + 1).'.0');
            }

            return self::compare($version, '>=', $base)
                && self::compare($version, '<', ($major + 1).'.0.0');
        }

        if (preg_match('/^~(.+)$/', $constraint, $m)) {
            $base = self::normalize($m[1]);
            $parts = array_map('intval', explode('.', $base));
            $major = $parts[0];
            $minor = $parts[1] ?? 0;

            return self::compare($version, '>=', $base)
                && self::compare($version, '<', $major.'.'.($minor + 1).'.0');
        }

        if (preg_match('/^(>=|<=|>|<|!=|=)\s*(.+)$/', $constraint, $m)) {
            return self::compare($version, $m[1], self::normalize($m[2]));
        }

        // Bare version = exact (or as lower bound of that release)
        return self::compare($version, '=', self::normalize($constraint));
    }

    private static function normalize(string $version): string
    {
        $version = ltrim(trim($version), 'vV');
        // Strip pre-release / build metadata (0.1.0-dev → 0.1.0).
        $version = preg_replace('/[-+].*$/', '', $version) ?? $version;
        $parts = explode('.', $version);
        while (count($parts) < 3) {
            $parts[] = '0';
        }

        return implode('.', array_slice($parts, 0, 3));
    }

    private static function compare(string $left, string $op, string $right): bool
    {
        $l = array_map('intval', explode('.', self::normalize($left)));
        $r = array_map('intval', explode('.', self::normalize($right)));
        $cmp = $l <=> $r;

        return match ($op) {
            '>' => $cmp > 0,
            '>=' => $cmp >= 0,
            '<' => $cmp < 0,
            '<=' => $cmp <= 0,
            '!=' => $cmp !== 0,
            '=', '==' => $cmp === 0,
            default => false,
        };
    }
}
