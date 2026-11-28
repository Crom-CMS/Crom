<?php

declare(strict_types=1);

namespace Crom\Support;

use RuntimeException;

/**
 * Small filesystem helpers used by the file stores.
 */
class Files
{
    /**
     * Write a file atomically: write to a temp file in the same directory, then rename.
     */
    public static function atomicWrite(string $path, string $contents): void
    {
        $directory = dirname($path);

        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new RuntimeException("Unable to create directory [{$directory}].");
        }

        $temp = tempnam($directory, '.crom');

        if ($temp === false || file_put_contents($temp, $contents) === false) {
            throw new RuntimeException("Unable to write [{$path}].");
        }

        @chmod($temp, 0644);

        if (! rename($temp, $path)) {
            @unlink($temp);

            throw new RuntimeException("Unable to move temp file to [{$path}].");
        }

        clearstatcache(true, $path);
    }

    public static function delete(string $path): void
    {
        if (is_file($path)) {
            unlink($path);
            clearstatcache(true, $path);
        }
    }

    /**
     * Normalise a relative path and reject traversal attempts.
     */
    public static function safeRelative(?string $path): string
    {
        $path = str_replace('\\', '/', (string) $path);

        if (str_contains($path, "\0")) {
            throw new InvalidPathException('Invalid path.');
        }

        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                throw new InvalidPathException('Path traversal is not allowed.');
            }

            $segments[] = $segment;
        }

        return implode('/', $segments);
    }

    /**
     * Ensure a handle (collection, global, blueprint) only contains safe characters.
     */
    public static function safeHandle(string $handle): string
    {
        if (! preg_match('/^[A-Za-z0-9_\-]+$/', $handle)) {
            throw new InvalidPathException("Invalid handle [{$handle}].");
        }

        return $handle;
    }
}
