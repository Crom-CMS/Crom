<?php

declare(strict_types=1);

namespace Crom\Settings;

/**
 * Detects which advanced feature keys are locked by .env / explicit config.
 */
final class ConfigLock
{
    /** @var array<string, string> handle => env var */
    public const ENV_KEYS = [
        'static_caching' => 'CROM_STATIC_CACHE',
        'api' => 'CROM_API',
        'graphql' => 'CROM_GRAPHQL',
        'revisions' => 'CROM_REVISIONS',
        'search_auto_update' => 'CROM_SEARCH_AUTO_UPDATE',
        'git' => 'CROM_GIT',
        'git_auto_commit' => 'CROM_GIT_AUTO_COMMIT',
        'git_auto_push' => 'CROM_GIT_AUTO_PUSH',
        'git_remote' => 'CROM_GIT_REMOTE',
        'git_branch' => 'CROM_GIT_BRANCH',
        'git_content_branch' => 'CROM_GIT_CONTENT_BRANCH',
        'backups' => 'CROM_BACKUPS',
        'backups_schedule' => 'CROM_BACKUPS_SCHEDULE',
        'backups_retention' => 'CROM_BACKUPS_RETENTION',
        'backups_include_assets' => 'CROM_BACKUPS_INCLUDE_ASSETS',
    ];

    public static function locked(string $key): bool
    {
        $env = self::ENV_KEYS[$key] ?? null;

        if ($env === null) {
            return false;
        }

        // Env::get returns null when the variable is absent from the environment.
        $value = $_ENV[$env] ?? $_SERVER[$env] ?? getenv($env);

        if ($value === false) {
            return false;
        }

        return $value !== null && $value !== '';
    }

    /**
     * @return array<string, bool>
     */
    public static function map(): array
    {
        $out = [];
        foreach (array_keys(self::ENV_KEYS) as $key) {
            $out[$key] = self::locked($key);
        }

        return $out;
    }
}
