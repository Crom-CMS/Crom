<?php

declare(strict_types=1);

namespace Crom\StaticCaching\Middleware;

use Closure;
use Crom\StaticCaching\StaticCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps a dedicated cookie in sync with the CP guard so Apache/LiteSpeed
 * file static caching never serves editors a stale HTML file.
 */
final class SyncBypassCookie
{
    public function handle(Request $request, Closure $next): mixed
    {
        /** @var Response $response */
        $response = $next($request);

        if (Auth::guard('crom')->check()) {
            $this->setCookie($response, cookie(
                StaticCache::BYPASS_COOKIE,
                '1',
                60 * 24 * 365,
            ));
        } elseif ($request->cookies->has(StaticCache::BYPASS_COOKIE)) {
            $this->setCookie($response, cookie()->forget(StaticCache::BYPASS_COOKIE));
        }

        return $response;
    }

    private function setCookie(Response $response, Cookie $cookie): void
    {
        // StreamedResponse (CSV exports, …) has no withCookie(); headers work for all.
        $response->headers->setCookie($cookie);
    }
}
