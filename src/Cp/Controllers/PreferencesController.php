<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Content\User;
use Crom\Cp\Concerns\AuthorizesPermission;
use Crom\Cp\UserPreferences;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Saves CP preferences (theme, dashboard widgets).
 */
class PreferencesController
{
    use AuthorizesPermission;

    public function __invoke(Request $request, UserPreferences $preferences): JsonResponse
    {
        $this->authorize('cp');
        $user = Auth::guard('crom')->user();
        abort_unless($user instanceof User && $user->id(), 403);

        $allowedWidgets = array_merge(
            UserPreferences::WIDGETS,
            array_keys(app(\Crom\Addon\AddonManager::class)->widgets()),
        );

        $data = $request->validate([
            'theme' => ['sometimes', 'string', 'in:light,dark,system'],
            'widgets' => ['sometimes', 'array'],
            'widgets.*' => ['string', 'in:'.implode(',', $allowedWidgets)],
            'site' => ['sometimes', 'nullable', 'string'],
        ]);

        if (isset($data['site']) && $data['site'] !== null && ! app(\Crom\Sites\Sites::class)->find($data['site'])) {
            abort(422, 'Unknown site.');
        }

        if (isset($data['site']) && $data['site'] !== null) {
            abort_unless(
                $user->can('sites') || $user->can('sites.'.$data['site'].'.access') || $user->isSuper(),
                403
            );
            app(\Crom\Sites\Sites::class)->setCurrentHandle($data['site']);
        }

        $saved = $preferences->put($user->id(), $data);

        return response()->json(['preferences' => $saved]);
    }
}
