<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Auth\Permissions;
use Crom\Cp\Concerns\AuthorizesPermission;
use Illuminate\Contracts\View\View;

/**
 * Read-only reference of every permission key.
 */
class PermissionsController
{
    use AuthorizesPermission;

    public function __invoke(): View
    {
        $this->authorizeAny('groups', 'users');

        return view('crom::cp.permissions.index', [
            'catalog' => Permissions::catalog(),
        ]);
    }
}
