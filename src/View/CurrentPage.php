<?php

declare(strict_types=1);

namespace Crom\View;

use Crom\Content\Entry;
use Crom\Content\Term;

/**
 * The entry (or taxonomy term) and template data of the front-end page being rendered
 * (null outside Crom pages).
 */
class CurrentPage
{
    private ?Entry $entry = null;

    private ?Term $term = null;

    private array $data = [];

    public function set(?Entry $entry, array $data, ?Term $term = null): void
    {
        $this->entry = $entry;
        $this->term = $term;
        $this->data = $data;
    }

    public function entry(): ?Entry
    {
        return $this->entry;
    }

    public function term(): ?Term
    {
        return $this->term;
    }

    public function data(): array
    {
        return $this->data;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return data_get($this->data, $key, $default);
    }
}
