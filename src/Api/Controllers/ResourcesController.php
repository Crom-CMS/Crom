<?php

declare(strict_types=1);

namespace Crom\Api\Controllers;

use Crom\Api\Controllers\Concerns\RespondsWithApi;
use Crom\Api\QueryFilters;
use Crom\Api\Serializer;
use Crom\Resources\AugmentedResource;
use Crom\Resources\Resource;
use Crom\Resources\ResourceManager;
use Crom\Resources\ResourceWriter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class ResourcesController
{
    use RespondsWithApi;

    public function __construct(
        private readonly ResourceManager $resources,
        private readonly ResourceWriter $writer,
    ) {}

    public function index(Request $request, string $resource): JsonResponse
    {
        return $this->cached($request, 'resources', function () use ($request, $resource) {
            $configured = $this->findResource($resource);
            if ($denied = $this->gate()->authorizeRead($request, 'resources')) {
                return $denied;
            }

            $opts = Serializer::queryOptions($request);
            $query = $configured->query();
            $this->applyFilters($query, $request);
            $this->applySort($query, $request, $configured);

            $paginator = $query->paginate($opts['limit'], ['*'], 'page', $opts['page']);
            $paginator->setCollection(
                $paginator->getCollection()->map(
                    fn (Model $model) => $this->serializer()->resourceRecord($configured, $model, $opts['fields'], $opts['includes'])
                )
            );

            return $this->json($this->serializer()->wrap(null, $paginator));
        });
    }

    public function show(Request $request, string $resource, string $id): JsonResponse
    {
        return $this->cached($request, 'resources', function () use ($request, $resource, $id) {
            $configured = $this->findResource($resource);
            if ($denied = $this->gate()->authorizeRead($request, 'resources')) {
                return $denied;
            }

            $model = $configured->find($id) ?? abort(404);
            $opts = Serializer::queryOptions($request);

            return $this->json($this->serializer()->wrap(
                $this->serializer()->resourceRecord($configured, $model, $opts['fields'], $opts['includes'])
            ));
        });
    }

    public function store(Request $request, string $resource): JsonResponse
    {
        $configured = $this->findResource($resource);
        if ($denied = $this->gate()->authorizeWrite($request, 'resources')) {
            return $denied;
        }
        abort_if($configured->readOnly(), 403, 'Resource is read-only.');

        $data = $this->validated($request, $configured);
        $model = $configured->newModel();
        $this->writer->save($configured, $model, $data);
        $this->cache()->bump();

        return $this->json($this->serializer()->wrap(
            $this->serializer()->resourceRecord($configured, $model->fresh())
        ), 201);
    }

    public function update(Request $request, string $resource, string $id): JsonResponse
    {
        $configured = $this->findResource($resource);
        if ($denied = $this->gate()->authorizeWrite($request, 'resources')) {
            return $denied;
        }
        abort_if($configured->readOnly(), 403, 'Resource is read-only.');

        $model = $configured->find($id) ?? abort(404);
        $data = $this->validated($request, $configured, $model);
        $this->writer->save($configured, $model, $data);
        $this->cache()->bump();

        return $this->json($this->serializer()->wrap(
            $this->serializer()->resourceRecord($configured, $model->fresh())
        ));
    }

    public function destroy(Request $request, string $resource, string $id): JsonResponse
    {
        $configured = $this->findResource($resource);
        if ($denied = $this->gate()->authorizeWrite($request, 'resources')) {
            return $denied;
        }
        abort_if($configured->readOnly(), 403, 'Resource is read-only.');

        $model = $configured->find($id) ?? abort(404);
        $this->writer->delete($configured, $model);
        $this->cache()->bump();

        return $this->json($this->serializer()->wrap(['deleted' => true]));
    }

    private function findResource(string $handle): Resource
    {
        return $this->resources->find($handle) ?? abort(404);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, Resource $resource, ?Model $existing = null): array
    {
        $blueprint = $resource->blueprint();
        $input = (array) $request->input();
        $pre = $existing
            ? $blueprint->preProcess($this->writer->extract($resource, $existing))
            : $blueprint->preProcess([]);

        $merged = array_replace_recursive($pre, $input);
        $rules = $blueprint->rules($merged, '');

        $validator = Validator::make($merged, $rules, [], $blueprint->attributes(''));
        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return $blueprint->process($merged);
    }

    private function applyFilters(Builder $query, Request $request): void
    {
        $filters = $request->query('filter', []);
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

    private function applySort(Builder $query, Request $request, Resource $resource): void
    {
        $sort = (string) $request->query('sort', '');
        if ($sort === '') {
            $default = $resource->listingSort();
            $field = $default;
            $dir = 'asc';
            if (str_contains($default, ':')) {
                [$field, $dir] = explode(':', $default, 2);
            }
            $query->orderBy($field, strtolower($dir) === 'desc' ? 'desc' : 'asc');

            return;
        }

        foreach (array_filter(array_map('trim', explode(',', $sort))) as $part) {
            $dir = str_starts_with($part, '-') ? 'desc' : 'asc';
            $field = ltrim($part, '-');
            if ($field !== '') {
                $query->orderBy($field, $dir);
            }
        }
    }
}
