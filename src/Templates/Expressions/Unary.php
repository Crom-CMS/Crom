<?php

declare(strict_types=1);

namespace Crom\Templates\Expressions;

use Crom\Templates\Context;
use Crom\Templates\Runtime;

final class Unary extends Expr
{
    public function __construct(
        public readonly string $operator,
        public readonly Expr $operand,
    ) {}

    public function evaluate(Runtime $runtime, Context $context): mixed
    {
        $value = $this->operand->evaluate($runtime, $context);

        return $this->operator === '-'
            ? -Runtime::number($value)
            : ! Runtime::truthy($value);
    }
}
