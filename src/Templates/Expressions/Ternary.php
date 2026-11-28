<?php

declare(strict_types=1);

namespace Crom\Templates\Expressions;

use Crom\Templates\Context;
use Crom\Templates\Runtime;

final class Ternary extends Expr
{
    public function __construct(
        public readonly Expr $condition,
        public readonly Expr $then,
        public readonly Expr $else,
    ) {}

    public function evaluate(Runtime $runtime, Context $context): mixed
    {
        return Runtime::truthy($this->condition->evaluate($runtime, $context))
            ? $this->then->evaluate($runtime, $context)
            : $this->else->evaluate($runtime, $context);
    }
}
