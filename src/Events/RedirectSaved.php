<?php

declare(strict_types=1);

namespace Crom\Events;

use Crom\Seo\Redirect;

/**
 * Fired when a redirect is created or updated.
 */
class RedirectSaved
{
    public function __construct(public readonly Redirect $redirect) {}
}
