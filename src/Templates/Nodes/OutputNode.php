<?php

declare(strict_types=1);

namespace Crom\Templates\Nodes;

use Crom\Templates\Context;
use Crom\Templates\Expressions\Expr;
use Crom\Templates\Runtime;

/**
 * `{{ expression }}`: prints the value, HTML-escaped unless it is already safe HTML.
 */
final class OutputNode extends Node
{
    public function __construct(public readonly Expr $expr) {}

    public function render(Runtime $runtime, Context $context): string
    {
        return $runtime->output($this->expr->evaluate($runtime, $context));
    }
}
