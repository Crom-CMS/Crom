<?php

declare(strict_types=1);

namespace Crom\Events;

use Crom\Content\Asset;

/**
 * Dispatched after an asset has been deleted.
 */
class AssetDeleted
{
    public function __construct(public readonly Asset $asset) {}
}
