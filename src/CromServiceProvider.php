<?php

declare(strict_types=1);

namespace Crom;

use Crom\Addon\AddonManager;
use Crom\Addon\AddonSettingsRepository;
use Crom\Addon\AddonState;
use Crom\Api\ApiGate;
use Crom\Api\Middleware\HandleApiCors;
use Crom\Api\OpenApiGenerator;
use Crom\Api\ResponseCache;
use Crom\Api\Serializer;
use Crom\Backup\BackupManager;
use Crom\Content\Homepage;
use Crom\Contracts\ApiTokenRepository;
use Crom\Contracts\AssetRepository;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryRepository;
use Crom\Contracts\FormRepository;
use Crom\Contracts\GlobalRepository;
use Crom\Contracts\GroupRepository;
use Crom\Contracts\MenuRepository;
use Crom\Contracts\RevisionRepository;
use Crom\Contracts\SettingsRepository;
use Crom\Contracts\SubmissionRepository;
use Crom\Contracts\TaxonomyRepository;
use Crom\Contracts\TermRepository;
use Crom\Contracts\UserRepository;
use Crom\Doctor\Doctor;
use Crom\Git\GitEnvironment;
use Crom\Git\GitLock;
use Crom\Git\GitLog;
use Crom\Git\GitManager;
use Crom\Git\GitPaths;
use Crom\Git\GitProcess;
use Crom\Git\QueueCommits;
use Crom\GraphQL\MutationRoot;
use Crom\GraphQL\QueryRoot;
use Crom\GraphQL\SchemaBuilder;
use Crom\GraphQL\SchemaCache;
use Crom\Import\Csv\CsvImporter;
use Crom\Import\WordPress\WordPressImportJob;
use Crom\Import\Zip\ContentExporter;
use Crom\Import\Zip\ContentImporter;
use Crom\Index\EntryIndex;
use Crom\Jobs\JobRunner;
use Crom\Jobs\JobStore;
use Crom\Revisions\RevisionManager;
use Crom\Routing\UriBuilder;
use Crom\Scheduling\PublishScheduled;
use Crom\Search\DocumentFactory;
use Crom\Search\SearchManager;
use Crom\Search\UpdateSearchIndex;
use Crom\Settings\Settings;
use Crom\Settings\SettingsApplier;
use Crom\Settings\SitesManager;
use Crom\Sites\Sites;
use Crom\StaticCaching\ApplicationCacher;
use Crom\StaticCaching\FileCacher;
use Crom\StaticCaching\Invalidator;
use Crom\StaticCaching\Middleware\SyncBypassCookie;
use Crom\StaticCaching\NocacheManager;
use Crom\StaticCaching\StaticCache;
use Crom\StaticCaching\UrlToolkit;
use Crom\Stores\ContentConverter;
use Crom\Stores\Database\DatabaseApiTokenRepository;
use Crom\Stores\Database\DatabaseAssetRepository;
use Crom\Stores\Database\DatabaseCollectionRepository;
use Crom\Stores\Database\DatabaseEntryRepository;
use Crom\Stores\Database\DatabaseGlobalRepository;
use Crom\Stores\Database\DatabaseMenuRepository;
use Crom\Stores\Database\DatabaseRevisionRepository;
use Crom\Stores\Database\DatabaseSettingsRepository;
use Crom\Stores\Database\DatabaseSubmissionRepository;
use Crom\Stores\Database\DatabaseTaxonomyRepository;
use Crom\Stores\Database\DatabaseTermRepository;
use Crom\Stores\Database\DatabaseUserRepository;
use Crom\Stores\Drivers;
use Crom\Stores\File\EntryFiles;
use Crom\Stores\File\FileApiTokenRepository;
use Crom\Stores\File\FileAssetRepository;
use Crom\Stores\File\FileCollectionRepository;
use Crom\Stores\File\FileEntryRepository;
use Crom\Stores\File\FileFormRepository;
use Crom\Stores\File\FileGlobalRepository;
use Crom\Stores\File\FileGroupRepository;
use Crom\Stores\File\FileMenuRepository;
use Crom\Stores\File\FileRevisionRepository;
use Crom\Stores\File\FileSettingsRepository;
use Crom\Stores\File\FileSubmissionRepository;
use Crom\Stores\File\FileTaxonomyRepository;
use Crom\Stores\File\FileTermRepository;
use Crom\Stores\File\FileUserRepository;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

