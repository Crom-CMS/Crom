<?php

declare(strict_types=1);

namespace Crom\GraphQL;

use Crom\Api\ApiGate;
use Crom\Api\QueryFilters;
use Crom\Content\Entry;
use Crom\Contracts\AssetRepository;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryRepository;
use Crom\Contracts\GlobalRepository;
use Crom\Contracts\MenuRepository;
use Crom\Contracts\TaxonomyRepository;
use Crom\Contracts\TermRepository;
use Crom\Facades\Crom;
use Crom\GraphQL\Types\AssetType;
use Crom\Navigation\Nav;
use Crom\Resources\ResourceManager;
use Crom\Sites\Sites;
use GraphQL\Error\UserError;
use GraphQL\Type\Definition\Type;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Root Query field definitions and resolvers.
 */
final class QueryRoot
{
    public function __construct(
        private readonly EntryRepository $entries,
        private readonly CollectionRepository $collections,
        private readonly TaxonomyRepository $taxonomies,
        private readonly TermRepository $terms,
        private readonly GlobalRepository $globals,
        private readonly MenuRepository $menus,
        private readonly AssetRepository $assets,
        private readonly Nav $nav,
        private readonly Sites $sites,
        private readonly ApiGate $gate,
        private readonly ?ResourceManager $resourceManager = null,
    ) {}

