<?php

declare(strict_types=1);

namespace Crom\Cp;

/**
 * URLs of the prebuilt CP assets: the published copy in public/vendor/crom when
 * present, otherwise a route that streams them from the package.
 */
final class CpAssets
{
    public const FILES = [
        'crom.css' => 'text/css',
        'crom.js' => 'application/javascript',
        'starter.css' => 'text/css',
        'graphiql.css' => 'text/css',
        'graphiql.js' => 'application/javascript',
    ];

    public static function url(string $file): string
    {
        $source = self::path($file);
        $sourceTime = is_file($source) ? (int) filemtime($source) : 0;
        $version = $sourceTime ? substr(md5((string) $sourceTime), 0, 8) : 'dev';
        $published = public_path('vendor/crom/'.$file);

        // A published copy older than the package's build is stale (package updated, not re-published).
        if (is_file($published) && filemtime($published) >= $sourceTime) {
            return asset('vendor/crom/'.$file).'?v='.$version;
        }

        return route('crom.dist', ['file' => $file, 'v' => $version]);
    }

    public static function path(string $file): string
    {
        return dirname(__DIR__, 2).'/resources/dist/'.$file;
    }
}
