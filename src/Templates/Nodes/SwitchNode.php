<?php

declare(strict_types=1);

namespace Crom\Templates\Nodes;

use Crom\Templates\Context;
use Crom\Templates\Expressions\Expr;
use Crom\Templates\Runtime;

/**
 * `{{ switch expr }}` with `{{ case value }}` branches and optional `{{ default }}`.
 */
final class SwitchNode extends Node
{
    /**
     * @param  array<int, array{0: Expr|null, 1: array<int, Node>}>  $cases  match expr (null = default) and body
     */
    public function __construct(
        public readonly Expr $subject,
        public readonly array $cases,
    ) {}

    public function render(Runtime $runtime, Context $context): string
    {
        $value = $this->subject->evaluate($runtime, $context);

        foreach ($this->cases as [$match, $body]) {
            if ($match === null || Runtime::equals($value, $match->evaluate($runtime, $context))) {
                return $runtime->renderNodes($body, $context);
            }
        }

        return '';
    }
}
