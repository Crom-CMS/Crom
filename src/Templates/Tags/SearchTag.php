<?php

declare(strict_types=1);

namespace Crom\Templates\Tags;

use Crom\Search\SearchManager;
use Crom\Templates\TagCall;
use Illuminate\Support\Facades\Request;

/**
 * `{{ search:results query="{get:q}" }}...{{ /search:results }}`
 */
class SearchTag
{
    public function __construct(private readonly SearchManager $search) {}

    public function __invoke(TagCall $tag): mixed
    {
        $query = trim($tag->string('query', $tag->string('q', (string) Request::query('q', ''))));
        $index = $tag->string('index', $this->search->defaultIndex() ?? 'site');
        $as = $tag->string('as', 'results');
        $site = $tag->param('site');
        $site = $site === null || $site === '' ? null : (string) $site;

        $limit = max(1, (int) $tag->param('limit', 10));
        $paginate = $tag->param('paginate');

        if ($paginate !== null && $paginate !== false && $paginate !== '') {
            $perPage = max(1, (int) $paginate);
            $page = max(1, (int) Request::query('page', 1));
            $paginator = $this->search->query($index)->query($query)->site($site)->paginate($perPage, $page);
            $results = collect($paginator->items());
            $total = $paginator->total();
            $pagination = $paginator;
        } else {
            $results = $this->search->search($index, $query, $site, $limit);
            $total = $results->count();
            $pagination = null;
        }

        $scope = [
            $as => $results->all(),
            'results' => $results->all(),
            'query' => $query,
            'search_query' => $query,
            'no_results' => $results->isEmpty(),
            'total_results' => $total,
            'paginate' => $pagination,
        ];

        if ($tag->isPair()) {
            return $tag->parse($scope);
        }

        return null;
    }
}
