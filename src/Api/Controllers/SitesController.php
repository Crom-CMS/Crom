<?php

declare(strict_types=1);

namespace Crom\Api\Controllers;

use Crom\Api\Controllers\Concerns\RespondsWithApi;
use Crom\Sites\Sites;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SitesController
{
    use RespondsWithApi;

    public function __construct(private readonly Sites $sites) {}

    public function index(Request $request): JsonResponse
    {
        return $this->cached($request, 'sites', function () {
            $data = $this->sites->all()
                ->map(fn ($site) => $this->serializer()->site($site))
                ->values()
                ->all();

            return $this->json($this->serializer()->wrap($data, null, [
                'current' => $this->sites->current()->handle(),
                'default' => $this->sites->default()->handle(),
            ]));
        });
    }
}
