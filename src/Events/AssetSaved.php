<?php

declare(strict_types=1);

namespace Crom\Events;

use Crom\Content\Asset;

/**
 * Dispatched after an asset has been uploaded or its metadata changed.
 */
class AssetSaved
{
    public function __construct(public readonly Asset $asset) {}
}
