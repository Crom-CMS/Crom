<?php

declare(strict_types=1);

namespace Crom\Events;

use Crom\Content\GlobalSet;

/**
 * Dispatched after a global set has been saved.
 */
class GlobalSaved
{
    public function __construct(public readonly GlobalSet $global) {}
}
