<?php

declare(strict_types=1);

namespace Crom\GraphQL\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureGraphQlEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('crom.graphql.enabled')) {
            abort(404);
        }

        return $next($request);
    }
}
