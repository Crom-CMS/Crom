<?php

declare(strict_types=1);

namespace Crom\Contracts;

use Crom\Navigation\Menu;
use Illuminate\Support\Collection;

/**
 * Storage for navigation menus.
 */
interface MenuRepository
{
    /**
     * @return Collection<string, Menu>
     */
    public function all(): Collection;

    public function find(string $handle): ?Menu;

    public function save(Menu $menu): Menu;

    public function delete(Menu $menu): void;
}
