<?php

declare(strict_types=1);

namespace Crom\Cp\Concerns;

use Crom\Content\User;
use Illuminate\Support\Facades\Auth;

/**
 * Abort with 403 unless the current CP user may perform the ability.
 */
trait AuthorizesPermission
{
    protected function authorize(string $ability): void
    {
        $user = Auth::guard('crom')->user();

        abort_unless($user instanceof User && $user->can($ability), 403);
    }

    protected function authorizeAny(string ...$abilities): void
    {
        $user = Auth::guard('crom')->user();

        abort_unless($user instanceof User && collect($abilities)->contains(fn (string $a) => $user->can($a)), 403);
    }
}
