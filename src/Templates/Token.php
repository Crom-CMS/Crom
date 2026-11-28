<?php

declare(strict_types=1);

namespace Crom\Templates;

/**
 * A piece of template source: plain text, or the inside of a {{ ... }} tag.
 */
final class Token
{
    public const TEXT = 'text';

    public const TAG = 'tag';

    public function __construct(
        public readonly string $type,
        public readonly string $content,
        public readonly int $line,
        public readonly int $column,
    ) {}
}
