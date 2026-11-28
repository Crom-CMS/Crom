<?php

declare(strict_types=1);

namespace Crom;

use Crom\Content\Asset;
use Crom\Content\Collection as ContentCollection;
use Crom\Content\Entry;
use Crom\Content\GlobalSet;
use Crom\Content\Taxonomy;
use Crom\Content\Term;
use Crom\Contracts\ApiTokenRepository;
use Crom\Contracts\AssetRepository;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryQuery;
use Crom\Contracts\EntryRepository;
use Crom\Contracts\FormRepository;
use Crom\Contracts\GlobalRepository;
use Crom\Contracts\MenuRepository;
use Crom\Contracts\RevisionRepository;
use Crom\Contracts\SettingsRepository;
use Crom\Contracts\SubmissionRepository;
use Crom\Contracts\TaxonomyRepository;
use Crom\Contracts\TermRepository;
use Crom\Contracts\UserRepository;
use Crom\Sites\Site;
use Crom\Sites\Sites;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Collection;

/**
 * Main entry point of the Crom API, exposed through the Crom facade.
 *
 * Methods marked @api are the stable public surface for add-ons and app code.
 */
class Crom
{
    /** @api */
    public const VERSION = '1.0.1';

    public function __construct(private readonly Container $app) {}

    public function version(): string
    {
        return self::VERSION;
    }

    /**
     * Start an entry query, optionally scoped to one or more collections.
     *
     * @param  string|array<int, string>|null  $collection
     */
    public function entries(string|array|null $collection = null): EntryQuery
    {
        $query = $this->app->make(EntryRepository::class)->query();

        return $collection === null ? $query : $query->whereCollection($collection);
    }

    public function entry(string $id): ?Entry
    {
        return $this->app->make(EntryRepository::class)->find($id);
    }

    public function findByUri(string $uri, ?string $site = null): ?Entry
    {
        return $this->app->make(EntryRepository::class)->findByUri($uri, $site);
    }

    /**
     * @return Collection<string, Site>
     */
    public function sites(): Collection
    {
        return $this->app->make(Sites::class)->all();
    }

    public function site(?string $handle = null): Site
    {
        $sites = $this->app->make(Sites::class);

        return $handle === null ? $sites->current() : ($sites->find($handle) ?? throw new \InvalidArgumentException("Unknown site [{$handle}]."));
    }

    public function defaultSite(): Site
    {
        return $this->app->make(Sites::class)->default();
    }

    public function setSite(string|Site $site): Site
    {
        $sites = $this->app->make(Sites::class);

        return $site instanceof Site
            ? tap($site, fn (Site $s) => $sites->setCurrent($s))
            : $sites->setCurrentHandle($site);
    }

    public function collection(string $handle): ?ContentCollection
    {
        return $this->app->make(CollectionRepository::class)->find($handle);
    }

    /**
     * @return Collection<string, ContentCollection>
     */
    public function collections(): Collection
    {
        return $this->app->make(CollectionRepository::class)->all();
    }

    public function global(string $handle): ?GlobalSet
    {
        return $this->app->make(GlobalRepository::class)->find($handle);
    }

    /**
     * @return Collection<string, GlobalSet>
     */
    public function globals(): Collection
    {
        return $this->app->make(GlobalRepository::class)->all();
    }

    public function taxonomy(string $handle): ?Taxonomy
    {
        return $this->app->make(TaxonomyRepository::class)->find($handle);
    }

    /**
     * @return Collection<string, Taxonomy>
     */
    public function taxonomies(): Collection
    {
        return $this->app->make(TaxonomyRepository::class)->all();
    }

    /**
     * Terms of a taxonomy, keyed by slug and sorted by title.
     *
     * @return Collection<string, Term>
     */
    public function terms(string $taxonomy): Collection
    {
        return $this->app->make(TermRepository::class)->all($taxonomy);
    }

    public function term(string $taxonomy, string $slug): ?Term
    {
        return $this->app->make(TermRepository::class)->find($taxonomy, $slug);
    }

    public function form(string $handle): ?Forms\Form
    {
        return $this->app->make(FormRepository::class)->find($handle);
    }

