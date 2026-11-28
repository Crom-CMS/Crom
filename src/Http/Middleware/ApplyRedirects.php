<?php

declare(strict_types=1);

namespace Crom\Http\Middleware;

use Crom\Seo\RedirectRepository;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies Crom redirects before the front-end fallback.
 */
class ApplyRedirects
{
    public function __construct(private readonly RedirectRepository $redirects) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return $next($request);
        }

        $uri = '/'.trim($request->path(), '/');
        $uri = $uri === '//' ? '/' : ($uri === '' ? '/' : $uri);
        $redirect = $this->redirects->find($uri);

        if (! $redirect) {
            return $next($request);
        }

        $target = $redirect->to;
        if (str_starts_with($target, '/')) {
            $target = url($target);
        }

        return redirect()->to($target, $redirect->status);
    }
}
