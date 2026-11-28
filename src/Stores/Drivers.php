<?php

declare(strict_types=1);

namespace Crom\Stores;

/**
 * Resolves the configured storage driver for a repository.
 */
final class Drivers
{
    public const FILE = 'file';

    public const DATABASE = 'database';

    /** Repositories that can use either driver. */
    public const SWITCHABLE = [
        'entries',
        'terms',
        'users',
        'submissions',
        'collections',
        'globals',
        'taxonomies',
        'navigation',
        'assets',
        'revisions',
        'api_tokens',
        'settings',
    ];

    public static function for(string $repository): string
    {
        $driver = config("crom.storage.{$repository}") ?: config('crom.storage.default', self::FILE);

        return $driver === self::DATABASE ? self::DATABASE : self::FILE;
    }

    public static function usesDatabase(): bool
    {
        foreach (self::SWITCHABLE as $repository) {
            if (self::for($repository) === self::DATABASE) {
                return true;
            }
        }

        return false;
    }
}
