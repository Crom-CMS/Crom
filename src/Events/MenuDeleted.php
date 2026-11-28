<?php

declare(strict_types=1);

namespace Crom\Events;

use Crom\Navigation\Menu;

/**
 * Dispatched after a navigation menu is deleted.
 */
class MenuDeleted
{
    public function __construct(public readonly Menu $menu) {}
}
