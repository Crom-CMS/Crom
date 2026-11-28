<?php

declare(strict_types=1);

namespace Crom\Support;

use Illuminate\Http\UploadedFile;

/**
 * Shared upload hardening: block executables, enforce extension whitelist + MIME.
 */
final class UploadGuard
{
    /** @var list<string> */
    public const FORBIDDEN_EXTENSIONS = [
        'php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'php8',
        'htaccess', 'htpasswd', 'cgi', 'pl', 'py', 'asp', 'aspx', 'jsp',
        'exe', 'sh', 'bash', 'cmd', 'bat', 'com', 'dll', 'so',
    ];

    /**
     * @param  list<string>|null  $allowedExtensions  lowercase extensions without dots
     */
    public static function assertAllowed(UploadedFile $file, ?array $allowedExtensions = null, ?int $maxKilobytes = null): void
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: (string) $file->guessExtension());
        if ($extension === '' || in_array($extension, self::FORBIDDEN_EXTENSIONS, true)) {
            throw new InvalidPathException(__('Files of type [:type] are not allowed.', ['type' => $extension ?: 'unknown']));
        }

        $allowed = $allowedExtensions ?? array_map('strtolower', (array) config('crom.assets.allowed_extensions', []));
        if ($allowed !== [] && ! in_array($extension, $allowed, true)) {
            throw new InvalidPathException(__('Files of type [:type] are not allowed.', ['type' => $extension]));
        }

        if ($maxKilobytes !== null && $file->getSize() !== false && $file->getSize() > $maxKilobytes * 1024) {
            throw new InvalidPathException(__('The file is too large.'));
        }

        $mime = (string) ($file->getMimeType() ?: '');
        if ($mime !== '' && self::mimeLooksExecutable($mime)) {
            throw new InvalidPathException(__('Files of type [:type] are not allowed.', ['type' => $mime]));
        }

        // Extension / MIME mismatch for common images.
        if (in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true) && $mime !== '') {
            $expected = match ($extension) {
                'jpg', 'jpeg' => ['image/jpeg'],
                'png' => ['image/png'],
                'gif' => ['image/gif'],
                'webp' => ['image/webp'],
                default => [],
            };
            if ($expected !== [] && ! in_array($mime, $expected, true) && ! str_starts_with($mime, 'image/')) {
                throw new InvalidPathException(__('File content does not match its extension.'));
            }
        }
    }

    public static function sanitizeSvg(string $contents): string
    {
        // Best-effort scrub when SVG is explicitly allowed. Prefer leaving svg
        // out of crom.assets.allowed_extensions (the default).
        $contents = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $contents) ?? $contents;
        $contents = preg_replace('#<foreignObject\b[^>]*>.*?</foreignObject>#is', '', $contents) ?? $contents;
        $contents = preg_replace('#<(?:use|iframe|object|embed|image)\b[^>]*>.*?</(?:use|iframe|object|embed|image)>#is', '', $contents) ?? $contents;
        $contents = preg_replace('#<(?:use|iframe|object|embed|image)\b[^>]*/?>#is', '', $contents) ?? $contents;
        $contents = preg_replace('#<style\b[^>]*>.*?</style>#is', '', $contents) ?? $contents;
        $contents = preg_replace('/\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $contents) ?? $contents;
        $contents = preg_replace('/\s(xlink:)?href\s*=\s*("\s*(?:javascript|data):[^"]*"|\'\s*(?:javascript|data):[^\']*\')/i', '', $contents) ?? $contents;
        $contents = preg_replace('/\s(?:xlink:)?href\s*=\s*("[^"]*"|\'[^\']*\')/i', '', $contents) ?? $contents;

        return $contents;
    }

    public static function isSvg(string $extension, ?string $mime = null): bool
    {
        return strtolower($extension) === 'svg' || ($mime !== null && str_contains(strtolower($mime), 'svg'));
    }

    public static function safeSvgContentType(): string
    {
        return 'image/svg+xml';
    }

    private static function mimeLooksExecutable(string $mime): bool
    {
        $mime = strtolower($mime);

        return str_contains($mime, 'php')
            || str_contains($mime, 'x-httpd-php')
            || $mime === 'application/x-executable'
            || $mime === 'application/x-msdownload'
            || $mime === 'text/x-php';
    }
}
