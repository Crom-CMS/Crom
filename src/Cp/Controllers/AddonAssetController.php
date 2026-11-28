<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Addon\AddonManager;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves add-on dist CSS/JS (no CDN).
 */
class AddonAssetController
{
    public function __invoke(string $addon, string $file): BinaryFileResponse
    {
        $file = basename($file);
        $assets = app(AddonManager::class)->assets()[$addon] ?? null;
        abort_unless(is_array($assets), 404);

        $allowed = array_merge($assets['scripts'] ?? [], $assets['stylesheets'] ?? []);
        abort_unless(in_array($file, $allowed, true), 404);

        $path = rtrim($assets['dist'], '/').'/'.$file;
        abort_unless(is_file($path), 404);

        $mime = str_ends_with($file, '.css') ? 'text/css' : (str_ends_with($file, '.js') ? 'application/javascript' : 'application/octet-stream');

        return response()->file($path, [
            'Content-Type' => $mime.'; charset=utf-8',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
