<?php

declare(strict_types=1);

namespace Crom\Api\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Crom API + GraphQL CORS. Prepended ahead of Laravel's HandleCors so crom.api.cors
 * wins for the REST and GraphQL prefixes (including OPTIONS), even when cors.paths is ['api/*'].
 */
final class HandleApiCors
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('crom.api.cors.enabled') || ! $this->isCromCorsRequest($request)) {
            return $next($request);
        }

        // Preflight: answer here so HandleCors never short-circuits with "*".
        if ($request->isMethod('OPTIONS')) {
            return $this->apply($request, response('', 204));
        }

        return $this->apply($request, $next($request));
    }

    public function isCromApiRequest(Request $request): bool
    {
        return $this->matchesPrefix($request, (string) config('crom.api.route', 'api/crom'));
    }

    public function isCromCorsRequest(Request $request): bool
    {
        return $this->isCromApiRequest($request)
            || $this->matchesPrefix($request, (string) config('crom.graphql.route', 'graphql'));
    }

    private function matchesPrefix(Request $request, string $prefix): bool
    {
        $prefix = trim($prefix, '/');

        return $prefix !== '' && ($request->is($prefix) || $request->is($prefix.'/*'));
    }

    private function apply(Request $request, Response $response): Response
    {
        $this->stripCorsHeaders($response);

        $origin = (string) ($request->headers->get('Origin') ?? $request->server('HTTP_ORIGIN') ?? '');
        $allowed = array_values(array_filter((array) config('crom.api.cors.origins', ['*'])));
        $allowOrigin = null;

        if (in_array('*', $allowed, true)) {
            $allowOrigin = $origin !== '' ? $origin : '*';
        } elseif ($origin !== '' && in_array($origin, $allowed, true)) {
            $allowOrigin = $origin;
        }

        if ($allowOrigin !== null) {
            $response->headers->set('Access-Control-Allow-Origin', $allowOrigin);
            $response->headers->set('Access-Control-Allow-Methods', implode(', ', (array) config('crom.api.cors.methods', [])));
            $response->headers->set('Access-Control-Allow-Headers', implode(', ', (array) config('crom.api.cors.headers', [])));
            $response->headers->set('Access-Control-Max-Age', (string) (int) config('crom.api.cors.max_age', 86400));
            $response->headers->set('Vary', 'Origin');
        }

        return $response;
    }

    private function stripCorsHeaders(Response $response): void
    {
        foreach ([
            'Access-Control-Allow-Origin',
            'Access-Control-Allow-Methods',
            'Access-Control-Allow-Headers',
            'Access-Control-Allow-Credentials',
            'Access-Control-Expose-Headers',
            'Access-Control-Max-Age',
        ] as $header) {
            $response->headers->remove($header);
        }
    }
}
