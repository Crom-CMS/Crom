<?php

declare(strict_types=1);

namespace Crom\Templates\Nodes;

use Crom\Templates\Context;
use Crom\Templates\Expressions\Expr;
use Crom\Templates\Runtime;

/**
 * `{{ $name = expression }}` — sets a variable in the current scope.
 */
final class AssignNode extends Node
{
    public function __construct(
        public readonly string $name,
        public readonly Expr $expression,
    ) {}

    public function render(Runtime $runtime, Context $context): string
    {
        $context->assign($this->name, $this->expression->evaluate($runtime, $context));

        return '';
    }
}