/**
 * Registers Crom's services, configuration, routes, views and commands.
 */
class CromServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/crom.php', 'crom');

        $this->app->singleton(Crom::class);
        $this->app->alias(Crom::class, 'crom');
        $this->app->singleton(Sites::class);

        $this->registerStores();
        $this->registerBlueprints();
        $this->registerAuthConfig();

        $this->app->scoped(View\CurrentPage::class);
        $this->registerTemplates();

        $this->app->singleton(AddonState::class);
        $this->app->singleton(AddonSettingsRepository::class);
        $this->app->singleton(AddonManager::class);

        $this->app->singleton(JobStore::class);
        $this->app->singleton(JobRunner::class, function ($app) {
            $runner = new JobRunner($app->make(JobStore::class));
            $runner->register(WordPressImportJob::TYPE, WordPressImportJob::class);
            $runner->register(CsvImporter::TYPE, CsvImporter::class);
            $runner->register(ContentExporter::TYPE, ContentExporter::class);
            $runner->register(ContentImporter::TYPE, ContentImporter::class);

            return $runner;
        });
        $this->app->singleton(BackupManager::class);
        $this->app->singleton(Doctor::class);
    }

    /** @var array<string, class-string> */
    public const CORE_TAGS = [
        'collection' => Templates\Tags\CollectionTag::class,
        'nav' => Templates\Tags\NavTag::class,
        'taxonomy' => Templates\Tags\TaxonomyTag::class,
        'form' => Templates\Tags\FormTag::class,
        'partial' => Templates\Tags\PartialTag::class,
        'page_builder' => Templates\Tags\PageBuilderTag::class,
        'section' => Templates\Tags\SectionTag::class,
        'yield' => Templates\Tags\YieldTag::class,
        'asset' => Templates\Tags\AssetTag::class,
        'search' => Templates\Tags\SearchTag::class,
        'user' => Templates\Tags\UserTag::class,
        'session' => Templates\Tags\SessionTag::class,
        'cache' => Templates\Tags\CacheTag::class,
        'dump' => Templates\Tags\DumpTag::class,
        'crom' => Templates\Tags\CromTag::class,
        'locales' => Templates\Tags\LocalesTag::class,
        'trans' => Templates\Tags\TransTag::class,
        'nocache' => Templates\Tags\NocacheTag::class,
        'resource' => Templates\Tags\ResourceTag::class,
    ];

    private function registerTemplates(): void
    {
        $this->app->singleton(Templates\TagRegistry::class, function (Application $app) {
            $registry = new Templates\TagRegistry($app);

            foreach (self::CORE_TAGS as $name => $class) {
                $registry->register($name, $class);
            }

            return $registry;
        });

        $this->app->singleton(Templates\ModifierRegistry::class, function (Application $app) {
            $registry = new Templates\ModifierRegistry;
            Templates\CoreModifiers::register($registry, $app[Support\Markdown::class]);

            return $registry;
        });

        $this->app->singleton(Templates\TemplateCache::class, fn (Application $app) => new Templates\TemplateCache(
            $app[Templates\TagRegistry::class],
            config('crom.templates.cache_path') ?: null,
        ));

        $this->app->singleton(Templates\Runtime::class, fn (Application $app) => new Templates\Runtime(
            $app[Templates\TemplateCache::class],
            $app[Templates\TagRegistry::class],
            $app[Templates\ModifierRegistry::class],
            $app['view'],
        ));

        $this->callAfterResolving('view', function ($view, Application $app) {
            $view->addExtension('crom.html', 'crom', fn () => new Templates\CromEngine($app[Templates\Runtime::class]));
        });

        Event::listen(CommandFinished::class, function (CommandFinished $event) {
            if (in_array($event->command, ['view:clear', 'optimize:clear'], true)) {
                $this->app[Templates\TemplateCache::class]->clear();
            }
        });
    }

    /** @var array<int, class-string<Fieldtypes\Fieldtype>> */
    public const CORE_FIELDTYPES = [
        Fieldtypes\Text::class,
        Fieldtypes\Textarea::class,
        Fieldtypes\Markdown::class,
        Fieldtypes\RichText::class,
        Fieldtypes\Toggle::class,
        Fieldtypes\Select::class,
        Fieldtypes\Radio::class,
        Fieldtypes\Checkboxes::class,
        Fieldtypes\ButtonGroup::class,
        Fieldtypes\Date::class,
        Fieldtypes\Time::class,
        Fieldtypes\Integer::class,
        Fieldtypes\Range::class,
        Fieldtypes\Slug::class,
        Fieldtypes\Color::class,
        Fieldtypes\Code::class,
        Fieldtypes\Html::class,
        Fieldtypes\Yaml::class,
        Fieldtypes\Icon::class,
        Fieldtypes\Hidden::class,
        Fieldtypes\Section::class,
        Fieldtypes\ListField::class,
        Fieldtypes\ArrayField::class,
        Fieldtypes\Link::class,
        Fieldtypes\Video::class,
        Fieldtypes\Table::class,
        Fieldtypes\Group::class,
        Fieldtypes\Grid::class,
        Fieldtypes\Replicator::class,
        Fieldtypes\PageBuilder::class,
        Fieldtypes\Assets::class,
        Fieldtypes\Files::class,
        Fieldtypes\Entries::class,
        Fieldtypes\Terms::class,
        Fieldtypes\Users::class,
        Fieldtypes\ResourceField::class,
    ];

    private function registerBlueprints(): void
    {
        $this->app->singleton(Support\Markdown::class, fn () => new Support\Markdown((string) config('crom.markdown.html_input', 'escape')));

        $this->app->singleton(Fieldtypes\FieldtypeRegistry::class, function () {
            $registry = new Fieldtypes\FieldtypeRegistry;

            foreach (self::CORE_FIELDTYPES as $class) {
                $registry->register($class);
            }

            return $registry;
        });

        $this->app->singleton(Blueprints\BlueprintRepository::class, fn (Application $app) => new Blueprints\BlueprintRepository(
            (string) config('crom.paths.blueprints'),
            (string) config('crom.paths.fieldsets'),
            $app[CollectionRepository::class],
            dirname(__DIR__).'/resources/blueprints',
        ));
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'crom');
        Blade::anonymousComponentPath(__DIR__.'/../resources/views/components', 'crom');

        $this->bootAddons();
        $this->bootControlPanel();
        $this->bootFrontend();
        $this->bootApi();
        $this->bootGraphQl();
        $this->bootSettings();

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/crom.php' => config_path('crom.php'),
            ], 'crom-config');

            $this->publishes([
                __DIR__.'/../resources/dist' => public_path('vendor/crom'),
            ], ['crom-assets', 'laravel-assets']);

            $this->commands([
                Console\IndexCommand::class,
                Console\IndexClearCommand::class,
                Console\InstallCommand::class,
                Console\MakeUserCommand::class,
                Console\ExportToDatabaseCommand::class,
                Console\ExportToFilesCommand::class,
                Console\MultisiteCommand::class,
                Console\PublishScheduledCommand::class,
                Console\SearchUpdateCommand::class,
                Console\StaticClearCommand::class,
                Console\StaticWarmCommand::class,
                Console\StaticInstallCommand::class,
                Console\MakeResourceCommand::class,
                Console\SeoScanCommand::class,
                Console\MakeAddonCommand::class,
                Console\MakeFieldtypeCommand::class,
                Console\MakeTagCommand::class,
                Console\MakeModifierCommand::class,
                Console\MakeWidgetCommand::class,
                Console\DoctorCommand::class,
                Console\ImportWordpressCommand::class,
                Console\ImportCsvCommand::class,
                Console\ExportCommand::class,
                Console\ImportZipCommand::class,
                Console\BackupCommand::class,
                Console\BenchmarkSeedCommand::class,
                Console\BenchmarkCommand::class,
            ]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('crom:publish-scheduled')->everyMinute();
            $schedule->command('crom:seo:scan')->dailyAt('02:30');

            if (! (bool) config('crom.backups.enabled', true)) {
                return;
            }
            $backup = $schedule->command('crom:backup');
            match ((string) config('crom.backups.schedule', 'daily')) {
                'hourly' => $backup->hourly(),
                'weekly' => $backup->weekly(),
                'off', 'never' => null,
                default => $backup->dailyAt('03:15'),
            };
        });

        Event::listen(Events\EntrySaved::class, [UpdateSearchIndex::class, 'handleEntrySaved']);
        Event::listen(Events\EntryDeleted::class, [UpdateSearchIndex::class, 'handleEntryDeleted']);
        Event::listen(Events\EntryDeleted::class, [Homepage::class, 'released']);
        Event::listen(Events\TermSaved::class, [UpdateSearchIndex::class, 'handleTermSaved']);
        Event::listen(Events\TermDeleted::class, [UpdateSearchIndex::class, 'handleTermDeleted']);
        Event::listen(Events\ResourceSaved::class, [UpdateSearchIndex::class, 'handleResourceSaved']);
        Event::listen(Events\ResourceDeleted::class, [UpdateSearchIndex::class, 'handleResourceDeleted']);

        foreach ([
            Events\EntrySaved::class,
            Events\EntryDeleted::class,
            Events\TermSaved::class,
            Events\TermDeleted::class,
            Events\GlobalSaved::class,
            Events\AssetSaved::class,
            Events\AssetDeleted::class,
            Events\MenuSaved::class,
            Events\MenuDeleted::class,
            Events\ResourceSaved::class,
            Events\ResourceDeleted::class,
        ] as $event) {
            Event::listen($event, [ResponseCache::class, 'handleContentChanged']);
        }

        $this->bootStaticCaching();
        $this->bootGit();
    }

    private function bootAddons(): void
    {
        try {
            $this->app->make(AddonManager::class)->bootAll();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function bootGit(): void
    {
        $this->app->singleton(GitEnvironment::class);
        $this->app->singleton(GitPaths::class);
        $this->app->singleton(GitProcess::class);
        $this->app->singleton(GitLock::class);
        $this->app->singleton(GitLog::class);
        $this->app->singleton(GitManager::class);
        $this->app->singleton(QueueCommits::class);

        $queue = QueueCommits::class;
        Event::listen(Events\EntrySaved::class, [$queue, 'handleEntrySaved']);
        Event::listen(Events\EntryDeleted::class, [$queue, 'handleEntryDeleted']);
        Event::listen(Events\TermSaved::class, [$queue, 'handleTermSaved']);
        Event::listen(Events\TermDeleted::class, [$queue, 'handleTermDeleted']);
        Event::listen(Events\GlobalSaved::class, [$queue, 'handleGlobalSaved']);
        Event::listen(Events\MenuSaved::class, [$queue, 'handleMenuSaved']);
        Event::listen(Events\MenuDeleted::class, [$queue, 'handleMenuDeleted']);
        Event::listen(Events\SettingsSaved::class, [$queue, 'handleSettingsSaved']);
        Event::listen(Events\AssetSaved::class, [$queue, 'handleAssetSaved']);
        Event::listen(Events\AssetDeleted::class, [$queue, 'handleAssetDeleted']);
    }

    private function bootStaticCaching(): void
    {
        $this->app->singleton(UrlToolkit::class);
        $this->app->singleton(NocacheManager::class);
        $this->app->singleton(ApplicationCacher::class);
        $this->app->singleton(FileCacher::class);
        $this->app->singleton(StaticCache::class);
        $this->app->singleton(Invalidator::class);
        $this->app->singleton(StaticCaching\HtaccessInstaller::class);

        Event::listen(Events\EntrySaved::class, [Invalidator::class, 'handleEntrySaved']);
        Event::listen(Events\EntryDeleted::class, [Invalidator::class, 'handleEntryDeleted']);
        Event::listen(Events\TermSaved::class, [Invalidator::class, 'handleTermSaved']);
        Event::listen(Events\TermDeleted::class, [Invalidator::class, 'handleTermDeleted']);
        Event::listen(Events\GlobalSaved::class, [Invalidator::class, 'handleGlobalSaved']);
        Event::listen(Events\MenuSaved::class, [Invalidator::class, 'handleMenuSaved']);
        Event::listen(Events\MenuDeleted::class, [Invalidator::class, 'handleMenuDeleted']);
        Event::listen(Events\AssetSaved::class, [Invalidator::class, 'handleAssetSaved']);
        Event::listen(Events\AssetDeleted::class, [Invalidator::class, 'handleAssetDeleted']);
        Event::listen(Events\RedirectSaved::class, [Invalidator::class, 'handleRedirectSaved']);
        Event::listen(Events\ResourceSaved::class, [Invalidator::class, 'handleResourceSaved']);
        Event::listen(Events\ResourceDeleted::class, [Invalidator::class, 'handleResourceDeleted']);
        Event::listen(Events\SettingsSaved::class, function (Events\SettingsSaved $event): void {
            if (in_array($event->handle, ['general', 'seo', 'maintenance', 'sites', 'email'], true)) {
                $this->app->make(StaticCache::class)->flush();
            }
            if ($event->handle === 'seo') {
                $this->app->make(Seo\SocialImage\SocialImageService::class)->flush();
            }
        });

        Event::listen(Events\EntrySaved::class, [Seo\SocialImage\InvalidateSocialImages::class, 'handleEntrySaved']);
        Event::listen(Events\EntryDeleted::class, [Seo\SocialImage\InvalidateSocialImages::class, 'handleEntryDeleted']);
        Event::listen(Events\TermSaved::class, [Seo\SocialImage\InvalidateSocialImages::class, 'handleTermSaved']);
        Event::listen(Events\TermDeleted::class, [Seo\SocialImage\InvalidateSocialImages::class, 'handleTermDeleted']);
        Event::listen(Events\ResourceSaved::class, [Seo\SocialImage\InvalidateSocialImages::class, 'handleResourceSaved']);
        Event::listen(Events\ResourceDeleted::class, [Seo\SocialImage\InvalidateSocialImages::class, 'handleResourceDeleted']);
        Event::listen(Events\GlobalSaved::class, [Seo\SocialImage\InvalidateSocialImages::class, 'handleGlobalSaved']);

        // Keep crom_static_bypass in sync so Apache never serves editors a stale file.
        $this->app->make('router')->pushMiddlewareToGroup('web', SyncBypassCookie::class);
        $this->app->make('router')->pushMiddlewareToGroup('web', Http\Middleware\MaintenanceMode::class);

        // Harden session cookies for the CP (hosts may still override in config/session.php).
        if (! $this->app->configurationIsCached()) {
            $secure = str_starts_with((string) config('app.url'), 'https://');
            config([
                'session.http_only' => true,
                'session.same_site' => config('session.same_site', 'lax'),
                'session.secure' => config('session.secure') ?? $secure,
            ]);
        }
    }

    private function bootApi(): void
    {
        RateLimiter::for('crom-api', fn (Request $request) => Limit::perMinute(max(1, (int) config('crom.api.throttle', 60)))
            ->by('crom-api|'.($request->bearerToken() ?: $request->ip())));

        $this->app->singleton(ResponseCache::class);
        $this->app->singleton(ApiGate::class);
        $this->app->singleton(Serializer::class);
        $this->app->singleton(OpenApiGenerator::class);

        // Ahead of Laravel's HandleCors so crom.api.cors wins for the API prefix (incl. OPTIONS).
        if ($this->app->bound(Kernel::class)) {
            $kernel = $this->app->make(Kernel::class);
            if (method_exists($kernel, 'prependMiddleware')) {
                $kernel->prependMiddleware(HandleApiCors::class);
            }
        }

        $this->loadRoutesFrom(__DIR__.'/../routes/api.php');
    }

    private function bootGraphQl(): void
    {
        $this->app->singleton(QueryRoot::class);
        $this->app->singleton(MutationRoot::class);
        $this->app->singleton(SchemaBuilder::class);
        $this->app->singleton(SchemaCache::class);

        $this->loadRoutesFrom(__DIR__.'/../routes/graphql.php');
    }

    private function registerAuthConfig(): void
    {
        $config = $this->app['config'];

        $config->set('auth.guards.crom', $config->get('auth.guards.crom', ['driver' => 'session', 'provider' => 'crom']));
        $config->set('auth.providers.crom', $config->get('auth.providers.crom', ['driver' => 'crom']));
        $config->set('auth.passwords.crom', $config->get('auth.passwords.crom', [
            'provider' => 'crom',
            'driver' => 'cache',
            'store' => null,
            'expire' => 60,
            'throttle' => 60,
        ]));
    }

    private function bootControlPanel(): void
    {
        Auth::provider('crom', fn (Application $app) => new Cp\Auth\CromUserProvider($app[UserRepository::class], $app['hash']));

        $router = $this->app['router'];
        $router->aliasMiddleware('crom.auth', Cp\Middleware\Authenticate::class);
        $router->aliasMiddleware('crom.guest', Cp\Middleware\RedirectIfAuthenticated::class);
        $router->aliasMiddleware('crom.site', Http\Middleware\ResolveSite::class);
        $router->aliasMiddleware('crom.security', Http\Middleware\SecurityHeaders::class);

        // CP layout already loads @livewireStyles / @livewireScripts. Auto-injection
        // would also leak into cached front-end HTML after any Livewire CP request
        // in the same PHP process (shared hosting / tests).
        config(['livewire.inject_assets' => false]);

        // CP layout already ships @livewireStyles / @livewireScripts. Auto-inject
        // would leak Livewire assets into front-end HTML (and break static cache equality).
        config(['livewire.inject_assets' => false]);

        Livewire::component('crom-entry-editor', Cp\Livewire\EntryEditor::class);
        Livewire::component('crom-entry-list', Cp\Livewire\EntryList::class);
        Livewire::component('crom-global-editor', Cp\Livewire\GlobalEditor::class);
        Livewire::component('crom-term-editor', Cp\Livewire\TermEditor::class);
        Livewire::component('crom-resource-list', Cp\Livewire\ResourceList::class);
        Livewire::component('crom-resource-editor', Cp\Livewire\ResourceEditor::class);
        Livewire::component('crom-seo-health', Cp\Livewire\SeoHealthDashboard::class);
        Livewire::component('crom-git', Cp\Livewire\GitDashboard::class);
        Livewire::addPersistentMiddleware([Cp\Middleware\Authenticate::class]);

        if (config('crom.cp.enabled', true)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/cp.php');
        }
    }

    private function bootFrontend(): void
    {
        Blade::directive('cromSeo', fn (string $expression) => '<?php echo app(\Crom\Seo\SeoTags::class)->render('.($expression ?: 'null').'); ?>');

        Blade::directive('cromNocache', fn () => '<?php echo app(\\Crom\\StaticCaching\\NocacheManager::class)->bladeRegion(function (array $__cromNocacheData) { extract($__cromNocacheData, EXTR_SKIP); ?>');
        Blade::directive('endCromNocache', fn () => '<?php }, \\Crom\\StaticCaching\\NocacheManager::bladeViewData(get_defined_vars())); ?>');

        RateLimiter::for('crom-forms', fn (Request $request) => Limit::perMinute(max(1, (int) config('crom.forms.throttle', 10)))
            ->by('crom-forms|'.$request->ip()));

        $this->loadRoutesFrom(__DIR__.'/../routes/forms.php');

        if (config('crom.routes.enabled', true)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        }
    }

    private function registerStores(): void
    {
        $content = fn (): string => (string) config('crom.paths.content');
        $connection = fn (Application $app): ConnectionInterface => $app['db']->connection(config('crom.database.connection'));

        $this->app->singleton(UriBuilder::class);
        $this->app->singleton(EntryFiles::class, fn () => new EntryFiles($content()));
        $this->app->singleton(ContentConverter::class);

        $this->app->singleton(CollectionRepository::class, fn (Application $app) => Drivers::for('collections') === Drivers::DATABASE
            ? new DatabaseCollectionRepository($connection($app))
            : new FileCollectionRepository($content()));

        $this->app->singleton(GlobalRepository::class, fn (Application $app) => Drivers::for('globals') === Drivers::DATABASE
            ? new DatabaseGlobalRepository($connection($app), $app['events'])
            : new FileGlobalRepository($content(), $app['events']));

        $this->app->singleton(TaxonomyRepository::class, fn (Application $app) => Drivers::for('taxonomies') === Drivers::DATABASE
            ? new DatabaseTaxonomyRepository($connection($app))
            : new FileTaxonomyRepository($content()));

        $this->app->singleton(MenuRepository::class, fn (Application $app) => Drivers::for('navigation') === Drivers::DATABASE
            ? new DatabaseMenuRepository($connection($app))
            : new FileMenuRepository($content()));

        $this->app->singleton(GroupRepository::class, fn () => new FileGroupRepository($content()));
        $this->app->singleton(FormRepository::class, fn () => new FileFormRepository($content()));
        $this->app->singleton(Seo\RedirectRepository::class, fn () => new Seo\RedirectRepository($content().'/redirects.yaml'));
        $this->app->singleton(Seo\NotFoundLog::class, fn () => new Seo\NotFoundLog((string) config('crom.seo.not_found_log', storage_path('crom/not-found.yaml'))));
        $this->app->singleton(Seo\SocialImage\TextLayout::class);
        $this->app->singleton(Seo\SocialImage\SocialImageTemplate::class);
        $this->app->singleton(Seo\SocialImage\SocialImageGenerator::class);
        $this->app->singleton(Seo\SocialImage\SocialImageService::class);
        $this->app->singleton(Seo\Health\ScanContext::class);
        $this->app->singleton(Seo\Health\HealthReportStore::class, fn () => new Seo\Health\HealthReportStore(
            (string) config('crom.seo.health.report_path', storage_path('crom/seo-report.json'))
        ));
        $this->app->singleton(Seo\Health\PageProbe::class);
        $this->app->singleton(Seo\Health\HealthScanner::class);
        $this->app->singleton(Cp\UserPreferences::class, fn () => new Cp\UserPreferences((string) config('crom.paths.preferences', storage_path('crom/preferences'))));
        $this->app->singleton(Cp\GlobalSearch::class);

        $this->app->singleton(SubmissionRepository::class, fn (Application $app) => Drivers::for('submissions') === Drivers::DATABASE
            ? new DatabaseSubmissionRepository($connection($app))
            : new FileSubmissionRepository((string) (config('crom.paths.submissions') ?: storage_path('crom/submissions'))));

        $this->app->singleton(RevisionRepository::class, fn (Application $app) => Drivers::for('revisions') === Drivers::DATABASE
            ? new DatabaseRevisionRepository($connection($app))
            : new FileRevisionRepository((string) (config('crom.paths.revisions') ?: storage_path('crom/revisions'))));

        $this->app->singleton(RevisionManager::class);
        $this->app->singleton(PublishScheduled::class);
        $this->app->singleton(Resources\ResourceManager::class);
        $this->app->singleton(Resources\ResourceWriter::class);
        $this->app->singleton(DocumentFactory::class);
        $this->app->singleton(SearchManager::class, fn (Application $app) => new SearchManager(
            $app->make(DocumentFactory::class),
            $app->make(EntryRepository::class),
            $app->make(CollectionRepository::class),
            $app->make(TaxonomyRepository::class),
            $app->make(TermRepository::class),
            $app->make(Sites::class),
            $connection($app),
            $app->make(Resources\ResourceManager::class),
        ));

        $this->app->singleton(TermRepository::class, fn (Application $app) => Drivers::for('terms') === Drivers::DATABASE
            ? new DatabaseTermRepository($connection($app))
            : new FileTermRepository($content()));

        $this->app->singleton(EntryIndex::class, fn (Application $app) => new EntryIndex(
            $app[CollectionRepository::class],
            $app[EntryFiles::class],
            $app[UriBuilder::class],
            $app['cache'],
            config('crom.index.cache_store'),
            filter_var(config('crom.index.watch', true), FILTER_VALIDATE_BOOL),
        ));

        $this->app->singleton(EntryRepository::class, fn (Application $app) => Drivers::for('entries') === Drivers::DATABASE
            ? new DatabaseEntryRepository($app[CollectionRepository::class], $app[UriBuilder::class], $app['events'], $connection($app))
            : $app->make(FileEntryRepository::class));

        $this->app->singleton(UserRepository::class, fn (Application $app) => Drivers::for('users') === Drivers::DATABASE
            ? new DatabaseUserRepository($connection($app), $app['events'])
            : new FileUserRepository($content(), $app['events']));

        $this->app->singleton(AssetRepository::class, fn (Application $app) => Drivers::for('assets') === Drivers::DATABASE
            ? new DatabaseAssetRepository(
                $app['filesystem'],
                (string) config('crom.assets.disk', 'public'),
                (string) config('crom.assets.path', 'assets'),
                (array) config('crom.assets.allowed_extensions', []),
                $app['events'],
                $connection($app),
            )
            : new FileAssetRepository(
                $app['filesystem'],
                (string) config('crom.assets.disk', 'public'),
                (string) config('crom.assets.path', 'assets'),
                (array) config('crom.assets.allowed_extensions', []),
                $app['events'],
            ));

        $this->app->singleton(ApiTokenRepository::class, fn (Application $app) => Drivers::for('api_tokens') === Drivers::DATABASE
            ? new DatabaseApiTokenRepository($connection($app))
            : new FileApiTokenRepository((string) (config('crom.paths.api_tokens') ?: storage_path('crom/api-tokens'))));

        $this->app->singleton(SettingsRepository::class, fn (Application $app) => Drivers::for('settings') === Drivers::DATABASE
            ? new DatabaseSettingsRepository($connection($app), $app['events'])
            : new FileSettingsRepository($content(), $app['events']));

        $this->app->singleton(Settings::class);
        $this->app->singleton(SitesManager::class);
        $this->app->singleton(SettingsApplier::class);
    }

    private function bootSettings(): void
    {
        try {
            $this->app->make(SettingsApplier::class)->apply();
        } catch (\Throwable) {
            // Storage may not be ready yet (first migrate / missing table).
        }

        // Applying settings may resolve globals → Sites; flush so later config()
        // overrides (and the current request) rebuild the site list.
        $this->app->make(Sites::class)->flush();
    }
}
