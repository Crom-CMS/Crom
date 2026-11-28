<?php

declare(strict_types=1);

namespace Crom\Http\Middleware;

use Closure;
use Crom\Content\User;
use Crom\Cp\UserPreferences;
use Crom\Sites\Sites;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Resolve the current site from the request (front end) or CP preferences.
 */
class ResolveSite
{
    public function __construct(
        private readonly Sites $sites,
        private readonly UserPreferences $preferences,
    ) {}

    public function handle(Request $request, Closure $next): mixed
    {
        if ($request->is(trim((string) config('crom.cp.route', 'crom'), '/').'*')) {
            $this->resolveCpSite();
        } else {
            $this->sites->resolveFromRequest($request);
        }

        return $next($request);
    }

    private function resolveCpSite(): void
    {
        $user = Auth::guard('crom')->user();

        if ($user instanceof User && $user->id()) {
            $handle = $this->preferences->get($user->id())['site'] ?? null;

            if (is_string($handle) && $this->sites->find($handle) && $this->canAccess($user, $handle)) {
                $this->sites->setCurrentHandle($handle);

                return;
            }
        }

        foreach ($this->sites->all() as $site) {
            if ($user instanceof User && $this->canAccess($user, $site->handle())) {
                $this->sites->setCurrent($site);

                return;
            }
        }

        $this->sites->setCurrent($this->sites->default());
    }

    private function canAccess(User $user, string $handle): bool
    {
        return $user->can('sites') || $user->can('sites.'.$handle.'.access') || $user->isSuper();
    }
}
