<?php

declare(strict_types=1);

namespace Crom\Api\Controllers;

use Crom\Api\Controllers\Concerns\RespondsWithApi;
use Crom\Contracts\GlobalRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class GlobalsController
{
    use RespondsWithApi;

    public function __construct(private readonly GlobalRepository $globals) {}

    public function index(Request $request): JsonResponse
    {
        return $this->cached($request, 'globals', function () {
            $data = $this->globals->all()
                ->map(fn ($g) => $this->serializer()->global($g))
                ->values()
                ->all();

            return $this->json($this->serializer()->wrap($data));
        });
    }

    public function show(Request $request, string $handle): JsonResponse
    {
        return $this->cached($request, 'globals', function () use ($handle) {
            $global = $this->globals->find($handle) ?? abort(404);

            return $this->json($this->serializer()->wrap($this->serializer()->global($global)));
        });
    }
}
