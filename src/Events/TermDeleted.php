<?php

declare(strict_types=1);

namespace Crom\Events;

use Crom\Content\Term;

class TermDeleted
{
    public function __construct(public readonly Term $term) {}
}
