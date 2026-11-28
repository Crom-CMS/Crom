<?php

declare(strict_types=1);

namespace Crom\Http;

use Crom\Contracts\AssetRepository;
use Crom\Contracts\GlobalRepository;
use Crom\Settings\Settings;
use Illuminate\Http\JsonResponse;

/**
 * Web app manifest at /site.webmanifest.
 */
class ManifestController
{
    public function __invoke(GlobalRepository $globals, Settings $settings, AssetRepository $assets): JsonResponse
    {
        $seo = $globals->find('seo');
        $name = $settings->siteName();
        $theme = (string) ($seo?->get('theme_color') ?: '#4f46e5');
        $bg = (string) ($seo?->get('background_color') ?: '#ffffff');

        $icons = [];
        $favicon = $settings->faviconPath();
        if ($favicon && ($asset = $assets->find($favicon))) {
            $icons[] = [
                'src' => $asset->url(),
                'sizes' => 'any',
                'type' => $asset->get('mime') ?: 'image/png',
            ];
        }

        foreach (['favicon_192' => 192, 'favicon_512' => 512] as $field => $size) {
            $path = $seo?->get($field);
            $path = is_array($path) ? ($path[0] ?? null) : $path;
            if (is_string($path) && $path !== '' && ($asset = $assets->find($path))) {
                $icons[] = [
                    'src' => $asset->url(),
                    'sizes' => $size.'x'.$size,
                    'type' => $asset->get('mime') ?: 'image/png',
                ];
            }
        }

        return response()->json([
            'name' => $name,
            'short_name' => $name,
            'start_url' => '/',
            'display' => 'standalone',
            'background_color' => $bg,
            'theme_color' => $theme,
            'icons' => $icons,
        ])->header('Content-Type', 'application/manifest+json');
    }
}
