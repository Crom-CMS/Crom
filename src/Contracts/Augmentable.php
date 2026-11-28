<?php

declare(strict_types=1);

namespace Crom\Contracts;

use Crom\Content\Augmented;

/**
 * Something that exposes template-ready ("augmented") values.
 */
interface Augmentable
{
    public function augmented(): Augmented;
}
