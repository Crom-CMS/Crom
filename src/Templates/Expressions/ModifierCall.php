<?php

declare(strict_types=1);

namespace Crom\Templates\Expressions;

use Crom\Templates\Context;
use Crom\Templates\Runtime;

/**
 * `value | name(arg, ...)`.
 */
final class ModifierCall extends Expr
{
    /**
     * @param  array<int, Expr>  $arguments
     */
    public function __construct(
        public readonly Expr $subject,
        public readonly string $name,
        public readonly array $arguments,
        public readonly int $line,
        public readonly int $column,
    ) {}

    public function evaluate(Runtime $runtime, Context $context): mixed
    {
        $arguments = [];

        foreach ($this->arguments as $argument) {
            $arguments[] = $argument->evaluate($runtime, $context);
        }

        return $runtime->modify($this->subject->evaluate($runtime, $context), $this->name, $arguments, $this->line, $this->column);
    }
}
