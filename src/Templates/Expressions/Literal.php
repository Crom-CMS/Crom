<?php

declare(strict_types=1);

namespace Crom\Templates\Expressions;

use Crom\Templates\Context;
use Crom\Templates\Runtime;

final class Literal extends Expr
{
    public function __construct(public readonly mixed $value) {}

    public function evaluate(Runtime $runtime, Context $context): mixed
    {
        return $this->value;
    }
}
