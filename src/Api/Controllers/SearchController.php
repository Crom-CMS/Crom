<?php

declare(strict_types=1);

namespace Crom\Api\Controllers;

use Crom\Api\Controllers\Concerns\RespondsWithApi;
use Crom\Facades\Crom;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SearchController
{
    use RespondsWithApi;

    public function __invoke(Request $request, string $index): JsonResponse
    {
        return $this->cached($request, 'search', function () use ($request, $index) {
            $indexes = (array) config('crom.search.indexes', []);
            abort_unless(isset($indexes[$index]), 404);

            $q = (string) $request->query('q', $request->query('query', ''));
            $opts = \Crom\Api\Serializer::queryOptions($request);
            $site = $opts['site'];

            $query = Crom::search($index)->query($q);
            if ($site && $site !== '*') {
                $query->site($site);
            }

            $paginator = $query->paginate($opts['limit'], $opts['page']);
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

            return $this->json($this->serializer()->wrap(null, $paginator, [
                'search_query' => $q,
                'index' => $index,
            ]));
        });
    }
}
