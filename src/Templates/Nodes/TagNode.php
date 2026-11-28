<?php

declare(strict_types=1);

namespace Crom\Templates\Nodes;

use Crom\Templates\Context;
use Crom\Templates\Expressions\Expr;
use Crom\Templates\Runtime;

/**
 * `{{ name:method param="value" :dynamic="expression" }}`, optionally with a body.
 */
final class TagNode extends Node
{
    /**
     * @param  array<string, Expr>  $params
     * @param  array<int, Node>|null  $body  null for single (self-closing) tags
     */
    public function __construct(
        public readonly string $name,
        public readonly ?string $method,
        public readonly array $params,
        public readonly ?array $body,
    ) {}

    public function render(Runtime $runtime, Context $context): string
    {
        return $runtime->callTag($this, $context);
    }
}
