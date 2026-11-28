<?php

declare(strict_types=1);

namespace Crom\Templates\Tags;

use Crom\Resources\AugmentedResource;
use Crom\Resources\ResourceManager;
use Crom\Templates\TagCall;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * `{{ resource:products limit="10" where="in_stock:true" }} … {{ /resource:products }}`
 */
class ResourceTag
{
    public function __construct(private readonly ResourceManager $resources) {}

    public function __invoke(TagCall $tag): mixed
    {
        $handle = $tag->method() ?? $tag->string('from', $tag->string('in'));

        if ($handle === '') {
            $tag->fail('{{ resource }} needs a resource, e.g. {{ resource:products }}');
        }

        if (! $this->resources->has($handle)) {
            $tag->fail("Unknown resource [{$handle}].");
        }

        $resource = $this->resources->get($handle);
        $query = $resource->query();

        foreach ($this->pairs($tag->string('where')) as [$field, $value]) {
            $query->where($field, $this->cast($value));
        }

        foreach ($this->pairs($tag->string('sort')) as [$field, $direction]) {
            $query->orderBy($field, strtolower($direction) === 'desc' ? 'desc' : 'asc');
        }

        if ($query->getQuery()->orders === []) {
            $sort = $resource->listingSort();
            $field = $sort;
            $dir = 'asc';
            if (str_contains($sort, ':')) {
                [$field, $dir] = explode(':', $sort, 2);
            }
            $query->orderBy($field, strtolower($dir) === 'desc' ? 'desc' : 'asc');
        }

        $paginator = null;

        if ($perPage = $tag->int('paginate')) {
            $paginator = $query->paginate($perPage, ['*'], $tag->string('page_name', 'page'));
            $models = $paginator->getCollection();
        } else {
            if ($limit = $tag->int('limit')) {
                $query->limit($limit);
            }
            if ($offset = $tag->int('offset')) {
                $query->offset($offset);
            }
            $models = $query->get();
        }

        $items = AugmentedResource::wrapMany($resource, $models);

        $extra = [
            'no_results' => $items->isEmpty(),
            'total_results' => $paginator ? $paginator->total() : $items->count(),
        ];

        if ($paginator instanceof LengthAwarePaginator) {
            $extra['paginate'] = [
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'has_more' => $paginator->hasMorePages(),
            ];
        }

        if (! $tag->isPair()) {
            return null;
        }

        if ($as = $tag->string('as')) {
            return $tag->parse([$as => $items] + $extra);
        }

        if ($items->isEmpty()) {
            return $tag->parse($extra);
        }

        return $tag->loop($items, $extra);
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private function pairs(string $value): array
    {
        $pairs = [];

        foreach (array_filter(array_map('trim', explode('|', $value))) as $part) {
            [$field, $rest] = array_pad(explode(':', $part, 2), 2, null);
            $pairs[] = [trim($field), $rest === null ? '' : trim($rest)];
        }

        return $pairs;
    }

    private function cast(string $value): mixed
    {
        if ($value === '') {
            return true;
        }

        $lower = strtolower($value);

        return match ($lower) {
            'true', 'yes', 'on' => true,
            'false', 'no', 'off' => false,
            'null' => null,
            default => is_numeric($value) ? $value + 0 : $value,
        };
    }
}
