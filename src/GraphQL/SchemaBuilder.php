<?php

declare(strict_types=1);

namespace Crom\GraphQL;

use Crom\Blueprints\Blueprint;
use Crom\Blueprints\BlueprintRepository;
use Crom\Blueprints\Field;
use Crom\Content\Entry;
use Crom\Content\GlobalSet;
use Crom\Content\Term;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\GlobalRepository;
use Crom\Contracts\TaxonomyRepository;
use Crom\GraphQL\Types\AssetType;
use Crom\Resources\Resource;
use Crom\Resources\ResourceManager;
use Crom\Resources\ResourceWriter;
use GraphQL\Type\Definition\InterfaceType;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use GraphQL\Type\SchemaConfig;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Build the GraphQL schema from blueprints (one Entry_* type per blueprint).
 */
final class SchemaBuilder
{
    private TypeManager $types;

    private ?InterfaceType $entryInterface = null;

    private ?InterfaceType $termInterface = null;

    private ?InterfaceType $globalSetInterface = null;

    /** @var array<string, ObjectType> */
    private array $entryTypes = [];

    /** @var array<string, ObjectType> */
    private array $termTypes = [];

    /** @var array<string, ObjectType> keyed by global handle */
    private array $globalTypes = [];

    /** @var array<string, ObjectType> keyed by resource handle */
    private array $resourceTypes = [];

    private ?InterfaceType $resourceInterface = null;

    public function __construct(
        private readonly CollectionRepository $collections,
        private readonly TaxonomyRepository $taxonomies,
        private readonly GlobalRepository $globals,
        private readonly BlueprintRepository $blueprints,
        private readonly QueryRoot $queries,
        private readonly MutationRoot $mutations,
        private readonly ?ResourceManager $resources = null,
    ) {}

    private function resources(): ResourceManager
    {
        return $this->resources ?? app(ResourceManager::class);
    }

    public function build(): Schema
    {
        $this->types = new TypeManager;
        $this->entryTypes = [];
        $this->termTypes = [];
        $this->globalTypes = [];
        $this->resourceTypes = [];
        $this->entryInterface = null;
        $this->termInterface = null;
        $this->globalSetInterface = null;
        $this->resourceInterface = null;

        AssetType::make($this->types);
        $this->types->json(); // ensure JSON scalar is registered by name
        $this->buildEntryInterface();
        $this->buildTermInterface();
        $this->buildGlobalSetInterface();
        $this->buildResourceInterface();
        $this->types->put('EntryInterface', $this->entryInterface());
        $this->types->put('TermInterface', $this->termInterface());
        $this->types->put('GlobalSetInterface', $this->globalSetInterface());
        $this->types->put('ResourceInterface', $this->resourceInterface());
        $this->buildEntryTypes();
        $this->buildTermTypes();
        $this->buildGlobalTypes();
        $this->buildResourceTypes();

        $query = new ObjectType([
            'name' => 'Query',
            'fields' => fn () => $this->queries->fields($this),
        ]);

        $config = SchemaConfig::create()
            ->setQuery($query)
            ->setTypeLoader(fn (string $name) => $this->types->get($name));

        if (config('crom.graphql.write')) {
            $config->setMutation(new ObjectType([
                'name' => 'Mutation',
                'fields' => fn () => $this->mutations->fields($this),
            ]));
        }

        $all = array_values(array_filter(array_merge(
            [$this->entryInterface, $this->termInterface, $this->globalSetInterface, $this->resourceInterface],
            array_values($this->entryTypes),
            array_values($this->termTypes),
            array_values($this->globalTypes),
            array_values($this->resourceTypes),
            array_values($this->types->all()),
        )));
        $config->setTypes($all);

        return new Schema($config);
    }

    public function typeManager(): TypeManager
    {
        return $this->types;
    }

    public function entryInterface(): InterfaceType
    {
        return $this->entryInterface ??= $this->buildEntryInterface();
    }

    public function termInterface(): InterfaceType
    {
        return $this->termInterface ??= $this->buildTermInterface();
    }

