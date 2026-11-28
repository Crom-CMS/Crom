<?php

declare(strict_types=1);

use Crom\Api\Controllers\AssetsController;
use Crom\Api\Controllers\CollectionsController;
use Crom\Api\Controllers\EntriesController;
use Crom\Api\Controllers\FormsController;
use Crom\Api\Controllers\GlobalsController;
use Crom\Api\Controllers\NavigationController;
use Crom\Api\Controllers\OpenApiController;
use Crom\Api\Controllers\ResourcesController;
use Crom\Api\Controllers\SearchController;
use Crom\Api\Controllers\SitesController;
use Crom\Api\Controllers\TaxonomiesController;
use Crom\Api\Middleware\AuthenticateApiToken;
use Crom\Api\Middleware\EnsureApiEnabled;
use Illuminate\Support\Facades\Route;

$prefix = trim((string) config('crom.api.route', 'api/crom'), '/');

Route::prefix($prefix)
    ->name('crom.api.')
    ->middleware([
        EnsureApiEnabled::class,
        'throttle:crom-api',
        AuthenticateApiToken::class,
    ])
    ->group(function () {
        Route::options('{any?}', fn () => response('', 204))->where('any', '.*');

        Route::get('openapi.json', OpenApiController::class)->name('openapi');

        Route::get('collections', [CollectionsController::class, 'index'])->name('collections.index');
        Route::get('collections/{collection}/entries', [EntriesController::class, 'index'])->name('entries.index');
        Route::post('collections/{collection}/entries', [EntriesController::class, 'store'])->name('entries.store');
        Route::get('collections/{collection}/entries/{id}', [EntriesController::class, 'show'])->name('entries.show');
        Route::patch('collections/{collection}/entries/{id}', [EntriesController::class, 'update'])->name('entries.update');
        Route::delete('collections/{collection}/entries/{id}', [EntriesController::class, 'destroy'])->name('entries.destroy');
        Route::get('collections/{collection}/tree', [CollectionsController::class, 'tree'])->name('collections.tree');

        Route::get('taxonomies/{taxonomy}/terms', [TaxonomiesController::class, 'terms'])->name('terms.index');
        Route::post('taxonomies/{taxonomy}/terms', [TaxonomiesController::class, 'storeTerm'])->name('terms.store');
        Route::get('taxonomies/{taxonomy}/terms/{slug}', [TaxonomiesController::class, 'showTerm'])->name('terms.show');
        Route::patch('taxonomies/{taxonomy}/terms/{slug}', [TaxonomiesController::class, 'updateTerm'])->name('terms.update');
        Route::delete('taxonomies/{taxonomy}/terms/{slug}', [TaxonomiesController::class, 'destroyTerm'])->name('terms.destroy');

        Route::get('globals', [GlobalsController::class, 'index'])->name('globals.index');
        Route::get('globals/{handle}', [GlobalsController::class, 'show'])->name('globals.show');

        Route::get('navigation/{handle}/tree', [NavigationController::class, 'tree'])->name('navigation.tree');

        Route::get('assets', [AssetsController::class, 'index'])->name('assets.index');
        Route::get('assets/{id}', [AssetsController::class, 'show'])->where('id', '.*')->name('assets.show');

        Route::get('sites', [SitesController::class, 'index'])->name('sites.index');

        Route::get('search/{index}', SearchController::class)->name('search');

        Route::get('forms/{handle}', [FormsController::class, 'show'])->name('forms.show');
        Route::post('forms/{handle}/submissions', [FormsController::class, 'submit'])->name('forms.submit');

        Route::get('resources/{resource}', [ResourcesController::class, 'index'])->name('resources.index');
        Route::post('resources/{resource}', [ResourcesController::class, 'store'])->name('resources.store');
        Route::get('resources/{resource}/{id}', [ResourcesController::class, 'show'])->name('resources.show');
        Route::patch('resources/{resource}/{id}', [ResourcesController::class, 'update'])->name('resources.update');
        Route::delete('resources/{resource}/{id}', [ResourcesController::class, 'destroy'])->name('resources.destroy');
    });
