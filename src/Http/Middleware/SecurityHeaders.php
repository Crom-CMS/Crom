<?php

declare(strict_types=1);

namespace Crom\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers for the Crom control panel (and optionally the whole app).
 */
final class SecurityHeaders
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'SAMEORIGIN', false);
        $response->headers->set('X-Content-Type-Options', 'nosniff', false);
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin', false);
        $response->headers->set('Permissions-Policy', 'geolocation=(), microphone=(), camera=()', false);

        if (! $response->headers->has('Content-Security-Policy')) {
            // frame-ancestors mirrors X-Frame-Options for modern browsers.
            $response->headers->set('Content-Security-Policy', "frame-ancestors 'self'", false);
        }

        return $response;
    }
}
