<?php

declare(strict_types=1);

namespace Crom\Jobs;

/**
 * Persistent state for a chunked, resumable long-running operation.
 */
final class JobState
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_RUNNING = 'running';

    public const STATUS_PAUSED = 'paused';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    /**
     * @param  array<string, mixed>  $options
     * @param  array<string, mixed>  $cursor
     * @param  array<string, mixed>  $summary
     * @param  list<array{row?: int|string, message: string}>  $errors
     */
    public function __construct(
        public string $id,
        public string $type,
        public string $status = self::STATUS_PENDING,
        public array $options = [],
        public array $cursor = [],
        public int $processed = 0,
        public int $total = 0,
        public array $summary = [],
        public array $errors = [],
        public ?string $message = null,
        public ?string $error = null,
        public ?string $workdir = null,
        public ?string $createdAt = null,
        public ?string $updatedAt = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) ($data['id'] ?? ''),
            type: (string) ($data['type'] ?? ''),
            status: (string) ($data['status'] ?? self::STATUS_PENDING),
            options: is_array($data['options'] ?? null) ? $data['options'] : [],
            cursor: is_array($data['cursor'] ?? null) ? $data['cursor'] : [],
            processed: (int) ($data['processed'] ?? 0),
            total: (int) ($data['total'] ?? 0),
            summary: is_array($data['summary'] ?? null) ? $data['summary'] : [],
            errors: is_array($data['errors'] ?? null) ? $data['errors'] : [],
            message: isset($data['message']) ? (string) $data['message'] : null,
            error: isset($data['error']) ? (string) $data['error'] : null,
            workdir: isset($data['workdir']) ? (string) $data['workdir'] : null,
            createdAt: isset($data['created_at']) ? (string) $data['created_at'] : null,
            updatedAt: isset($data['updated_at']) ? (string) $data['updated_at'] : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'status' => $this->status,
            'options' => $this->options,
            'cursor' => $this->cursor,
            'processed' => $this->processed,
            'total' => $this->total,
            'summary' => $this->summary,
            'errors' => $this->errors,
            'message' => $this->message,
            'error' => $this->error,
            'workdir' => $this->workdir,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
            'percent' => $this->percent(),
            'complete' => $this->isComplete(),
        ];
    }

    public function percent(): int
    {
        if ($this->total <= 0) {
            return $this->isComplete() ? 100 : 0;
        }

        return (int) min(100, max(0, (int) floor(($this->processed / $this->total) * 100)));
    }

    public function isComplete(): bool
    {
        return in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_FAILED], true);
    }

    public function bumpProcessed(int $by = 1): void
    {
        $this->processed += $by;
    }

    public function addError(string $message, int|string|null $row = null): void
    {
        $entry = ['message' => $message];
        if ($row !== null) {
            $entry['row'] = $row;
        }
        $this->errors[] = $entry;
        if (count($this->errors) > 500) {
            $this->errors = array_slice($this->errors, -500);
        }
    }
}
