<?php

declare(strict_types=1);

namespace Crom\Templates\Tags;

use Crom\Templates\TagCall;
use Illuminate\Support\Facades\Session;

/**
 * Session / flash helpers: `{{ session:key }}`, `{{ session:flash key="status" }}`.
 */
class SessionTag
{
    public function __invoke(TagCall $tag): mixed
    {
        $method = $tag->method();

        if ($method === 'flash') {
            $key = $tag->string('key', 'status');

            return Session::get($key) ?? Session::get('crom.'.$key);
        }

        if ($method === 'has') {
            return Session::has($tag->string('key', ''));
        }

        if ($method !== null && $method !== '') {
            return Session::get($method) ?? Session::get('crom.'.$method);
        }

        $key = $tag->string('key', '');

        return $key !== '' ? Session::get($key) : null;
    }
}
