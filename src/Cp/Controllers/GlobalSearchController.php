<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Content\User;
use Crom\Cp\Concerns\AuthorizesPermission;
use Crom\Cp\GlobalSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * JSON endpoint for the CP command palette.
 */
class GlobalSearchController
{
    use AuthorizesPermission;

    public function __invoke(Request $request, GlobalSearch $search): JsonResponse
    {
        $this->authorize('cp');
        $user = Auth::guard('crom')->user();
        abort_unless($user instanceof User, 403);

        $query = trim((string) $request->query('q', ''));

        return response()->json($search->search($user, $query));
    }
}
