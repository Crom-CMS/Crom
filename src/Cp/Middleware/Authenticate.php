<?php

declare(strict_types=1);

namespace Crom\Cp\Middleware;

use Closure;
use Crom\Content\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only lets authenticated Crom users with the `cp` permission into the control panel.
 */
class Authenticate
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('crom');

        if (! $guard->check()) {
            if ($request->expectsJson()) {
                abort(401);
            }

            return redirect()->guest(route('crom.login'));
        }

        $user = $guard->user();

        if (! $user instanceof User || ! $user->can('cp')) {
            $guard->logout();
            abort(403);
        }

        Auth::shouldUse('crom');

        return $next($request);
    }
}
