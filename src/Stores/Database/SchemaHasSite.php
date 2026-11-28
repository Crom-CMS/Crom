<?php

declare(strict_types=1);

namespace Crom\Stores\Database;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Schema;

/**
 * Detects additive multi-site columns without failing on older schemas mid-migration.
 */
final class SchemaHasSite
{
    /** @var array<string, bool> */
    private static array $cache = [];

    public static function terms(ConnectionInterface $connection): bool
    {
        return self::has($connection, 'crom_terms', 'site');
    }

    public static function globals(ConnectionInterface $connection): bool
    {
        return self::has($connection, 'crom_globals', 'site');
    }

    public static function menus(ConnectionInterface $connection): bool
    {
        return self::has($connection, 'crom_menus', 'site');
    }

    public static function flush(): void
    {
        self::$cache = [];
    }

    private static function has(ConnectionInterface $connection, string $table, string $column): bool
    {
        $key = $connection->getName().'|'.$table.'|'.$column;

        return self::$cache[$key] ??= Schema::connection($connection->getName())->hasColumn($table, $column);
    }
}
