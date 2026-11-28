<?php

declare(strict_types=1);

namespace Crom\Http;

use Crom\Resources\AugmentedResource;
use Crom\Resources\Resource;
use Crom\View\PageRenderer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Renders a matched custom resource record.
 */
final class ResourceController
{
    public function __construct(private readonly PageRenderer $renderer) {}

    /**
     * @param  array<string, string>  $bindings
     */
    public function show(Request $request, Resource $resource, array $bindings): Response
    {
        $query = $resource->query();
        foreach ($bindings as $column => $value) {
            $query->where($column, $value);
        }

        $model = $query->first() ?? abort(404);
        $augmented = new AugmentedResource($resource, $model);
        $description = $augmented->get('excerpt') ?? $augmented->get('description');

        // Never put the raw Eloquent model in the cascade — only AugmentedResource.
        $html = $this->renderer->render(
            $resource->template(),
            $resource->layout(),
            null,
            $request,
            array_merge($augmented->all(), [
                'resource' => $resource,
                'record' => $augmented,
                'resource_handle' => $resource->handle(),
                'resource_id' => $model->getKey(),
                'seo_override' => [
                    'title' => $augmented->title(),
                    'description' => is_string($description) ? $description : null,
                    'canonical' => $augmented->url(),
                    'resource' => $resource->handle(),
                    'resource_id' => $model->getKey(),
                ],
            ]),
        );

        return response($html);
    }
}
