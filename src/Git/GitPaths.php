<?php

declare(strict_types=1);

namespace Crom\Git;

/**
 * Resolves tracked paths and refuses secret-looking files under them.
 */
final class GitPaths
{
    /** @var list<string> */
    public const DEFAULT_PATHS = [
        'content',
        'resources/blueprints',
        'resources/fieldsets',
        'config/crom.php',
        'content/sites.yaml',
        'content/settings',
    ];

    /** @var list<string> */
    private const SECRET_PATTERNS = [
        '/^\.env(\..+)?$/i',
        '/\.key$/i',
        '/credentials/i',
        '/^id_rsa/i',
        '/^id_ed25519/i',
        '/\.pem$/i',
        '/\.p12$/i',
    ];

    /**
     * Tracked paths relative to the repo root (normalized, no leading ./).
     *
     * @return list<string>
     */
    public function tracked(): array
    {
        $paths = config('crom.git.paths', self::DEFAULT_PATHS);
        if (! is_array($paths) || $paths === []) {
            $paths = self::DEFAULT_PATHS;
        }

        $out = [];
        foreach ($paths as $path) {
            if (! is_string($path) || $path === '') {
                continue;
            }
            $normalized = $this->normalize($path);
            if ($normalized === '' || str_contains($normalized, '..')) {
                continue;
            }
            $out[] = $normalized;
        }

        return array_values(array_unique($out));
    }

    public function repoPath(): string
    {
        return rtrim((string) config('crom.git.path', base_path()), DIRECTORY_SEPARATOR);
    }

    /**
     * Absolute filesystem paths for tracked entries that exist.
     *
     * @return list<string>
     */
    public function absoluteTracked(): array
    {
        $repo = $this->repoPath();
        $out = [];
        foreach ($this->tracked() as $relative) {
            $absolute = $repo.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
            if (file_exists($absolute)) {
                $out[] = $absolute;
            }
        }

        return $out;
    }

    /**
     * Scan candidate relative paths (as git would stage them) for secrets.
     *
     * @param  list<string>  $relativePaths
     * @return list<string> matching secret paths
     */
    public function findSecrets(array $relativePaths): array
    {
        $hits = [];
        foreach ($relativePaths as $path) {
            $base = basename(str_replace('\\', '/', $path));
            foreach (self::SECRET_PATTERNS as $pattern) {
                if (preg_match($pattern, $base) || preg_match($pattern, str_replace('\\', '/', $path))) {
                    $hits[] = $path;
                    break;
                }
            }
        }

        return array_values(array_unique($hits));
    }

    /**
     * Whether a relative path falls under a tracked path.
     */
    public function isTracked(string $relative): bool
    {
        $relative = $this->normalize($relative);
        foreach ($this->tracked() as $tracked) {
            if ($relative === $tracked || str_starts_with($relative, $tracked.'/')) {
                return true;
            }
        }

        return false;
    }

    private function normalize(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $path = ltrim($path, '/');

        return rtrim($path, '/');
    }
}
