<?php

declare(strict_types=1);

namespace Crom\Events;

use Crom\Content\Term;

class TermSaved
{
    public function __construct(public readonly Term $term) {}
}
