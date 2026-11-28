<?php

declare(strict_types=1);

namespace Crom\StaticCaching;

/**
 * A cached HTML page plus the nocache region ids it references.
 */
final class CachedPage
{
    /**
     * @param  list<string>  $regionIds
     */
    public function __construct(
        public readonly string $html,
        public readonly array $regionIds = [],
    ) {}
}
