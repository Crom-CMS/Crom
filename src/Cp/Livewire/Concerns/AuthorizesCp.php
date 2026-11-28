<?php

declare(strict_types=1);

namespace Crom\Cp\Livewire\Concerns;

use Crom\Content\User;
use Illuminate\Support\Facades\Auth;

/**
 * Livewire boot hook rejecting anyone without CP access.
 */
trait AuthorizesCp
{
    public function bootAuthorizesCp(): void
    {
        $user = Auth::guard('crom')->user();

        abort_unless($user instanceof User && $user->can('cp'), 403);
    }

    protected function authorizeAbility(string $ability): void
    {
        $user = Auth::guard('crom')->user();

        abort_unless($user instanceof User && $user->can($ability), 403);
    }
}
