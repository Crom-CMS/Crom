<?php

declare(strict_types=1);

namespace Crom\Cp\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends already-logged-in users from the login pages to the dashboard.
 */
class RedirectIfAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guard('crom')->check()) {
            return redirect()->route('crom.dashboard');
        }

        return $next($request);
    }
}
