<?php

declare(strict_types=1);

namespace Crom\Templates\Nodes;

use Crom\Templates\Context;
use Crom\Templates\Expressions\Variable;
use Crom\Templates\Runtime;

/**
 * `{{ variable }} ... {{ /variable }}`: loops over lists, scopes into arrays and
 * objects, renders once for other truthy values.
 */
final class PairNode extends Node
{
    /**
     * @param  array<int, Node>  $body
     */
    public function __construct(
        public readonly Variable $variable,
        public readonly array $body,
    ) {}

    public function render(Runtime $runtime, Context $context): string
    {
        return $runtime->renderPair($this->variable->evaluate($runtime, $context), $this->body, $context);
    }
}
