<?php

declare(strict_types=1);

namespace Crom\Templates\Expressions;

use Crom\Templates\Context;
use Crom\Templates\Runtime;

/**
 * Arithmetic, comparison, logical and null-coalescing operators.
 */
final class Binary extends Expr
{
    public function __construct(
        public readonly string $operator,
        public readonly Expr $left,
        public readonly Expr $right,
    ) {}

    public function evaluate(Runtime $runtime, Context $context): mixed
    {
        $left = $this->left->evaluate($runtime, $context);

        switch ($this->operator) {
            case '&&':
                return Runtime::truthy($left) && Runtime::truthy($this->right->evaluate($runtime, $context));
            case '||':
                return Runtime::truthy($left) || Runtime::truthy($this->right->evaluate($runtime, $context));
            case '??':
                return Runtime::isBlank($left) ? $this->right->evaluate($runtime, $context) : $left;
            case '?:':
                return Runtime::truthy($left) ? $left : $this->right->evaluate($runtime, $context);
        }

        $right = $this->right->evaluate($runtime, $context);

        return match ($this->operator) {
            '==' => Runtime::equals($left, $right),
            '!=' => ! Runtime::equals($left, $right),
            '>' => Runtime::compare($left, $right) > 0,
            '>=' => Runtime::compare($left, $right) >= 0,
            '<' => Runtime::compare($left, $right) < 0,
            '<=' => Runtime::compare($left, $right) <= 0,
            '+' => Runtime::number($left) + Runtime::number($right),
            '-' => Runtime::number($left) - Runtime::number($right),
            '*' => Runtime::number($left) * Runtime::number($right),
            '/' => Runtime::number($right) == 0 ? null : Runtime::number($left) / Runtime::number($right),
            '%' => (int) Runtime::number($right) === 0 ? null : (int) Runtime::number($left) % (int) Runtime::number($right),
            '~' => Runtime::stringify($left).Runtime::stringify($right),
        };
    }
}
