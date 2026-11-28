<?php

declare(strict_types=1);

namespace Crom\Templates\Expressions;

use Crom\Templates\Context;
use Crom\Templates\Runtime;

/**
 * An expression inside a tag: literal, variable, operation or modifier call.
 */
abstract class Expr
{
    abstract public function evaluate(Runtime $runtime, Context $context): mixed;
}
