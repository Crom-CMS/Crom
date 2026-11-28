<?php

declare(strict_types=1);

namespace Crom\Jobs;

use Throwable;

/**
 * Runs ChunkableJob instances in time/memory-aware chunks for shared hosting.
 */
final class JobRunner
{
    /** @var array<string, class-string<ChunkableJob>> */
    private array $types = [];

    public function __construct(private readonly JobStore $store) {}

    /**
     * @param  class-string<ChunkableJob>  $class
     */
    public function register(string $type, string $class): void
    {
        $this->types[$type] = $class;
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public function start(string $type, array $options = []): JobState
    {
        $job = $this->resolve($type);
        $state = $this->store->create($type, $options);
        $state->workdir ??= $this->store->workdir($state->id);

        try {
            $job->prepare($state);
            $state->status = JobState::STATUS_RUNNING;
            $state->message = __('Prepared.');
            $this->store->save($state);
        } catch (Throwable $e) {
            $state->status = JobState::STATUS_FAILED;
            $state->error = $e->getMessage();
            $this->store->save($state);
            report($e);
        }

        return $state;
    }

    public function continue(string $id, ?float $budgetSeconds = null): JobState
    {
        $state = $this->store->find($id) ?? throw new \InvalidArgumentException("Job [{$id}] not found.");
        if ($state->isComplete()) {
            return $state;
        }

        $job = $this->resolve($state->type);
        $budget = $budgetSeconds ?? $this->defaultBudget();
        $deadline = microtime(true) + $budget;
        $memoryLimit = $this->memoryBudgetBytes();

        $shouldStop = function () use ($deadline, $memoryLimit): bool {
            if (microtime(true) >= $deadline) {
                return true;
            }
            if ($memoryLimit > 0 && memory_get_usage(true) >= $memoryLimit) {
                return true;
            }

            return false;
        };

        $state->status = JobState::STATUS_RUNNING;

        try {
            $job->chunk($state, $shouldStop);
            if (! $state->isComplete()) {
                if (($state->cursor['done'] ?? false) === true || ($state->total > 0 && $state->processed >= $state->total && ($state->cursor['phase'] ?? '') === 'done')) {
                    $state->status = JobState::STATUS_COMPLETED;
                    $state->message = __('Finished.');
                } else {
                    $state->status = JobState::STATUS_PAUSED;
                    $state->message = __('Paused — continue for the next chunk.');
                }
            }
        } catch (Throwable $e) {
            $state->status = JobState::STATUS_FAILED;
            $state->error = $e->getMessage();
            $state->addError($e->getMessage());
            report($e);
        }

        $this->store->save($state);

        return $state;
    }

    /**
     * Run until complete or failed (CLI / tests).
     */
    public function runToCompletion(string $id, ?float $budgetSeconds = null, int $maxRounds = 10_000): JobState
    {
        $state = $this->store->find($id) ?? throw new \InvalidArgumentException("Job [{$id}] not found.");
        $rounds = 0;
        while (! $state->isComplete() && $rounds++ < $maxRounds) {
            $state = $this->continue($id, $budgetSeconds ?? 5.0);
        }

        return $state;
    }

    private function resolve(string $type): ChunkableJob
    {
        $class = $this->types[$type] ?? null;
        if ($class === null) {
            throw new \InvalidArgumentException("Unknown job type [{$type}].");
        }

        return app($class);
    }

    private function defaultBudget(): float
    {
        $configured = (float) config('crom.jobs.chunk_seconds', 8);
        $max = (int) ini_get('max_execution_time');
        if ($max > 0) {
            $elapsed = max(0.0, microtime(true) - (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true)));
            $remaining = max(1.0, $max - $elapsed - 2.0);

            return min($configured, $remaining);
        }

        return $configured;
    }

    private function memoryBudgetBytes(): int
    {
        $limit = ini_get('memory_limit');
        if ($limit === false || $limit === '' || $limit === '-1') {
            return 0;
        }
        $bytes = $this->toBytes((string) $limit);
        // Leave headroom.
        return (int) max(0, (int) floor($bytes * 0.85));
    }

    private function toBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return 0;
        }
        $unit = strtolower(substr($value, -1));
        $num = (float) $value;
        return (int) match ($unit) {
            'g' => $num * 1024 * 1024 * 1024,
            'm' => $num * 1024 * 1024,
            'k' => $num * 1024,
            default => (int) $num,
        };
    }
}
