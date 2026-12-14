<?php

declare(strict_types=1);

use Crom\Addon\AddonManager;
use Crom\Cp\Controllers\AddonAssetController;
use Crom\Cp\Controllers\AddonsController;
use Crom\Cp\Controllers\ApiTokensController;
use Crom\Cp\Controllers\AssetsController;
use Crom\Cp\Controllers\AuthController;
use Crom\Cp\Controllers\BackupsController;
use Crom\Cp\Controllers\BlueprintsController;
use Crom\Cp\Controllers\CollectionsController;
use Crom\Cp\Controllers\DashboardController;
use Crom\Cp\Controllers\DistController;
use Crom\Cp\Controllers\EntriesController;
use Crom\Cp\Controllers\FieldsetsController;
use Crom\Cp\Controllers\FormsController;
use Crom\Cp\Controllers\GitController;
use Crom\Cp\Controllers\GlobalsController;
use Crom\Cp\Controllers\GlobalSearchController;
use Crom\Cp\Controllers\GraphiqlController;
use Crom\Cp\Controllers\GroupsController;
use Crom\Cp\Controllers\HealthController;
use Crom\Cp\Controllers\ImportController;
use Crom\Cp\Controllers\JobsController;
use Crom\Cp\Controllers\NavigationController;
use Crom\Cp\Controllers\PasswordController;
use Crom\Cp\Controllers\PermissionsController;
use Crom\Cp\Controllers\PreferencesController;
use Crom\Cp\Controllers\RedirectsController;
use Crom\Cp\Controllers\ResourcesController;
use Crom\Cp\Controllers\SeoHealthController;
use Crom\Cp\Controllers\SettingsController;
use Crom\Cp\Controllers\SiteController;
use Crom\Cp\Controllers\TaxonomiesController;
use Crom\Cp\Controllers\TermsController;
use Crom\Cp\Controllers\TranslationsController;
use Crom\Cp\Controllers\UsersController;
use Crom\Cp\Controllers\UtilitiesController;
use Illuminate\Support\Facades\Route;

