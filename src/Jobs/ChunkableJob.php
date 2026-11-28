<?php

declare(strict_types=1);

namespace Crom\Jobs;

/**
 * A long-running operation that advances in time-budgeted chunks (no queue worker).
 */
interface ChunkableJob
{
    public function type(): string;

    /**
     * Initialise workdir / totals before the first chunk.
     */
    public function prepare(JobState $state): void;

    /**
     * Process as much as possible until $shouldStop returns true.
     * Update $state->cursor / processed / summary / errors.
     *
     * @param  callable(): bool  $shouldStop
     */
    public function chunk(JobState $state, callable $shouldStop): void;
}
