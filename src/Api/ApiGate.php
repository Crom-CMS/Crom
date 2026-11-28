<?php

declare(strict_types=1);

namespace Crom\Api;

use Crom\Api\Middleware\AuthenticateApiToken;
use Crom\Content\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Resource enablement, public vs token access, and write gates.
 */
final class ApiGate
{
    public function resourceEnabled(string $resource): bool
    {
        return (bool) config("crom.api.resources.{$resource}", false);
    }

    public function isPublic(string $resource): bool
    {
        return (bool) config("crom.api.public.{$resource}", false);
    }

    public function writesEnabled(): bool
    {
        return (bool) config('crom.api.write', false);
    }

    /**
     * @return JsonResponse|null 401/403/404 response when denied
     */
    public function authorizeRead(Request $request, string $resource): ?JsonResponse
    {
        if (! $this->resourceEnabled($resource)) {
            return response()->json(['message' => 'Resource not available.'], 404);
        }

        $token = AuthenticateApiToken::token($request);

        if ($token) {
            if (! $token->can('read', $resource)) {
                return response()->json(['message' => 'Token lacks read ability for this resource.'], 403);
            }

            return null;
        }

        if ($this->isPublic($resource)) {
            return null;
        }

        return response()->json(['message' => 'API token required.'], 401);
    }

    /**
     * @return JsonResponse|null denied response
     */
    public function authorizeWrite(Request $request, string $resource): ?JsonResponse
    {
        if (! $this->writesEnabled()) {
            return response()->json(['message' => 'API writes are disabled.'], 403);
        }

        if (! $this->resourceEnabled($resource)) {
            return response()->json(['message' => 'Resource not available.'], 404);
        }

        $token = AuthenticateApiToken::token($request);

        if (! $token) {
            return response()->json(['message' => 'API token required.'], 401);
        }

        if (! $token->can('write', $resource)) {
            return response()->json(['message' => 'Token lacks write ability for this resource.'], 403);
        }

        return null;
    }

    public function user(Request $request): ?User
    {
        $user = $request->attributes->get(AuthenticateApiToken::ATTR_USER);

        return $user instanceof User ? $user : null;
    }

    public function isAuthenticated(Request $request): bool
    {
        return AuthenticateApiToken::token($request) !== null;
    }
}
