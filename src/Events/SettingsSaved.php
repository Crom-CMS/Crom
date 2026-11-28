<?php

declare(strict_types=1);

namespace Crom\Events;

/**
 * Dispatched after a settings bag (or General via the settings global) has been saved.
 */
class SettingsSaved
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public readonly string $handle,
        public readonly array $data,
    ) {}
}
