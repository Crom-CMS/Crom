<?php

declare(strict_types=1);

namespace Crom\Events;

use Crom\Content\Entry;

/**
 * Dispatched right before an entry is written to storage.
 */
class EntrySaving
{
    public function __construct(public readonly Entry $entry) {}
}
