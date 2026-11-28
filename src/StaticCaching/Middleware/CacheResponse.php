<?php

declare(strict_types=1);

namespace Crom\StaticCaching\Middleware;

use Closure;
use Crom\StaticCaching\StaticCache;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serve / store full-page static cache for eligible front-end GET requests.
 */
final class CacheResponse
{
    public function __construct(private readonly StaticCache $cache) {}

    public function handle(Request $request, Closure $next): mixed
    {
        if (! $this->cache->enabled()) {
            return $next($request);
        }

        if ($hit = $this->cache->get($request)) {
            return $this->cache->toResponse($hit);
        }

        $nocache = $this->cache->nocache();
        $shouldCapture = $this->cache->canAttempt($request);
        if ($shouldCapture) {
            $nocache->startCapturing();
        }

        try {
            /** @var Response $response */
            $response = $next($request);
        } finally {
            if ($shouldCapture) {
                $nocache->stopCapturing();
            }
        }

        if (! $this->cache->shouldStore($request, $response)) {
            // Still fill placeholders if any were emitted without storing.
            if ($shouldCapture && is_string($response->getContent())) {
                $response->setContent($nocache->replace((string) $response->getContent()));
            }

            return $response;
        }

        $html = (string) $response->getContent();
        $this->cache->store($request, $html);

        // Visitors going through Laravel get filled regions; file disk keeps placeholders.
        $response->setContent($nocache->replace($html));
        $response->headers->set('X-Crom-Static', 'miss');

        return $response;
    }
}
