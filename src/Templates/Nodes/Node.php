<?php

declare(strict_types=1);

namespace Crom\Templates\Nodes;

use Crom\Templates\Context;
use Crom\Templates\Runtime;

/**
 * A node of a parsed template. Nodes are plain data plus render logic and are
 * serialized into the template cache.
 */
abstract class Node
{
    public int $line = 0;

    public int $column = 0;

    abstract public function render(Runtime $runtime, Context $context): string;
}
