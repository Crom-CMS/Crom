<?php

declare(strict_types=1);

namespace Crom\Templates\Tags;

use Crom\Templates\TagCall;

/**
 * `{{ trans key="nav.home" }}` — Laravel translator.
 */
class TransTag
{
    public function __invoke(TagCall $tag): string
    {
        $key = $tag->string('key', $tag->method() ?? '');

        return $key === '' ? '' : __($key);
    }
}
