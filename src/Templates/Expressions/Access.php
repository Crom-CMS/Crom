<?php

declare(strict_types=1);

namespace Crom\Templates\Expressions;

use Crom\Templates\Context;
use Crom\Templates\Runtime;

/**
 * Path access on a computed value, e.g. the `:name` in `people | first:name`.
 */
final class Access extends Expr
{
    /**
     * @param  array<int, string>  $segments
     */
    public function __construct(
        public readonly Expr $subject,
        public readonly array $segments,
    ) {}

    public function evaluate(Runtime $runtime, Context $context): mixed
    {
        $value = $this->subject->evaluate($runtime, $context);

        foreach ($this->segments as $segment) {
            if ($value === null) {
                return null;
            }

            $value = $runtime->access($value, $segment);
        }

        return $value;
    }
}