    private function resourceManager(): ResourceManager
    {
        return $this->resourceManager ?? app(ResourceManager::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function fields(SchemaBuilder $schema): array
    {
        $json = $schema->typeManager()->json();
        $filterArg = ['type' => $json, 'description' => 'Map of field or field:op to value (same ops as REST).'];
        $sortArg = ['type' => Type::string(), 'description' => 'Comma-separated fields; prefix - for desc.'];
        $siteArg = ['type' => Type::string()];
        $limitArg = ['type' => Type::int(), 'defaultValue' => 25];
        $pageArg = ['type' => Type::int(), 'defaultValue' => 1];

        return [
            'entries' => [
                'type' => $schema->entryConnectionType(),
                'args' => [
                    'collection' => Type::string(),
                    'filter' => $filterArg,
                    'sort' => $sortArg,
                    'limit' => $limitArg,
                    'page' => $pageArg,
                    'site' => $siteArg,
                ],
                'resolve' => fn ($_, array $args, Request $ctx) => $this->entries($args, $ctx),
            ],
            'entry' => [
                'type' => $schema->entryInterface(),
                'args' => [
                    'id' => Type::id(),
                    'uri' => Type::string(),
                    'site' => $siteArg,
                ],
                'resolve' => fn ($_, array $args, Request $ctx) => $this->entry($args, $ctx),
            ],
            'terms' => [
                'type' => $schema->termConnectionType(),
                'args' => [
                    'taxonomy' => Type::nonNull(Type::string()),
                    'filter' => $filterArg,
                    'sort' => $sortArg,
                    'limit' => $limitArg,
                    'page' => $pageArg,
                    'site' => $siteArg,
                ],
                'resolve' => fn ($_, array $args, Request $ctx) => $this->terms($args, $ctx),
            ],
            'term' => [
                'type' => $schema->termInterface(),
                'args' => [
                    'taxonomy' => Type::nonNull(Type::string()),
                    'slug' => Type::nonNull(Type::string()),
                    'site' => $siteArg,
                ],
                'resolve' => fn ($_, array $args, Request $ctx) => $this->term($args, $ctx),
            ],
            'globalSet' => [
                'type' => $schema->globalSetInterface(),
                'args' => [
                    'handle' => Type::nonNull(Type::string()),
                    'site' => $siteArg,
                ],
                'resolve' => fn ($_, array $args, Request $ctx) => $this->globalSet($args, $ctx),
            ],
            'globalSets' => [
                'type' => Type::listOf($schema->globalSetInterface()),
                'args' => ['site' => $siteArg],
                'resolve' => fn ($_, array $args, Request $ctx) => $this->globalSets($args, $ctx),
            ],
            'nav' => [
                'type' => Type::listOf($schema->navItemType()),
                'args' => [
                    'handle' => Type::nonNull(Type::string()),
                    'site' => $siteArg,
                ],
                'resolve' => fn ($_, array $args, Request $ctx) => $this->nav($args, $ctx),
            ],
            'assets' => [
                'type' => Type::listOf(AssetType::make($schema->typeManager())),
                'args' => [
                    'folder' => Type::string(),
                ],
                'resolve' => fn ($_, array $args, Request $ctx) => $this->assets($args, $ctx),
            ],
            'asset' => [
                'type' => AssetType::make($schema->typeManager()),
                'args' => [
                    'id' => Type::nonNull(Type::string()),
                ],
                'resolve' => fn ($_, array $args, Request $ctx) => $this->asset($args, $ctx),
            ],
            'sites' => [
                'type' => Type::listOf($schema->siteType()),
                'resolve' => fn ($_, array $args, Request $ctx) => $this->sitesList($ctx),
            ],
            'search' => [
                'type' => $schema->searchConnectionType(),
                'args' => [
                    'index' => Type::string(),
                    'query' => Type::nonNull(Type::string()),
                    'limit' => $limitArg,
                    'page' => $pageArg,
                    'site' => $siteArg,
                ],
                'resolve' => fn ($_, array $args, Request $ctx) => $this->search($args, $ctx),
            ],
            'resources' => [
                'type' => $schema->resourceConnectionType(),
                'args' => [
                    'resource' => Type::nonNull(Type::string()),
                    'filter' => $filterArg,
                    'sort' => $sortArg,
                    'limit' => $limitArg,
                    'page' => $pageArg,
                ],
                'resolve' => fn ($_, array $args, Request $ctx) => $this->resources($args, $ctx, $schema),
            ],
            'resource' => [
                'type' => $schema->resourceInterface(),
                'args' => [
                    'resource' => Type::nonNull(Type::string()),
                    'id' => Type::nonNull(Type::id()),
                ],
                'resolve' => fn ($_, array $args, Request $ctx) => $this->resource($args, $ctx, $schema),
            ],
        ];
    }

    private function authorize(Request $request, string $resource): void
    {
        if ($denied = $this->gate->authorizeRead($request, $resource)) {
            $message = (string) ($denied->getData(true)['message'] ?? 'Unauthorized');
            throw new UserError($message);
        }
    }

    private function applySite(Request $request, ?string $site): void
    {
        if (is_string($site) && $site !== '' && $site !== '*' && $this->sites->find($site)) {
            $this->sites->setCurrentHandle($site);
        }
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{data: array, pagination: array}
     */
    private function entries(array $args, Request $request): array
    {
        $this->authorize($request, 'entries');
        $this->applySite($request, $args['site'] ?? null);

        $query = $this->entries->query();
        if (! empty($args['collection'])) {
            $this->collections->find($args['collection']) ?? throw new UserError('Collection not found.');
            $query->whereCollection($args['collection']);
        }

        $site = $args['site'] ?? null;
        if ($site === '*') {
            $query->whereSite('*');
        } elseif (is_string($site) && $site !== '') {
            $query->whereSite($site);
        }

        if (! $this->gate->isAuthenticated($request)) {
            $query->where('status', Entry::PUBLISHED);
        } else {
            $query->where('status', Entry::PUBLISHED);
        }

        FilterArgs::applyToEntries($query, $args['filter'] ?? null, $args['sort'] ?? null);

        $limit = max(1, min(100, (int) ($args['limit'] ?? 25)));
        $page = max(1, (int) ($args['page'] ?? 1));
        $paginator = $query->paginate($limit, $page);

        return $this->connection($paginator);
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function entry(array $args, Request $request): ?Entry
    {
        $this->authorize($request, 'entries');
        $this->applySite($request, $args['site'] ?? null);

        $entry = null;
        if (! empty($args['id'])) {
            $entry = $this->entries->find((string) $args['id']);
        } elseif (! empty($args['uri'])) {
            $site = $args['site'] ?? $this->sites->current()->handle();
            $entry = $this->entries->findByUri((string) $args['uri'], is_string($site) ? $site : null);
        }

        if (! $entry) {
            return null;
        }

        if (! $entry->published() && ! $this->gate->isAuthenticated($request)) {
            return null;
        }

        if (! $entry->published()) {
            // Authenticated: still hide drafts from GraphQL public content parity with REST default.
            return null;
        }

        return $entry;
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{data: array, pagination: array}
     */
    private function terms(array $args, Request $request): array
    {
        $this->authorize($request, 'taxonomies');
        $this->applySite($request, $args['site'] ?? null);

        $taxonomy = $args['taxonomy'];
        $this->taxonomies->find($taxonomy) ?? throw new UserError('Taxonomy not found.');

        $all = $this->terms->all($taxonomy)->values();
        $site = $args['site'] ?? null;
        if (is_string($site) && $site !== '' && $site !== '*') {
            $all = $all->filter(fn ($term) => $term->site() === $site)->values();
        }

        $filters = $args['filter'] ?? null;
        if (is_array($filters)) {
            foreach ($filters as $key => $value) {
                if (! is_string($key) || $key === '') {
                    continue;
                }
                $field = $key;
                $op = 'is';
                if (str_contains($key, ':')) {
                    [$field, $op] = explode(':', $key, 2);
                }
                $op = strtolower($op);
                $all = $all->filter(function ($term) use ($field, $op, $value) {
                    $actual = $field === 'title' ? $term->title() : ($field === 'slug' ? $term->slug() : $term->get($field));
                    return match ($op) {
                        'contains' => is_string($actual) && str_contains(mb_strtolower($actual), mb_strtolower((string) $value)),
                        'not' => $actual != $value,
                        default => $actual == $value,
                    };
                })->values();
            }
        }

        $sort = $args['sort'] ?? null;
        if (is_string($sort) && $sort !== '') {
            foreach (array_reverse(explode(',', $sort)) as $part) {
                $part = trim($part);
                if ($part === '') {
                    continue;
                }
                $desc = str_starts_with($part, '-');
                $field = ltrim($part, '-+');
                $all = $desc
                    ? $all->sortByDesc(fn ($t) => $field === 'title' ? $t->title() : ($field === 'slug' ? $t->slug() : $t->get($field)))->values()
                    : $all->sortBy(fn ($t) => $field === 'title' ? $t->title() : ($field === 'slug' ? $t->slug() : $t->get($field)))->values();
            }
        }

        $limit = max(1, min(100, (int) ($args['limit'] ?? 25)));
        $page = max(1, (int) ($args['page'] ?? 1));
        $paginator = new LengthAwarePaginator(
            $all->forPage($page, $limit)->values(),
            $all->count(),
            $limit,
            $page,
        );

        return $this->connection($paginator);
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function term(array $args, Request $request): mixed
    {
        $this->authorize($request, 'taxonomies');
        $this->applySite($request, $args['site'] ?? null);

        return $this->terms->find($args['taxonomy'], $args['slug']);
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function globalSet(array $args, Request $request): mixed
    {
        $this->authorize($request, 'globals');
        $this->applySite($request, $args['site'] ?? null);

        return $this->globals->find($args['handle']);
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<int, \Crom\Content\GlobalSet>
     */
    private function globalSets(array $args, Request $request): array
    {
        $this->authorize($request, 'globals');
        $this->applySite($request, $args['site'] ?? null);

        return $this->globals->all()->values()->all();
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<int, array<string, mixed>>
     */
    private function nav(array $args, Request $request): array
    {
        $this->authorize($request, 'navigation');
        $this->applySite($request, $args['site'] ?? null);

        $handle = $args['handle'];
        if ($this->menus->find($handle) === null && $this->collections->find($handle) === null) {
            throw new UserError('Navigation not found.');
        }

        return $this->mapNav($this->nav->for($handle)->all());
    }

    /**
     * @param  array<int, \Crom\Navigation\NavItem>  $items
     * @return array<int, array<string, mixed>>
     */
    private function mapNav(array $items): array
    {
        return array_map(fn ($item) => [
            'title' => $item->title(),
            'url' => $item->url(),
            'type' => $item->type(),
            'is_current' => $item->isCurrent,
            'is_active' => $item->isActive,
            'children' => $this->mapNav($item->children->all()),
        ], $items);
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function assets(array $args, Request $request): array
    {
        $this->authorize($request, 'assets');
        $folder = (string) ($args['folder'] ?? '');

        return $this->assets->in($folder)->values()->all();
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function asset(array $args, Request $request): mixed
    {
        $this->authorize($request, 'assets');

        return $this->assets->find($args['id']);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function sitesList(Request $request): array
    {
        $this->authorize($request, 'sites');

        return $this->sites->all()->map(fn ($s) => $s->toArray())->values()->all();
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function search(array $args, Request $request): array
    {
        $this->authorize($request, 'search');
        $this->applySite($request, $args['site'] ?? null);

        $index = $args['index'] ?? (string) config('crom.search.default', 'site');
        $indexes = (array) config('crom.search.indexes', []);
        if (! isset($indexes[$index])) {
            throw new UserError('Search index not found.');
        }

        $q = (string) $args['query'];
        $limit = max(1, min(100, (int) ($args['limit'] ?? 25)));
        $page = max(1, (int) ($args['page'] ?? 1));
        $site = $args['site'] ?? null;

        $query = Crom::search($index)->query($q);
        if (is_string($site) && $site !== '' && $site !== '*') {
            $query->site($site);
        }

        $paginator = $query->paginate($limit, $page);
        $paginator->setCollection(
            $paginator->getCollection()->map(fn ($result) => [
                'id' => $result->id,
                'title' => $result->title,
                'url' => $result->url,
                'snippet' => (string) $result->snippet,
                'score' => $result->score,
                'result_type' => $result->resultType,
                'reference' => $result->reference,
                'site' => $result->site,
            ])
        );

        $conn = $this->connection($paginator);
        $conn['search_query'] = $q;
        $conn['index'] = $index;

        return $conn;
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{data: array, pagination: array}
     */
    private function resources(array $args, Request $request, SchemaBuilder $schema): array
    {
        $this->authorize($request, 'resources');
        $handle = (string) $args['resource'];
        $resource = $this->resourceManager()->find($handle) ?? throw new UserError('Resource not found.');

        $query = $resource->query();
        $this->applyEloquentFilters($query, $args['filter'] ?? null);

        $sort = (string) ($args['sort'] ?? '');
        if ($sort === '') {
            $default = $resource->listingSort();
            $field = $default;
            $dir = 'asc';
            if (str_contains($default, ':')) {
                [$field, $dir] = explode(':', $default, 2);
            }
            $query->orderBy($field, strtolower($dir) === 'desc' ? 'desc' : 'asc');
        } else {
            foreach (array_filter(array_map('trim', explode(',', $sort))) as $part) {
                $dir = str_starts_with($part, '-') ? 'desc' : 'asc';
                $field = ltrim($part, '-');
                if ($field !== '') {
                    $query->orderBy($field, $dir);
                }
            }
        }

        $limit = max(1, min(100, (int) ($args['limit'] ?? 25)));
        $page = max(1, (int) ($args['page'] ?? 1));
        $paginator = $query->paginate($limit, ['*'], 'page', $page);
        $paginator->setCollection(
            $paginator->getCollection()->map(fn ($model) => $schema->serializeResource($resource, $model))
        );

        return $this->connection($paginator);
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>|null
     */
    private function resource(array $args, Request $request, SchemaBuilder $schema): ?array
    {
        $this->authorize($request, 'resources');
        $handle = (string) $args['resource'];
        $resource = $this->resourceManager()->find($handle) ?? throw new UserError('Resource not found.');
        $model = $resource->find($args['id']) ?? null;

        return $model ? $schema->serializeResource($resource, $model) : null;
    }

    private function applyEloquentFilters(Builder $query, mixed $filters): void
    {
        if (! is_array($filters)) {
            return;
        }

        foreach ($filters as $key => $value) {
            if (! is_string($key) || $key === '') {
                continue;
            }

            $field = $key;
            $op = 'is';
            if (str_contains($key, ':')) {
                [$field, $op] = explode(':', $key, 2);
            }

            $sqlOp = QueryFilters::OPS[strtolower($op)] ?? null;
            if ($sqlOp === null) {
                continue;
            }

            if ($sqlOp === 'exists') {
                $truthy = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                $truthy === false || $value === '0' || $value === 0
                    ? $query->whereNull($field)
                    : $query->whereNotNull($field);

                continue;
            }

            if ($sqlOp === 'in') {
                $values = is_array($value)
                    ? $value
                    : array_values(array_filter(array_map('trim', explode(',', (string) $value)), fn ($v) => $v !== ''));
                $query->whereIn($field, $values);

                continue;
            }

            if ($sqlOp === 'like') {
                $needle = (string) $value;
                if (! str_contains($needle, '%') && ! str_contains($needle, '_')) {
                    $needle = '%'.$needle.'%';
                }
                $query->where($field, 'like', $needle);

                continue;
            }

            $query->where($field, $sqlOp, $value);
        }
    }

    /**
     * @return array{data: array, pagination: array}
     */
    private function connection(LengthAwarePaginator $paginator): array
    {
        return [
            'data' => $paginator->getCollection()->values()->all(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ];
    }
}
