<?php

declare(strict_types=1);

namespace Crom\Templates\Expressions;

use Crom\Templates\Context;
use Crom\Templates\Runtime;

/**
 * A variable path such as `title`, `entry:author:name` or `posts.0.title`.
 */
final class Variable extends Expr
{
    /**
     * @param  array<int, string>  $segments
     */
    public function __construct(
        public readonly string $path,
        public readonly array $segments,
    ) {}

    public function evaluate(Runtime $runtime, Context $context): mixed
    {
        $value = $context->lookup($this->segments[0]);

        for ($i = 1, $count = count($this->segments); $i < $count && $value !== null; $i++) {
            $value = $runtime->access($value, $this->segments[$i]);
        }

        return $value;
    }
}
