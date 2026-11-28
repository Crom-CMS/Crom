<?php

declare(strict_types=1);

namespace Crom\Templates\Tags;

use Crom\Content\Entry;
use Crom\Contracts\EntryRepository;
use Crom\Contracts\TaxonomyRepository;
use Crom\Templates\TagCall;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * `{{ collection:blog limit="5" sort="date:desc" where="featured:true" }} ... {{ /collection:blog }}`
 *
 * Params: from (instead of the method, `blog|news` for several), limit, offset,
 * sort (`field:dir|field:dir`), where (`field:value|field:value`), term
 * (`taxonomy:slug`, entries tagged with that term), status
 * (published by default, "draft" or "any"), paginate (per page), page_name, as.
 * Body variables: entry fields, index, count, first, last, total_results,
 * no_results, and `paginate` when paginating.
 */
class CollectionTag
{
    public function __construct(
        private readonly EntryRepository $entries,
        private readonly TaxonomyRepository $taxonomies,
    ) {}

    public function __invoke(TagCall $tag): mixed
    {
        $from = $tag->method() ?? $tag->string('from', $tag->string('in'));

        if ($from === '') {
            $tag->fail('{{ collection }} needs a collection, e.g. {{ collection:blog }}');
        }

        $query = $this->entries->query()->whereCollection(array_values(array_filter(explode('|', $from))));

        if ($site = $tag->string('site')) {
            $query->whereSite($site);
        }

        $status = $tag->string('status', Entry::PUBLISHED);

        if ($status !== 'any') {
            $query->where('status', $status);
        }

        foreach ($this->pairs($tag->string('where')) as [$field, $value]) {
            $query->where($field, $this->cast($value));
        }

        foreach ($this->pairs($tag->string('term')) as [$taxonomy, $slug]) {
            $query->whereContains($this->taxonomies->find($taxonomy)?->fieldHandle() ?? $taxonomy, $slug);
        }

        foreach ($this->pairs($tag->string('sort')) as [$field, $direction]) {
            $query->orderBy($field, strtolower($direction) === 'desc' ? 'desc' : 'asc');
        }

        $paginator = null;

        if ($perPage = $tag->int('paginate')) {
            $paginator = $query->paginate($perPage, null, $tag->string('page_name', 'page'));
            $items = $paginator->getCollection();
        } else {
            if ($limit = $tag->int('limit')) {
                $query->limit($limit);
            }

            if ($offset = $tag->int('offset')) {
                $query->offset($offset);
            }

            $items = $query->get();
        }

        $extra = [
            'no_results' => $items->isEmpty(),
            'total_results' => $paginator ? $paginator->total() : $items->count(),
        ];

        if ($paginator) {
            $extra['paginate'] = $this->paginationData($paginator);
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
     * "a:b|c:d" → [[a, b], [c, d]]; a missing value defaults to "asc" / true.
     *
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
        return match (strtolower($value)) {
            'true' => true,
            'false' => false,
            'null' => null,
            default => is_numeric($value) ? $value + 0 : $value,
        };
    }

    private function paginationData(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'prev_url' => $paginator->previousPageUrl(),
            'next_url' => $paginator->nextPageUrl(),
            'has_pages' => $paginator->hasPages(),
        ];
    }
}
