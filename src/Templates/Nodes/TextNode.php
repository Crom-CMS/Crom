<?php

declare(strict_types=1);

namespace Crom\Templates\Nodes;

use Crom\Templates\Context;
use Crom\Templates\Runtime;

final class TextNode extends Node
{
    public function __construct(public readonly string $text) {}

    public function render(Runtime $runtime, Context $context): string
    {
        return $this->text;
    }
}
