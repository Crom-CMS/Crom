<?php

declare(strict_types=1);

namespace Crom\Templates\Tags;

use Crom\Templates\TagCall;
use Illuminate\Support\HtmlString;

/**
 * Debug dump (only when APP_DEBUG is on): `{{ dump :var="entry" }}`.
 */
class DumpTag
{
    public function __invoke(TagCall $tag): mixed
    {
        if (! config('app.debug')) {
            return '';
        }

        $value = $tag->param('var', $tag->param('value'));
        if ($tag->method() && $value === null) {
            $value = $tag->context->lookup($tag->method());
        }

        $export = htmlspecialchars(print_r($this->plain($value), true), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return new HtmlString('<pre class="crom-dump" style="white-space:pre-wrap;font-size:12px;background:#0f172a;color:#e2e8f0;padding:1rem;border-radius:0.5rem;overflow:auto">'.$export.'</pre>');
    }

    private function plain(mixed $value): mixed
    {
        if (is_object($value) && method_exists($value, 'toArray')) {
            return $value->toArray();
        }

        if ($value instanceof \Traversable) {
            return iterator_to_array($value);
        }

        return $value;
    }
}
