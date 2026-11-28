<?php

declare(strict_types=1);

namespace Crom\Blueprints;

use Crom\Content\Collection as ContentCollection;
use Crom\Content\Entry;
use Crom\Content\GlobalSet;
use Crom\Content\Taxonomy;
use Crom\Contracts\CollectionRepository;
use Crom\Forms\Form;
use Crom\Resources\Resource;
use Crom\Support\Files;
use Crom\Support\Yaml;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Loads blueprints and fieldsets from YAML, resolves imports and injects system fields.
 *
 * Collection blueprints: {blueprints}/collections/{collection}/{handle}.yaml
 * Global blueprints:     {blueprints}/globals/{handle}.yaml (falls back to Crom's built-ins)
 */
class BlueprintRepository
{
    /** @var array<string, Blueprint> */
    private array $cache = [];

    public function __construct(
        private readonly string $blueprintsPath,
        private readonly string $fieldsetsPath,
        private readonly CollectionRepository $collections,
        private readonly string $packagePath,
    ) {}

    public function forEntry(Entry $entry): Blueprint
    {
        $collection = $entry->collection() ?? ContentCollection::make($entry->collectionHandle());

        return $this->forCollection($collection, $entry->blueprintHandle());
    }

    public function forCollection(ContentCollection $collection, ?string $handle = null): Blueprint
    {
        $handle = $handle && in_array($handle, $collection->blueprintHandles(), true) ? $handle : $collection->defaultBlueprint();
        $key = "collections/{$collection->handle()}/{$handle}";

        return $this->cache[$key] ??= $this->injectEntryFields(
            $this->load($key) ?? $this->defaultEntryBlueprint($handle),
            $collection,
        );
    }

    /**
     * @return Collection<string, Blueprint>
     */
    public function forCollectionAll(ContentCollection $collection): Collection
    {
        return (new Collection($collection->blueprintHandles()))
            ->mapWithKeys(fn (string $handle) => [$handle => $this->forCollection($collection, $handle)]);
    }

    public function forGlobal(GlobalSet $global): Blueprint
    {
        $key = 'globals/'.$global->blueprintHandle();

        return $this->cache[$key] ??= $this->load($key)
            ?? new Blueprint($global->blueprintHandle(), $global->title(), new Collection);
    }

    public function forTaxonomy(Taxonomy $taxonomy): Blueprint
    {
        $key = 'taxonomies/'.$taxonomy->handle();

        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }

        $blueprint = $this->load($key) ?? $this->make($taxonomy->handle(), self::defaultTermBlueprint($taxonomy->title()));
        $blueprint->ensureField(new Field('title', ['type' => 'text', 'display' => __('Title'), 'validate' => ['required']]), 'main', true);
        $blueprint->ensureField(new Field('slug', ['type' => 'slug', 'display' => __('Slug'), 'from' => 'title']), 'sidebar', true, __('Sidebar'));

        return $this->cache[$key] = $blueprint;
    }

    /**
     * YAML contents of a taxonomy's blueprint before it has been customised.
     */
    public static function defaultTermBlueprint(string $title): array
    {
        return [
            'title' => $title,
            'tabs' => ['main' => ['title' => __('Content'), 'fields' => [
                ['handle' => 'title', 'field' => ['type' => 'text', 'display' => __('Title'), 'validate' => ['required']]],
                ['handle' => 'content', 'field' => ['type' => 'markdown', 'display' => __('Description')]],
            ]]],
        ];
    }

    public function forForm(Form $form): Blueprint
    {
        $key = 'forms/'.$form->handle();

        return $this->cache[$key] ??= $this->load($key) ?? $this->make($form->handle(), self::defaultFormBlueprint($form->title()));
    }

    public function forResource(Resource $resource): Blueprint
    {
        $key = 'resources/'.$resource->blueprintHandle();

        return $this->cache[$key] ??= $this->load($key)
            ?? $this->make($resource->blueprintHandle(), self::defaultResourceBlueprint($resource->title(), $resource->titleField()));
    }

    /**
     * YAML contents of a resource blueprint before it has been customised.
     */
    public static function defaultResourceBlueprint(string $title, string $titleField = 'name'): array
    {
        return [
            'title' => $title,
            'tabs' => ['main' => ['title' => __('Content'), 'fields' => [
                ['handle' => $titleField, 'field' => ['type' => 'text', 'display' => Str::headline($titleField), 'validate' => ['required']]],
            ]]],
        ];
    }

    /**
     * YAML contents of a form's blueprint before it has been customised: a contact form.
     */
    public static function defaultFormBlueprint(string $title): array
    {
        return [
            'title' => $title,
            'tabs' => ['main' => ['title' => __('Fields'), 'fields' => [
                ['handle' => 'name', 'field' => ['type' => 'text', 'display' => __('Name'), 'validate' => ['required', 'max:200']]],
                ['handle' => 'email', 'field' => ['type' => 'text', 'input_type' => 'email', 'display' => __('Email'), 'validate' => ['required', 'max:200']]],
                ['handle' => 'message', 'field' => ['type' => 'textarea', 'display' => __('Message'), 'validate' => ['required', 'max:5000']]],
            ]]],
        ];
    }

    /**
     * Build a blueprint from an already-parsed YAML structure.
     */
    public function make(string $handle, array $contents): Blueprint
    {
        $tabs = new Collection;
        $definitions = $contents['tabs'] ?? ['main' => ['title' => __('Content'), 'fields' => $contents['fields'] ?? []]];

        foreach ($definitions as $tabHandle => $tab) {
            $tabs->put((string) $tabHandle, new Tab(
                (string) $tabHandle,
                (string) ($tab['title'] ?? Str::headline((string) $tabHandle)),
                new Collection($this->parseFields((array) ($tab['fields'] ?? []))),
            ));
        }

        return new Blueprint($handle, (string) ($contents['title'] ?? Str::headline($handle)), $tabs, $contents);
    }

    public function flush(): void
    {
        $this->cache = [];
    }

    /**
     * The YAML contents of a blueprint ("collections/blog/post", "globals/seo"), or null.
     */
    public function raw(string $key): ?array
    {
        $path = $this->pathFor($key);

        return $path ? Yaml::parseFile($path) : null;
    }

    /**
     * Whether the blueprint file exists in the application (not only as a Crom built-in).
     */
    public function existsInApp(string $key): bool
    {
        return is_file($this->blueprintsPath.'/'.$this->safeKey($key).'.yaml');
    }

    public function write(string $key, array $contents): void
    {
        Files::atomicWrite($this->blueprintsPath.'/'.$this->safeKey($key).'.yaml', Yaml::dump($contents));
        $this->flush();
        $this->invalidateGraphQlSchema();
    }

    public function remove(string $key): void
    {
        Files::delete($this->blueprintsPath.'/'.$this->safeKey($key).'.yaml');
        $this->flush();
        $this->invalidateGraphQlSchema();
    }

    /**
     * @return array<int, string> handles of the fieldsets in the application
     */
    public function fieldsetHandles(): array
    {
        $handles = array_map(fn ($path) => basename($path, '.yaml'), glob($this->fieldsetsPath.'/*.yaml') ?: []);
        sort($handles);

        return $handles;
    }

    public function rawFieldset(string $handle): ?array
    {
        $path = $this->fieldsetsPath.'/'.Files::safeHandle($handle).'.yaml';

        return is_file($path) ? Yaml::parseFile($path) : null;
    }

    public function writeFieldset(string $handle, array $contents): void
    {
        Files::atomicWrite($this->fieldsetsPath.'/'.Files::safeHandle($handle).'.yaml', Yaml::dump($contents));
        $this->flush();
        $this->invalidateGraphQlSchema();
    }

    public function removeFieldset(string $handle): void
    {
        Files::delete($this->fieldsetsPath.'/'.Files::safeHandle($handle).'.yaml');
        $this->flush();
        $this->invalidateGraphQlSchema();
    }

    private function invalidateGraphQlSchema(): void
    {
        if (app()->bound(\Crom\GraphQL\SchemaCache::class)) {
            app(\Crom\GraphQL\SchemaCache::class)->forget();
        }
    }

    /**
     * Blueprints and fieldsets that import the given fieldset.
     *
     * @return array<int, string> keys such as "collections/blog/post" or "fieldsets/seo_extra"
     */
    public function fieldsetUsages(string $handle): array
    {
        $usages = [];
        $files = [];

        foreach ($this->appBlueprintKeys() as $key) {
            $files[$key] = $this->blueprintsPath.'/'.$key.'.yaml';
        }

        foreach ($this->fieldsetHandles() as $fieldset) {
            $files['fieldsets/'.$fieldset] = $this->fieldsetsPath.'/'.$fieldset.'.yaml';
        }

        foreach ($files as $key => $path) {
            $contents = Yaml::parseFile($path);
            $items = (array) ($contents['fields'] ?? []);

            foreach ((array) ($contents['tabs'] ?? []) as $tab) {
                array_push($items, ...array_values((array) ($tab['fields'] ?? [])));
            }

            foreach ($items as $item) {
                if (($item['import'] ?? null) === $handle) {
                    $usages[] = $key;
                    break;
                }
            }
        }

        return $usages;
    }

    /**
     * @return array<int, string> keys of every blueprint file in the application
     */
    public function appBlueprintKeys(): array
    {
        $keys = [];
        $base = strlen($this->blueprintsPath) + 1;

        foreach (array_merge(glob($this->blueprintsPath.'/*/*.yaml') ?: [], glob($this->blueprintsPath.'/*/*/*.yaml') ?: []) as $path) {
            $keys[] = substr($path, $base, -5);
        }

        sort($keys);

        return $keys;
    }

    private function pathFor(string $key): ?string
    {
        $key = $this->safeKey($key);

        foreach ([$this->blueprintsPath, $this->packagePath] as $base) {
            if (is_file($path = $base.'/'.$key.'.yaml')) {
                return $path;
            }
        }

        return null;
    }

    private function safeKey(string $key): string
    {
        return implode('/', array_map(fn ($segment) => Files::safeHandle($segment), explode('/', $key)));
    }

    private function load(string $key): ?Blueprint
    {
        $path = $this->pathFor($key);

        return $path ? $this->make(basename($key), Yaml::parseFile($path)) : null;
    }

    /**
     * @param  array<int, string>  $importing  fieldsets currently being imported (cycle guard)
     * @return array<int, Field>
     */
    private function parseFields(array $items, string $prefix = '', array $importing = []): array
    {
        $fields = [];

        foreach ($items as $item) {
            if (isset($item['import'])) {
                $fieldset = Files::safeHandle((string) $item['import']);

                if (in_array($fieldset, $importing, true)) {
                    throw new InvalidArgumentException("Fieldset [{$fieldset}] imports itself.");
                }

                array_push($fields, ...$this->parseFields(
                    $this->fieldset($fieldset),
                    $prefix.($item['prefix'] ?? ''),
                    [...$importing, $fieldset],
                ));

                continue;
            }

            if (isset($item['handle'])) {
                $fields[] = new Field($prefix.$item['handle'], (array) ($item['field'] ?? []));
            }
        }

        return $fields;
    }

    /**
     * @return array<int, array> raw field items of a fieldset
     */
    private function fieldset(string $handle): array
    {
        foreach ([$this->fieldsetsPath, $this->packagePath.'/../fieldsets'] as $base) {
            $path = $base.'/'.$handle.'.yaml';

            if (is_file($path)) {
                return (array) (Yaml::parseFile($path)['fields'] ?? []);
            }
        }

        throw new InvalidArgumentException("Fieldset [{$handle}] not found.");
    }

    private function defaultEntryBlueprint(string $handle): Blueprint
    {
        return $this->make($handle, [
            'title' => Str::headline($handle),
            'tabs' => [
                'main' => [
                    'title' => __('Content'),
                    'fields' => [
                        ['handle' => 'title', 'field' => ['type' => 'text', 'display' => __('Title'), 'validate' => ['required']]],
                        ['handle' => 'content', 'field' => ['type' => 'markdown', 'display' => __('Content')]],
                    ],
                ],
            ],
        ]);
    }

    private function injectEntryFields(Blueprint $blueprint, ContentCollection $collection): Blueprint
    {
        $blueprint->ensureField(new Field('title', ['type' => 'text', 'display' => __('Title'), 'validate' => ['required']]), 'main', true);
        $blueprint->ensureField(new Field('slug', ['type' => 'slug', 'display' => __('Slug'), 'from' => 'title']), 'sidebar', true, __('Sidebar'));

        if ($collection->dated()) {
            $blueprint->ensureField(new Field('date', ['type' => 'date', 'display' => __('Date'), 'validate' => ['required']]), 'sidebar', false, __('Sidebar'));
        }

        if (filter_var(config('crom.revisions.enabled', true), FILTER_VALIDATE_BOOL) && $collection->revisionsEnabled()) {
            $blueprint->ensureField(new Field('publish_at', [
                'type' => 'date',
                'display' => __('Publish at'),
                'time_enabled' => true,
                'instructions' => __('Leave empty to publish immediately. Uses the site timezone.'),
            ]), 'sidebar', false, __('Sidebar'));
            $blueprint->ensureField(new Field('unpublish_at', [
                'type' => 'date',
                'display' => __('Unpublish at'),
                'time_enabled' => true,
            ]), 'sidebar', false, __('Sidebar'));
        }

        if ($blueprint->seoEnabled()) {
            foreach (SeoFields::entry() as $handle => $config) {
                $blueprint->ensureField(new Field($handle, $config), 'seo', false, __('SEO'));
            }
        }

        $tabs = $blueprint->tabs();

        if ($tabs->has('sidebar')) {
            $tabs->put('sidebar', $tabs->pull('sidebar'));
        }

        return $blueprint;
    }
}
