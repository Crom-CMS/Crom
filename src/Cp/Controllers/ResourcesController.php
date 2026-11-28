<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Cp\Concerns\AuthorizesPermission;
use Crom\Resources\ResourceManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * CP pages for custom Eloquent resources.
 */
class ResourcesController
{
    use AuthorizesPermission;

    public function __construct(private readonly ResourceManager $resources) {}

    public function show(string $resource): View
    {
        $this->authorize('resources.'.$resource.'.view');
        $model = $this->resources->find($resource) ?? abort(404);

        return view('crom::cp.resources.show', [
            'resource' => $model,
        ]);
    }

    public function create(string $resource): View
    {
        $this->authorize('resources.'.$resource.'.create');
        $model = $this->resources->find($resource) ?? abort(404);
        abort_if($model->readOnly(), 403);

        return view('crom::cp.resources.edit', [
            'resource' => $model,
            'id' => null,
        ]);
    }

    public function edit(string $resource, string $id): View
    {
        $user = auth('crom')->user();
        abort_unless(
            $user && ($user->can('resources.'.$resource.'.edit') || $user->can('resources.'.$resource.'.view')),
            403
        );
        $model = $this->resources->find($resource) ?? abort(404);
        $model->find($id) ?? abort(404);

        return view('crom::cp.resources.edit', [
            'resource' => $model,
            'id' => $id,
        ]);
    }

    public function search(Request $request, string $resource): JsonResponse
    {
        $this->authorize('resources.'.$resource.'.view');
        $model = $this->resources->find($resource) ?? abort(404);
        $q = trim((string) $request->query('q', ''));
        $query = $model->query();

        if ($q !== '') {
            $fields = $model->searchFields();
            $query->where(function ($builder) use ($fields, $q) {
                foreach ($fields as $i => $field) {
                    $method = $i === 0 ? 'where' : 'orWhere';
                    $builder->{$method}($field, 'like', '%'.$q.'%');
                }
            });
        }

        $titleField = $model->titleField();
        $items = $query->orderBy($titleField)->limit(20)->get()->map(fn ($row) => [
            'id' => $row->getKey(),
            'title' => $model->titleOf($row),
        ])->values();

        return response()->json($items);
    }
}