    public function globalSetInterface(): InterfaceType
    {
        return $this->globalSetInterface ??= $this->buildGlobalSetInterface();
    }

    /**
     * @return array<string, ObjectType>
     */
    public function entryTypes(): array
    {
        return $this->entryTypes;
    }

    /**
     * @return array<string, ObjectType>
     */
    public function termTypes(): array
    {
        return $this->termTypes;
    }

    /**
     * @return array<string, ObjectType>
     */
    public function globalTypes(): array
    {
        return $this->globalTypes;
    }

    public function paginationType(): ObjectType
    {
        /** @var ObjectType $type */
        $type = $this->types->remember('PaginationInfo', fn () => new ObjectType([
            'name' => 'PaginationInfo',
            'fields' => [
                'current_page' => Type::nonNull(Type::int()),
                'per_page' => Type::nonNull(Type::int()),
                'total' => Type::nonNull(Type::int()),
                'last_page' => Type::nonNull(Type::int()),
            ],
        ]));

        return $type;
    }

    public function entryConnectionType(): ObjectType
    {
        /** @var ObjectType $type */
        $type = $this->types->remember('EntryConnection', fn () => new ObjectType([
            'name' => 'EntryConnection',
            'fields' => [
                'data' => Type::listOf($this->entryInterface()),
                'pagination' => $this->paginationType(),
            ],
        ]));

        return $type;
    }

    public function termConnectionType(): ObjectType
    {
        /** @var ObjectType $type */
        $type = $this->types->remember('TermConnection', fn () => new ObjectType([
            'name' => 'TermConnection',
            'fields' => [
                'data' => Type::listOf($this->termInterface()),
                'pagination' => $this->paginationType(),
            ],
        ]));

        return $type;
    }

    public function siteType(): ObjectType
    {
        /** @var ObjectType $type */
        $type = $this->types->remember('Site', fn () => new ObjectType([
            'name' => 'Site',
            'fields' => [
                'handle' => Type::nonNull(Type::string()),
                'name' => Type::string(),
                'locale' => Type::string(),
                'lang' => Type::string(),
                'url' => Type::string(),
                'direction' => Type::string(),
            ],
        ]));

        return $type;
    }

    public function navItemType(): ObjectType
    {
        /** @var ObjectType $type */
        $type = $this->types->remember('NavItem', function () {
            $type = null;
            $type = new ObjectType([
                'name' => 'NavItem',
                'fields' => function () use (&$type) {
                    return [
                        'title' => Type::string(),
                        'url' => Type::string(),
                        'type' => Type::string(),
                        'is_current' => Type::boolean(),
                        'is_active' => Type::boolean(),
                        'children' => Type::listOf($type),
                    ];
                },
            ]);

            return $type;
        });

        return $type;
    }

    public function searchResultType(): ObjectType
    {
        /** @var ObjectType $type */
        $type = $this->types->remember('SearchResult', fn () => new ObjectType([
            'name' => 'SearchResult',
            'fields' => [
                'id' => Type::string(),
                'title' => Type::string(),
                'url' => Type::string(),
                'snippet' => Type::string(),
                'score' => Type::float(),
                'result_type' => Type::string(),
                'reference' => Type::string(),
                'site' => Type::string(),
            ],
        ]));

        return $type;
    }

    public function searchConnectionType(): ObjectType
    {
        /** @var ObjectType $type */
        $type = $this->types->remember('SearchConnection', fn () => new ObjectType([
            'name' => 'SearchConnection',
            'fields' => [
                'data' => Type::listOf($this->searchResultType()),
                'pagination' => $this->paginationType(),
                'search_query' => Type::string(),
                'index' => Type::string(),
            ],
        ]));

        return $type;
    }

