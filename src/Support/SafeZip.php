<?php

declare(strict_types=1);

namespace Crom\Support;

use Illuminate\Support\Facades\File;
use ZipArchive;

/**
 * Zip helpers with zip-slip protection and size guards.
 */
final class SafeZip
{
    public static function available(): bool
    {
        return class_exists(ZipArchive::class);
    }

    public static function missingMessage(): string
    {
        return __('The PHP zip extension is not available on this server. Install or enable ext-zip to use export, import and backups.');
    }

    /**
     * Extract a zip into $destDir. Rejects path traversal and oversized archives.
     *
     * @throws \RuntimeException
     */
    public static function extract(string $zipPath, string $destDir, int $maxFiles = 50_000, int $maxUncompressedBytes = 1_073_741_824): int
    {
        if (! self::available()) {
            throw new \RuntimeException(self::missingMessage());
        }

        File::ensureDirectoryExists($destDir);
        $destReal = realpath($destDir);
        if ($destReal === false) {
            throw new \RuntimeException(__('Could not resolve destination directory.'));
        }

        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new \RuntimeException(__('Could not open the zip archive.'));
        }

        try {
            if ($zip->numFiles > $maxFiles) {
                throw new \RuntimeException(__('Zip archive has too many files (:count).', ['count' => $zip->numFiles]));
            }

            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if ($stat === false) {
                    continue;
                }
                $name = (string) ($stat['name'] ?? '');
                if ($name === '' || str_ends_with($name, '/')) {
                    continue;
                }
                if (! self::isSafeEntryName($name)) {
                    throw new \RuntimeException(__('Zip archive contains an unsafe path: :path', ['path' => $name]));
                }
                $total += (int) ($stat['size'] ?? 0);
                if ($total > $maxUncompressedBytes) {
                    throw new \RuntimeException(__('Zip archive uncompressed size exceeds the limit.'));
                }
            }

            $extracted = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if ($name === false || $name === '' || str_ends_with($name, '/')) {
                    if (is_string($name) && $name !== '' && self::isSafeEntryName($name)) {
                        File::ensureDirectoryExists($destReal.'/'.rtrim($name, '/'));
                    }

                    continue;
                }
                if (! self::isSafeEntryName($name)) {
                    throw new \RuntimeException(__('Zip archive contains an unsafe path: :path', ['path' => $name]));
                }

                $target = $destReal.'/'.$name;
                $parent = dirname($target);
                File::ensureDirectoryExists($parent);
                $parentReal = realpath($parent);
                if ($parentReal === false || ! str_starts_with($parentReal, $destReal)) {
                    throw new \RuntimeException(__('Zip archive contains an unsafe path: :path', ['path' => $name]));
                }

                $stream = $zip->getStream($name);
                if ($stream === false) {
                    throw new \RuntimeException(__('Could not read zip entry: :path', ['path' => $name]));
                }
                $out = fopen($target, 'wb');
                if ($out === false) {
                    fclose($stream);
                    throw new \RuntimeException(__('Could not write extracted file.'));
                }
                stream_copy_to_stream($stream, $out);
                fclose($out);
                fclose($stream);
                $extracted++;
            }

            return $extracted;
        } finally {
            $zip->close();
        }
    }

    public static function isSafeEntryName(string $name): bool
    {
        $name = str_replace('\\', '/', $name);
        if ($name === '' || str_starts_with($name, '/') || str_contains($name, "\0")) {
            return false;
        }
        foreach (explode('/', $name) as $part) {
            if ($part === '..') {
                return false;
            }
        }

        return true;
    }

    /**
     * Add a directory tree to an open ZipArchive under $prefix.
     */
    public static function addDirectory(ZipArchive $zip, string $path, string $prefix): void
    {
        if (! is_dir($path)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($iterator as $file) {
            $relative = $prefix.'/'.ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($path))), '/');
            if ($file->isDir()) {
                $zip->addEmptyDir($relative);
            } else {
                $zip->addFile($file->getPathname(), $relative);
            }
        }
    }
}
