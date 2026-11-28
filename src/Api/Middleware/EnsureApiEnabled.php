<?php

declare(strict_types=1);

namespace Crom\Api\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureApiEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('crom.api.enabled')) {
            return response()->json(['message' => 'API is disabled.'], 404);
        }

        return $next($request);
    }
}