    public function resourceInterface(): InterfaceType
    {
        return $this->resourceInterface ??= new InterfaceType([
            'name' => 'ResourceInterface',
            'fields' => [
                'id' => Type::nonNull(Type::id()),
                'resource' => Type::nonNull(Type::string()),
                'title' => Type::string(),
                'url' => Type::string(),
                'values' => $this->types->json(),
            ],
            'resolveType' => function (array $value) {
                $handle = (string) ($value['resource'] ?? '');

                return $this->resourceTypes[$handle] ?? $this->resourceInterface;
            },
        ]);
    }

    public function resourceConnectionType(): ObjectType
    {
        /** @var ObjectType $type */
        $type = $this->types->remember('ResourceConnection', fn () => new ObjectType([
            'name' => 'ResourceConnection',
            'fields' => [
                'data' => Type::listOf($this->resourceInterface()),
                'pagination' => $this->paginationType(),
            ],
        ]));

        return $type;
    }

    private function buildResourceInterface(): void
    {
        $this->resourceInterface();
    }

    private function buildResourceTypes(): void
    {
        foreach ($this->resources()->all() as $resource) {
            $this->resourceTypes[$resource->handle()] = $this->makeResourceType($resource);
        }
    }

    private function makeResourceType(Resource $resource): ObjectType
    {
        $name = 'Resource_'.Str::studly($resource->handle());
        $blueprint = $resource->blueprint();

        $type = new ObjectType([
            'name' => $name,
            'interfaces' => [$this->resourceInterface()],
            'fields' => function () use ($resource, $blueprint, $name) {
                $fields = [
                    'id' => [
                        'type' => Type::nonNull(Type::id()),
                        'resolve' => fn (array $value) => (string) ($value['id'] ?? ''),
                    ],
                    'resource' => [
                        'type' => Type::nonNull(Type::string()),
                        'resolve' => fn () => $resource->handle(),
                    ],
                    'title' => [
                        'type' => Type::string(),
                        'resolve' => fn (array $value) => $value['title'] ?? null,
                    ],
                    'url' => [
                        'type' => Type::string(),
                        'resolve' => fn (array $value) => $value['url'] ?? null,
                    ],
                    'values' => [
                        'type' => $this->types->json(),
                        'resolve' => fn (array $value) => $value['values'] ?? [],
                    ],
                ];

                foreach ($blueprint->fields() as $field) {
                    $handle = $field->handle();
                    $safe = preg_replace('/[^A-Za-z0-9_]/', '_', $handle) ?: $handle;
                    $fieldtype = $field->fieldtype();
                    $fields[$safe] = [
                        'type' => $fieldtype->graphqlType($this->types, $name.'_'.$safe),
                        'resolve' => function (array $value) use ($field, $fieldtype, $handle) {
                            $stored = data_get($value['values'] ?? [], $handle);

                            return $fieldtype->resolveGraphql($stored);
                        },
                    ];
                }

                return $fields;
            },
        ]);

        $this->types->put($name, $type);

        return $type;
    }

    /**
     * @return array{id: mixed, resource: string, title: string, url: ?string, values: array}
     */
    public function serializeResource(Resource $resource, Model $model): array
    {
        // extract() is already blueprint-only; never pass the raw Eloquent model.
        $values = app(ResourceWriter::class)->extract($resource, $model);
        $titleField = $resource->titleField();
        if (! array_key_exists($titleField, $values) && ! data_get($values, $titleField)) {
            data_set($values, $titleField, data_get($model, $titleField));
        }

        return [
            'id' => $model->getKey(),
            'resource' => $resource->handle(),
            'title' => $resource->titleOf($model),
            'url' => $resource->url($model),
            'values' => $values,
        ];
    }

    /**
     * @deprecated Use globalSetInterface(); kept for call-site compatibility.
     */
    public function globalSetType(): InterfaceType
    {
        return $this->globalSetInterface();
    }

    public function resolveEntryType(Entry $entry): ObjectType
    {
        $key = $entry->collectionHandle().'/'.($entry->blueprintHandle() ?: 'default');

        return $this->entryTypes[$key] ?? reset($this->entryTypes) ?: $this->entryInterface();
    }

