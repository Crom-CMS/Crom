<?php

declare(strict_types=1);

namespace Crom\Events;

use Crom\Content\Entry;

/**
 * Dispatched after an entry has been written to storage.
 */
class EntrySaved
{
    public function __construct(public readonly Entry $entry) {}
}
