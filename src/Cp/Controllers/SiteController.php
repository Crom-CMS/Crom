<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Content\User;
use Crom\Cp\Concerns\AuthorizesPermission;
use Crom\Cp\UserPreferences;
use Crom\Sites\Sites;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Switch the active CP site (remembered in user preferences).
 */
class SiteController
{
    use AuthorizesPermission;

    public function __invoke(Request $request, Sites $sites, UserPreferences $preferences): RedirectResponse
    {
        $this->authorize('cp');
        $user = Auth::guard('crom')->user();
        abort_unless($user instanceof User && $user->id(), 403);

        $handle = (string) $request->validate(['site' => ['required', 'string']])['site'];
        abort_unless($sites->find($handle), 404);
        abort_unless($user->can('sites') || $user->can('sites.'.$handle.'.access') || $user->isSuper(), 403);

        $preferences->put($user->id(), ['site' => $handle]);
        $sites->setCurrentHandle($handle);

        return back();
    }
}
