<?php

declare(strict_types=1);

namespace Crom\Templates\Tags;

use Crom\Content\User;
use Crom\Templates\TagCall;
use Illuminate\Support\Facades\Auth;

/**
 * Current control panel user: `{{ user:name }}` / `{{ user }}...{{ /user }}`.
 */
class UserTag
{
    public function __invoke(TagCall $tag): mixed
    {
        $user = Auth::guard('crom')->user();

        if (! $user instanceof User) {
            return $tag->isPair() ? '' : null;
        }

        $data = [
            'id' => $user->id(),
            'name' => $user->name(),
            'email' => $user->email(),
            'super' => $user->isSuper(),
        ];

        if ($tag->isPair()) {
            return $tag->parse($data);
        }

        $field = $tag->method();
        if ($field === null || $field === '' || $field === 'current' || $field === 'me') {
            return $data['name'];
        }

        return $data[$field] ?? null;
    }
}
