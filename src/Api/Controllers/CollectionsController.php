<?php

declare(strict_types=1);

namespace Crom\Api\Controllers;

use Crom\Api\Controllers\Concerns\RespondsWithApi;
use Crom\Contracts\CollectionRepository;
use Crom\Cp\Support\EntryTree;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CollectionsController
{
    use RespondsWithApi;

    public function __construct(private readonly CollectionRepository $collections) {}

    public function index(Request $request): JsonResponse
    {
        return $this->cached($request, 'collections', function () {
            $data = $this->collections->all()->map(fn ($c) => [
                'handle' => $c->handle(),
                'title' => $c->title(),
                'route' => $c->route(),
                'dated' => $c->dated(),
                'structured' => $c->structured(),
                'sites' => $c->sites(),
                'api_url' => url(trim((string) config('crom.api.route', 'api/crom'), '/').'/collections/'.$c->handle().'/entries'),
            ])->values()->all();

            return $this->json($this->serializer()->wrap($data));
        });
    }

    public function tree(Request $request, string $collection, EntryTree $tree): JsonResponse
    {
        return $this->cached($request, 'entries', function () use ($request, $collection, $tree) {
            $model = $this->collections->find($collection) ?? abort(404);
            abort_unless($model->structured(), 404);

            $opts = \Crom\Api\Serializer::queryOptions($request);
            $publicOnly = ! $this->gate()->isAuthenticated($request);

            $map = function (array $branches) use (&$map, $opts, $publicOnly): array {
                $out = [];
                foreach ($branches as $branch) {
                    $entry = $branch['entry'];
                    if ($publicOnly && ! $entry->published()) {
                        continue;
                    }
                    $node = $this->serializer()->entry($entry, $opts['fields'], $opts['includes']);
                    $node['children'] = $map($branch['children']);
                    $out[] = $node;
                }

                return $out;
            };

            return $this->json($this->serializer()->wrap($map($tree->build($model))));
        });
    }
}