    public function resolveTermType(Term $term): ObjectType
    {
        return $this->termTypes[$term->taxonomyHandle()] ?? reset($this->termTypes) ?: $this->termInterface();
    }

    public function resolveGlobalType(GlobalSet $global): ObjectType
    {
        return $this->globalTypes[$global->handle()]
            ?? $this->globalTypes[$global->blueprintHandle()]
            ?? reset($this->globalTypes)
            ?: $this->globalSetInterface();
    }

    private function buildEntryInterface(): InterfaceType
    {
        return $this->entryInterface = new InterfaceType([
            'name' => 'EntryInterface',
            'fields' => fn () => $this->entrySystemFields(),
            'resolveType' => fn (Entry $entry) => $this->resolveEntryType($entry),
        ]);
    }

    private function buildTermInterface(): InterfaceType
    {
        return $this->termInterface = new InterfaceType([
            'name' => 'TermInterface',
            'fields' => fn () => $this->termSystemFields(),
            'resolveType' => fn (Term $term) => $this->resolveTermType($term),
        ]);
    }

    private function buildGlobalSetInterface(): InterfaceType
    {
        return $this->globalSetInterface = new InterfaceType([
            'name' => 'GlobalSetInterface',
            'fields' => fn () => $this->globalSystemFields(),
            'resolveType' => fn (GlobalSet $global) => $this->resolveGlobalType($global),
        ]);
    }