Route::prefix(config('crom.cp.route', 'crom'))
    ->name('crom.')
    ->middleware(['web', 'crom.site', 'crom.security'])
    ->group(function () {
        Route::get('_dist/{file}', DistController::class)->name('dist')->where('file', 'crom\.(css|js)|starter\.css|graphiql\.(css|js)');
        Route::get('_addon/{addon}/{file}', AddonAssetController::class)->name('addon.asset');

        Route::middleware('crom.guest')->group(function () {
            Route::get('login', [AuthController::class, 'showLogin'])->name('login');
            Route::post('login', [AuthController::class, 'login'])->name('login.attempt');
            Route::get('forgot-password', [PasswordController::class, 'showForgot'])->name('password.request');
            Route::post('forgot-password', [PasswordController::class, 'sendLink'])->middleware('throttle:6,1')->name('password.email');
            Route::get('reset-password/{token}', [PasswordController::class, 'showReset'])->name('password.reset');
            Route::post('reset-password', [PasswordController::class, 'reset'])->middleware('throttle:6,1')->name('password.update');
        });

        Route::middleware('crom.auth')->group(function () {
            Route::post('logout', [AuthController::class, 'logout'])->name('logout');
            Route::get('/', DashboardController::class)->name('dashboard');
            Route::get('search', GlobalSearchController::class)->name('search');
            Route::post('preferences', PreferencesController::class)->name('preferences');
            Route::post('site', SiteController::class)->name('site');

            Route::get('collections', [CollectionsController::class, 'index'])->name('collections.index');
            Route::post('collections', [CollectionsController::class, 'store'])->name('collections.store');
            Route::put('collections/{collection}', [CollectionsController::class, 'update'])->name('collections.update');
            Route::delete('collections/{collection}', [CollectionsController::class, 'destroy'])->name('collections.destroy');
            Route::post('collections/{collection}/home', [CollectionsController::class, 'setHome'])->name('collections.home');
            Route::get('collections/{collection}', [CollectionsController::class, 'show'])->name('collections.show');
            Route::get('collections/{collection}/translations', TranslationsController::class)->name('collections.translations');
            Route::post('collections/{collection}/tree', [CollectionsController::class, 'saveTree'])->name('collections.tree');
            Route::get('collections/{collection}/create', [EntriesController::class, 'create'])->name('entries.create');
            Route::get('collections/{collection}/entries/{entry}', [EntriesController::class, 'edit'])->name('entries.edit');
            Route::get('entries/search', [EntriesController::class, 'search'])->name('entries.search');

            Route::get('globals', [GlobalsController::class, 'index'])->name('globals.index');
            Route::post('globals', [GlobalsController::class, 'store'])->name('globals.store');
            Route::get('globals/{global}', [GlobalsController::class, 'edit'])->name('globals.edit');
            Route::delete('globals/{global}', [GlobalsController::class, 'destroy'])->name('globals.destroy');

            Route::get('settings', [SettingsController::class, 'index'])->name('settings.index');
            Route::get('settings/{tab}', [SettingsController::class, 'show'])->name('settings.show');
            Route::put('settings/{tab}', [SettingsController::class, 'update'])->name('settings.update');
            Route::post('settings/email/test', [SettingsController::class, 'sendTestEmail'])->name('settings.email.test');
            Route::post('settings/sites/multisite-preview', [SettingsController::class, 'multisitePreview'])->name('settings.multisite.preview');
            Route::post('settings/sites/multisite-run', [SettingsController::class, 'multisiteRun'])->name('settings.multisite.run');

            Route::get('assets', [AssetsController::class, 'index'])->name('assets.index');
            Route::get('assets/browse', [AssetsController::class, 'browse'])->name('assets.browse');
            Route::post('assets/upload', [AssetsController::class, 'upload'])->name('assets.upload');
            Route::patch('assets/meta', [AssetsController::class, 'updateMeta'])->name('assets.meta');
            Route::delete('assets/file', [AssetsController::class, 'destroy'])->name('assets.destroy');
            Route::post('assets/folders', [AssetsController::class, 'createFolder'])->name('assets.folders.store');
            Route::delete('assets/folders', [AssetsController::class, 'deleteFolder'])->name('assets.folders.destroy');

            Route::get('resources/{resource}', [ResourcesController::class, 'show'])->name('resources.show');
            Route::get('resources/{resource}/create', [ResourcesController::class, 'create'])->name('resources.create');
            Route::get('resources/{resource}/search', [ResourcesController::class, 'search'])->name('resources.search');
            Route::get('resources/{resource}/{id}', [ResourcesController::class, 'edit'])->name('resources.edit');

            Route::get('taxonomies', [TaxonomiesController::class, 'index'])->name('taxonomies.index');
            Route::post('taxonomies', [TaxonomiesController::class, 'store'])->name('taxonomies.store');
            Route::get('taxonomies/{taxonomy}', [TaxonomiesController::class, 'show'])->name('taxonomies.show');
            Route::put('taxonomies/{taxonomy}', [TaxonomiesController::class, 'update'])->name('taxonomies.update');
            Route::delete('taxonomies/{taxonomy}', [TaxonomiesController::class, 'destroy'])->name('taxonomies.destroy');
            Route::get('taxonomies/{taxonomy}/terms/create', [TermsController::class, 'create'])->name('terms.create');
            Route::get('taxonomies/{taxonomy}/terms/{term}', [TermsController::class, 'edit'])->name('terms.edit');
            Route::delete('taxonomies/{taxonomy}/terms/{term}', [TermsController::class, 'destroy'])->name('terms.destroy');

            Route::get('navigation', [NavigationController::class, 'index'])->name('navigation.index');
            Route::post('navigation', [NavigationController::class, 'store'])->name('navigation.store');
            Route::get('navigation/{menu}', [NavigationController::class, 'show'])->name('navigation.show');
            Route::put('navigation/{menu}', [NavigationController::class, 'update'])->name('navigation.update');
            Route::delete('navigation/{menu}', [NavigationController::class, 'destroy'])->name('navigation.destroy');

            Route::get('forms', [FormsController::class, 'index'])->name('forms.index');
            Route::post('forms', [FormsController::class, 'store'])->name('forms.store');
            Route::get('forms/{form}', [FormsController::class, 'show'])->name('forms.show');
            Route::put('forms/{form}', [FormsController::class, 'update'])->name('forms.update');
            Route::delete('forms/{form}', [FormsController::class, 'destroy'])->name('forms.destroy');
            Route::get('forms/{form}/export', [FormsController::class, 'export'])->name('forms.export');
            Route::get('forms/{form}/submissions/{submission}', [FormsController::class, 'submission'])->name('forms.submissions.show');
            Route::delete('forms/{form}/submissions/{submission}', [FormsController::class, 'destroySubmission'])->name('forms.submissions.destroy');
            Route::delete('forms/{form}/submissions', [FormsController::class, 'destroySubmissions'])->name('forms.submissions.bulk-destroy');

            Route::get('blueprints', [BlueprintsController::class, 'index'])->name('blueprints.index');
            Route::post('blueprints', [BlueprintsController::class, 'store'])->name('blueprints.store');
            Route::controller(BlueprintsController::class)
                ->prefix('blueprints/{type}/{owner}/{handle}')
                ->where(['type' => 'collections|taxonomies|globals|forms|resources', 'owner' => '[A-Za-z0-9_-]+', 'handle' => '[A-Za-z0-9_-]+'])
                ->group(function () {
                    Route::get('/', 'edit')->name('blueprints.edit');
                    Route::put('/', 'update')->name('blueprints.update');
                    Route::delete('/', 'destroy')->name('blueprints.destroy');
                });

            Route::get('fieldsets', [FieldsetsController::class, 'index'])->name('fieldsets.index');
            Route::post('fieldsets', [FieldsetsController::class, 'store'])->name('fieldsets.store');
            Route::get('fieldsets/{fieldset}', [FieldsetsController::class, 'edit'])->name('fieldsets.edit');
            Route::put('fieldsets/{fieldset}', [FieldsetsController::class, 'update'])->name('fieldsets.update');
            Route::delete('fieldsets/{fieldset}', [FieldsetsController::class, 'destroy'])->name('fieldsets.destroy');

            Route::get('redirects', [RedirectsController::class, 'index'])->name('redirects.index');
            Route::post('redirects', [RedirectsController::class, 'store'])->name('redirects.store');
            Route::delete('redirects', [RedirectsController::class, 'destroy'])->name('redirects.destroy');
            Route::post('redirects/clear-log', [RedirectsController::class, 'clearLog'])->name('redirects.clear-log');
            Route::post('redirects/promote', [RedirectsController::class, 'promote'])->name('redirects.promote');

            Route::get('seo-health', SeoHealthController::class)->name('seo-health');
            Route::get('git', GitController::class)->name('git');

            Route::get('addons', [AddonsController::class, 'index'])->name('addons.index');
            Route::get('addons/{addon}/edit', [AddonsController::class, 'edit'])->name('addons.edit');
            Route::put('addons/{addon}', [AddonsController::class, 'update'])->name('addons.update');
            Route::post('addons/{addon}/enable', [AddonsController::class, 'enable'])->name('addons.enable');
            Route::post('addons/{addon}/disable', [AddonsController::class, 'disable'])->name('addons.disable');

            Route::get('utilities', [UtilitiesController::class, 'index'])->name('utilities.index');
            Route::post('utilities/index', [UtilitiesController::class, 'rebuildIndex'])->name('utilities.index.rebuild');
            Route::post('utilities/search', [UtilitiesController::class, 'rebuildSearch'])->name('utilities.search.rebuild');
            Route::post('utilities/caches', [UtilitiesController::class, 'clearCaches'])->name('utilities.caches.clear');
            Route::post('utilities/static/clear', [UtilitiesController::class, 'clearStaticCache'])->name('utilities.static.clear');
            Route::post('utilities/static/warm', [UtilitiesController::class, 'warmStaticCache'])->name('utilities.static.warm');
            Route::post('utilities/mail', [UtilitiesController::class, 'sendTestEmail'])->name('utilities.mail');
            Route::post('utilities/export', [UtilitiesController::class, 'exportContent'])->name('utilities.export');

            Route::get('import', [ImportController::class, 'index'])->name('import.index');
            Route::get('import/wordpress', [ImportController::class, 'wordpress'])->name('import.wordpress');
            Route::post('import/wordpress/dry-run', [ImportController::class, 'wordpressDryRun'])->name('import.wordpress.dry-run');
            Route::post('import/wordpress/start', [ImportController::class, 'wordpressStart'])->name('import.wordpress.start');
            Route::get('import/csv', [ImportController::class, 'csv'])->name('import.csv');
            Route::post('import/csv/preview', [ImportController::class, 'csvPreview'])->name('import.csv.preview');
            Route::post('import/csv/start', [ImportController::class, 'csvStart'])->name('import.csv.start');
            Route::post('import/export/start', [ImportController::class, 'exportStart'])->name('import.export.start');
            Route::get('import/export/{job}/download', [ImportController::class, 'exportDownload'])->name('import.export.download');
            Route::post('import/zip/start', [ImportController::class, 'zipImportStart'])->name('import.zip.start');

            Route::get('jobs/{job}', [JobsController::class, 'show'])->name('jobs.show');
            Route::post('jobs/{job}/continue', [JobsController::class, 'continue'])->name('jobs.continue');

            Route::get('backups', [BackupsController::class, 'index'])->name('backups.index');
            Route::post('backups', [BackupsController::class, 'store'])->name('backups.store');
            Route::get('backups/{backup}/download', [BackupsController::class, 'download'])->name('backups.download');
            Route::delete('backups/{backup}', [BackupsController::class, 'destroy'])->name('backups.destroy');
            Route::post('backups/{backup}/restore', [BackupsController::class, 'restore'])->name('backups.restore');

            Route::get('health', HealthController::class)->name('health');

            Route::get('graphiql', GraphiqlController::class)->name('graphiql');

            Route::get('groups', [GroupsController::class, 'index'])->name('groups.index');
            Route::get('groups/create', [GroupsController::class, 'create'])->name('groups.create');
            Route::post('groups', [GroupsController::class, 'store'])->name('groups.store');
            Route::get('groups/{group}/edit', [GroupsController::class, 'edit'])->name('groups.edit');
            Route::put('groups/{group}', [GroupsController::class, 'update'])->name('groups.update');
            Route::delete('groups/{group}', [GroupsController::class, 'destroy'])->name('groups.destroy');
            Route::get('permissions', PermissionsController::class)->name('permissions.index');

            Route::get('users', [UsersController::class, 'index'])->name('users.index');
            Route::get('users/create', [UsersController::class, 'create'])->name('users.create');
            Route::post('users', [UsersController::class, 'store'])->name('users.store');
            Route::get('users/{user}/edit', [UsersController::class, 'edit'])->name('users.edit');
            Route::put('users/{user}', [UsersController::class, 'update'])->name('users.update');
            Route::delete('users/{user}', [UsersController::class, 'destroy'])->name('users.destroy');

            Route::get('api-tokens', [ApiTokensController::class, 'index'])->name('api-tokens.index');
            Route::post('api-tokens', [ApiTokensController::class, 'store'])->name('api-tokens.store');
            Route::delete('api-tokens/{token}', [ApiTokensController::class, 'destroy'])->name('api-tokens.destroy');

            app(AddonManager::class)->mapCpRoutes();
        });
    });
