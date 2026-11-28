<?php

declare(strict_types=1);

namespace Crom\Templates\Nodes;

use Crom\Templates\Context;
use Crom\Templates\Expressions\Variable;
use Crom\Templates\Runtime;

/**
 * `{{ *recursive children* }}`: renders the enclosing loop's body again for the given items.
 */
final class RecursiveNode extends Node
{
    public function __construct(public readonly Variable $variable) {}

    public function render(Runtime $runtime, Context $context): string
    {
        return $runtime->recurse($this->variable->evaluate($runtime, $context), $context, $this->line, $this->column);
    }
}
