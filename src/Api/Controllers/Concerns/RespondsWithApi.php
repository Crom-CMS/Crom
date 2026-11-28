<?php

declare(strict_types=1);

namespace Crom\Api\Controllers\Concerns;

use Crom\Api\ApiGate;
use Crom\Api\ResponseCache;
use Crom\Api\Serializer;
use Crom\Sites\Sites;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

trait RespondsWithApi
{
    protected function gate(): ApiGate
    {
        return app(ApiGate::class);
    }

    protected function serializer(): Serializer
    {
        return app(Serializer::class);
    }

    protected function cache(): ResponseCache
    {
        return app(ResponseCache::class);
    }

    /**
     * @param  callable(): JsonResponse  $callback
     */
    protected function cached(Request $request, string $resource, callable $callback): JsonResponse
    {
        if ($denied = $this->gate()->authorizeRead($request, $resource)) {
            return $denied;
        }

        $this->applySite($request);

        return $this->cache()->remember($request, $callback);
    }

    protected function applySite(Request $request): void
    {
        $site = $request->query('site');

        if (is_string($site) && $site !== '' && $site !== '*') {
            $sites = app(Sites::class);
            if ($sites->find($site)) {
                $sites->setCurrentHandle($site);
            }
        }
    }

    protected function json(mixed $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status);
    }
}
