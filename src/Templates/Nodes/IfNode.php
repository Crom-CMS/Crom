<?php

declare(strict_types=1);

namespace Crom\Templates\Nodes;

use Crom\Templates\Context;
use Crom\Templates\Expressions\Expr;
use Crom\Templates\Runtime;

/**
 * `{{ if }}` / `{{ unless }}` with `{{ elseif }}` and `{{ else }}` branches.
 */
final class IfNode extends Node
{
    /**
     * @param  array<int, array{0: Expr|null, 1: array<int, Node>}>  $branches  condition (null = else) and body
     */
    public function __construct(public readonly array $branches) {}

    public function render(Runtime $runtime, Context $context): string
    {
        foreach ($this->branches as [$condition, $body]) {
            if ($condition === null || Runtime::truthy($condition->evaluate($runtime, $context))) {
                return $runtime->renderNodes($body, $context);
            }
        }

        return '';
    }
}