    private function buildGlobalTypes(): void
    {
        foreach ($this->globals->all() as $global) {
            $blueprint = $this->blueprints->forGlobal($global);
            $name = TypeManager::globalTypeName($global->handle());

            $type = new ObjectType([
                'name' => $name,
                'interfaces' => fn () => [$this->globalSetInterface()],
                'fields' => function () use ($blueprint, $name) {
                    return array_merge(
                        $this->globalSystemFields(),
                        $this->blueprintFields($blueprint, $name, function (GlobalSet $global, Field $field) {
                            return $global->get($field->handle());
                        }),
                    );
                },
            ]);

            $this->globalTypes[$global->handle()] = $type;
            $this->types->put($name, $type);
        }

        if ($this->globalTypes === []) {
            $fallback = new ObjectType([
                'name' => 'GlobalSet_Default',
                'interfaces' => fn () => [$this->globalSetInterface()],
                'fields' => fn () => $this->globalSystemFields(),
            ]);
            $this->globalTypes['default'] = $fallback;
            $this->types->put('GlobalSet_Default', $fallback);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function globalSystemFields(): array
    {
        return [
            'handle' => [
                'type' => Type::nonNull(Type::string()),
                'resolve' => fn (GlobalSet $g) => $g->handle(),
            ],
            'title' => [
                'type' => Type::string(),
                'resolve' => fn (GlobalSet $g) => $g->title(),
            ],
            // Backward-compatible JSON bag of all values (typed fields remain on concrete types).
            'values' => [
                'type' => $this->types->json(),
                'resolve' => function (GlobalSet $g) {
                    $values = [];
                    foreach ($g->blueprint()->fields() as $field) {
                        $values[TypeManager::fieldName($field->handle())] = $field->fieldtype()->resolveGraphql($g->get($field->handle()));
                    }
                    foreach ($g->data() as $key => $value) {
                        $name = TypeManager::fieldName((string) $key);
                        if (! array_key_exists($name, $values)) {
                            $values[$name] = \Crom\Api\JsonSafe::make($value);
                        }
                    }

                    return $values;
                },
            ],
        ];
    }

    private function buildEntryTypes(): void
    {
        foreach ($this->collections->all() as $collection) {
            foreach ($this->blueprints->forCollectionAll($collection) as $blueprintHandle => $blueprint) {
                $name = TypeManager::entryTypeName($collection->handle(), $blueprintHandle);
                $key = $collection->handle().'/'.$blueprintHandle;

                $type = new ObjectType([
                    'name' => $name,
                    'interfaces' => fn () => [$this->entryInterface()],
                    'fields' => function () use ($blueprint, $name) {
                        return array_merge(
                            $this->entrySystemFields(),
                            $this->blueprintFields($blueprint, $name, function (Entry $entry, Field $field) {
                                $handle = $field->handle();
                                if (in_array($handle, ['slug', 'date', 'title'], true)) {
                                    return match ($handle) {
                                        'slug' => $entry->slug(),
                                        'date' => $entry->date()?->toIso8601String(),
                                        'title' => $entry->title(),
                                        default => $entry->get($handle),
                                    };
                                }

                                return $entry->get($handle);
                            }),
                        );
                    },
                ]);

                $this->entryTypes[$key] = $type;
                $this->types->put($name, $type);
            }
        }

        // Fallback empty entry type when no collections exist (still need possibleTypes).
        if ($this->entryTypes === []) {
            $fallback = new ObjectType([
                'name' => 'Entry_Default',
                'interfaces' => fn () => [$this->entryInterface()],
                'fields' => fn () => $this->entrySystemFields(),
            ]);
            $this->entryTypes['default/default'] = $fallback;
            $this->types->put('Entry_Default', $fallback);
        }
    }

    private function buildTermTypes(): void
    {
        foreach ($this->taxonomies->all() as $taxonomy) {
            $blueprint = $this->blueprints->forTaxonomy($taxonomy);
            $name = TypeManager::termTypeName($taxonomy->handle());

            $type = new ObjectType([
                'name' => $name,
                'interfaces' => fn () => [$this->termInterface()],
                'fields' => function () use ($blueprint, $name) {
                    return array_merge(
                        $this->termSystemFields(),
                        $this->blueprintFields($blueprint, $name, function (Term $term, Field $field) {
                            $handle = $field->handle();
                            if (in_array($handle, ['title', 'slug'], true)) {
                                return $handle === 'title' ? $term->title() : $term->slug();
                            }

                            return $term->get($handle);
                        }, skip: ['title', 'slug']),
                    );
                },
            ]);

            $this->termTypes[$taxonomy->handle()] = $type;
            $this->types->put($name, $type);
        }

        if ($this->termTypes === []) {
            $fallback = new ObjectType([
                'name' => 'Term_Default',
                'interfaces' => fn () => [$this->termInterface()],
                'fields' => fn () => $this->termSystemFields(),
            ]);
            $this->termTypes['default'] = $fallback;
            $this->types->put('Term_Default', $fallback);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function entrySystemFields(): array
    {
        return [
            'id' => [
                'type' => Type::nonNull(Type::id()),
                'resolve' => fn (Entry $e) => $e->id(),
            ],
            'collection' => [
                'type' => Type::nonNull(Type::string()),
                'resolve' => fn (Entry $e) => $e->collectionHandle(),
            ],
            'blueprint' => [
                'type' => Type::string(),
                'resolve' => fn (Entry $e) => $e->blueprintHandle(),
            ],
            'slug' => [
                'type' => Type::string(),
                'resolve' => fn (Entry $e) => $e->slug(),
            ],
            'title' => [
                'type' => Type::string(),
                'resolve' => fn (Entry $e) => $e->title(),
            ],
            'status' => [
                'type' => Type::string(),
                'resolve' => fn (Entry $e) => $e->status(),
            ],
            'published' => [
                'type' => Type::boolean(),
                'resolve' => fn (Entry $e) => $e->published(),
            ],
            'date' => [
                'type' => Type::string(),
                'resolve' => fn (Entry $e) => $e->date()?->toIso8601String(),
            ],
            'site' => [
                'type' => Type::string(),
                'resolve' => fn (Entry $e) => $e->site(),
            ],
            'uri' => [
                'type' => Type::string(),
                'resolve' => fn (Entry $e) => $e->uri(),
            ],
            'url' => [
                'type' => Type::string(),
                'resolve' => fn (Entry $e) => $e->url(),
            ],
            'parent' => [
                'type' => Type::string(),
                'resolve' => fn (Entry $e) => $e->parent(),
            ],
            'order' => [
                'type' => Type::int(),
                'resolve' => fn (Entry $e) => $e->order(),
            ],
            'origin' => [
                'type' => Type::string(),
                'resolve' => fn (Entry $e) => $e->originId(),
            ],
            'updated_at' => [
                'type' => Type::string(),
                'resolve' => fn (Entry $e) => $e->updatedAt()?->toIso8601String(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function termSystemFields(): array
    {
        return [
            'slug' => [
                'type' => Type::nonNull(Type::string()),
                'resolve' => fn (Term $t) => $t->slug(),
            ],
            'taxonomy' => [
                'type' => Type::nonNull(Type::string()),
                'resolve' => fn (Term $t) => $t->taxonomyHandle(),
            ],
            'title' => [
                'type' => Type::string(),
                'resolve' => fn (Term $t) => $t->title(),
            ],
            'site' => [
                'type' => Type::string(),
                'resolve' => fn (Term $t) => $t->site(),
            ],
            'uri' => [
                'type' => Type::string(),
                'resolve' => fn (Term $t) => $t->uri(),
            ],
            'url' => [
                'type' => Type::string(),
                'resolve' => fn (Term $t) => $t->url(),
            ],
            'origin' => [
                'type' => Type::string(),
                'resolve' => fn (Term $t) => $t->originId(),
            ],
        ];
    }

    /**
     * @param  callable(mixed, Field): mixed  $valueResolver
     * @param  array<int, string>  $skip
     * @return array<string, mixed>
     */
    private function blueprintFields(Blueprint $blueprint, string $typePrefix, callable $valueResolver, array $skip = []): array
    {
        $fields = [];
        $nested = []; // prefix => [fieldName => Field]

        foreach ($blueprint->fields() as $field) {
            $handle = $field->handle();
            if (in_array($handle, $skip, true)) {
                continue;
            }
            // System fields already on the interface.
            if (in_array($handle, ['slug', 'date'], true) && str_starts_with($typePrefix, 'Entry_')) {
                continue;
            }

            if (str_contains($handle, '.')) {
                [$group, $rest] = explode('.', $handle, 2);
                $nested[$group][$rest] = $field;

                continue;
            }

            $name = TypeManager::fieldName($handle);
            $fieldtype = $field->fieldtype();
            $prefix = $typePrefix.'_'.Str::studly($name);

            $fields[$name] = [
                'type' => $fieldtype->graphqlType($this->types, $prefix),
                'resolve' => function ($root) use ($field, $fieldtype, $valueResolver) {
                    $stored = $valueResolver($root, $field);

                    return $fieldtype->resolveGraphql($stored);
                },
            ];
        }

        foreach ($nested as $group => $children) {
            $groupName = TypeManager::safeName($group);
            $objectName = $typePrefix.'_'.Str::studly($groupName);
            $childFields = [];

            foreach ($children as $childHandle => $field) {
                $fieldtype = $field->fieldtype();
                $gqlName = TypeManager::fieldName($childHandle);
                $prefix = $objectName.'_'.Str::studly($gqlName);
                $childFields[$gqlName] = [
                    'type' => $fieldtype->graphqlType($this->types, $prefix),
                    'resolve' => function ($root) use ($field, $fieldtype, $childHandle) {
                        if (! is_array($root)) {
                            return $fieldtype->resolveGraphql(null);
                        }
                        $stored = $root[$childHandle] ?? $root[$field->handle()] ?? null;

                        return $fieldtype->resolveGraphql($stored);
                    },
                ];
            }

            $groupType = $this->types->remember($objectName, fn () => new ObjectType([
                'name' => $objectName,
                'fields' => $childFields,
            ]));

            $fields[$groupName] = [
                'type' => $groupType,
                'resolve' => function ($root) use ($children, $valueResolver, $group) {
                    $bag = [];
                    foreach ($children as $childHandle => $field) {
                        $bag[$childHandle] = $valueResolver($root, $field);
                        $bag[$field->handle()] = $bag[$childHandle];
                    }

                    return $bag;
                },
            ];
        }

        return $fields;
    }
}
