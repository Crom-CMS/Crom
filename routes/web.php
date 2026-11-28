<?php

declare(strict_types=1);

use Crom\Http\FrontendController;
use Crom\Http\ImageController;
use Crom\Http\ManifestController;
use Crom\Http\Middleware\ApplyRedirects;
use Crom\Http\Middleware\ResolveSite;
use Crom\Http\SeoController;
use Crom\Http\SocialImageController;
use Crom\StaticCaching\Middleware\CacheResponse;
use Crom\StaticCaching\NocacheController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', ResolveSite::class])->group(function () {
    Route::get('!/crom/img/{params}/{path}', ImageController::class)
        ->where(['params' => '[A-Za-z0-9_.-]+', 'path' => '.*'])
        ->name('crom.image');

    Route::get('!/crom/og/{site}/{entry}.png', [SocialImageController::class, 'entry'])
        ->where(['site' => '[A-Za-z0-9_-]+', 'entry' => '[A-Za-z0-9_-]+'])
        ->name('crom.og.entry');
    Route::get('!/crom/og/{site}/term/{taxonomy}/{slug}.png', [SocialImageController::class, 'term'])
        ->where(['site' => '[A-Za-z0-9_-]+', 'taxonomy' => '[A-Za-z0-9_-]+', 'slug' => '[A-Za-z0-9_-]+'])
        ->name('crom.og.term');
    Route::get('!/crom/og/{site}/resource/{resource}/{id}.png', [SocialImageController::class, 'resource'])
        ->where(['site' => '[A-Za-z0-9_-]+', 'resource' => '[A-Za-z0-9_-]+', 'id' => '[A-Za-z0-9_-]+'])
        ->name('crom.og.resource');

    Route::post('!/crom/nocache', NocacheController::class)->name('crom.nocache');

    Route::get('site.webmanifest', ManifestController::class)->name('crom.manifest');

    if (config('crom.seo.sitemap', true)) {
        Route::get('sitemap.xml', [SeoController::class, 'sitemap'])->name('crom.sitemap');
        Route::get('sitemaps/{collection}/{page}.xml', [SeoController::class, 'sitemapPage'])
            ->where(['collection' => '[A-Za-z0-9_-]+', 'page' => '[0-9]+'])
            ->name('crom.sitemap.page');
    }

    if (config('crom.seo.robots', true)) {
        Route::get('robots.txt', [SeoController::class, 'robots'])->name('crom.robots');
    }

    Route::middleware([ApplyRedirects::class, CacheResponse::class])->group(function () {
        // Resource routes are matched inside FrontendController so crom.resources
        // config changes (e.g. in tests) take effect without reloading routes.
        Route::fallback(FrontendController::class)->name('crom.frontend');
    });
});