    /**
     * @return Collection<string, Forms\Form>
     */
    public function forms(): Collection
    {
        return $this->app->make(FormRepository::class)->all();
    }

    public function menu(string $handle): ?Navigation\Menu
    {
        return $this->app->make(MenuRepository::class)->find($handle);
    }

    /**
     * @return Collection<string, Navigation\Menu>
     */
    public function menus(): Collection
    {
        return $this->app->make(MenuRepository::class)->all();
    }

    /**
     * Items of a menu, or else the navigation of a collection.
     *
     * @return Collection<int, Navigation\NavItem>
     */
    public function nav(string $handle, ?int $depth = null, bool $includeHome = true): Collection
    {
        return $this->app->make(Navigation\Nav::class)->for($handle, $depth, null, $includeHome);
    }

    public function asset(string $path): ?Asset
    {
        return $this->app->make(AssetRepository::class)->find($path);
    }

    public function users(): UserRepository
    {
        return $this->app->make(UserRepository::class);
    }

    /**
     * Register a custom fieldtype.
     *
     * @api
     *
     * @param  class-string<Fieldtypes\Fieldtype>  $class
     */
    public function fieldtype(string $class): void
    {
        $this->app->make(Fieldtypes\FieldtypeRegistry::class)->register($class);
    }

    /**
     * Register a template tag: a callable or invokable class receiving a Templates\TagCall.
     *
     * @api
     */
    public function tag(string $name, callable|string $handler): void
    {
        $this->app->make(Templates\TagRegistry::class)->register($name, $handler);
    }

    /**
     * Register a template modifier: `fn (mixed $value, array $arguments): mixed`.
     *
     * @api
     */
    public function modifier(string $name, callable $modifier): void
    {
        $this->app->make(Templates\ModifierRegistry::class)->register($name, $modifier);
    }

    /**
     * Render a Crom template string (mainly for tests and tinkering).
     */
    public function renderTemplate(string $source, array $data = []): string
    {
        return $this->app->make(Templates\Runtime::class)->renderString($source, $data);
    }

    public function blueprints(): Blueprints\BlueprintRepository
    {
        return $this->app->make(Blueprints\BlueprintRepository::class);
    }

    /**
     * Fluent search against a configured index (default: crom.search.default).
     */
    public function search(?string $index = null): Search\SearchQuery
    {
        $manager = $this->app->make(Search\SearchManager::class);
        $index ??= $manager->defaultIndex() ?? 'site';

        return $manager->query($index);
    }

    /**
     * A configured custom Eloquent resource (CP / templates / APIs).
     */
    public function resource(string $handle): Resources\Resource
    {
        return $this->app->make(Resources\ResourceManager::class)->get($handle);
    }

    /**
     * @return Collection<string, Resources\Resource>
     */
    public function resources(): Collection
    {
        return $this->app->make(Resources\ResourceManager::class)->all();
    }

    /**
     * Forget resolved repositories (after changing storage config at runtime).
     */
    public function flushRepositories(): void
    {
        foreach ([EntryRepository::class, UserRepository::class, CollectionRepository::class, GlobalRepository::class, TaxonomyRepository::class, TermRepository::class, MenuRepository::class, FormRepository::class, SubmissionRepository::class, RevisionRepository::class, ApiTokenRepository::class, SettingsRepository::class, Settings\Settings::class, Settings\SitesManager::class, Settings\SettingsApplier::class, Revisions\RevisionManager::class, Scheduling\PublishScheduled::class, Search\SearchManager::class, AssetRepository::class, Index\EntryIndex::class, Stores\File\EntryFiles::class, Blueprints\BlueprintRepository::class, Cp\GlobalSearch::class, Api\ResponseCache::class, GraphQL\SchemaCache::class, StaticCaching\StaticCache::class, StaticCaching\Invalidator::class, StaticCaching\ApplicationCacher::class, StaticCaching\FileCacher::class, Resources\ResourceManager::class] as $abstract) {
            $this->app->forgetInstance($abstract);
        }

        $this->app->make(Sites::class)->flush();
        Stores\Database\SchemaHasSite::flush();
    }
}
