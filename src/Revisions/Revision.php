<?php

declare(strict_types=1);

namespace Crom\Revisions;

use Crom\Content\User;
use Crom\Contracts\UserRepository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A full snapshot of an entry at a point in time (or a working-copy draft of edits).
 */
class Revision
{
    public const ACTION_SAVE = 'save';

    public const ACTION_PUBLISH = 'publish';

    public const ACTION_UNPUBLISH = 'unpublish';

    public const ACTION_RESTORE = 'restore';

    public const ACTION_SUBMIT = 'submit';

    public const ACTION_REQUEST_CHANGES = 'request_changes';

    public function __construct(
        private string $id,
        private string $entryId,
        private string $collection,
        private string $site,
        private string $action,
        private Carbon $date,
        private array $snapshot,
        private ?string $userId = null,
        private ?string $message = null,
        private bool $working = false,
    ) {}

    public static function make(
        string $entryId,
        string $collection,
        string $site,
        string $action,
        array $snapshot,
        ?string $userId = null,
        ?string $message = null,
        bool $working = false,
        ?Carbon $date = null,
        ?string $id = null,
    ): self {
        return new self(
            $id ?? (string) Str::ulid(),
            $entryId,
            $collection,
            $site,
            $action,
            $date ?? Carbon::now(),
            $snapshot,
            $userId,
            $message,
            $working,
        );
    }

    public function id(): string
    {
        return $this->id;
    }

    public function entryId(): string
    {
        return $this->entryId;
    }

    public function collection(): string
    {
        return $this->collection;
    }

    public function site(): string
    {
        return $this->site;
    }

    public function action(): string
    {
        return $this->action;
    }

    public function date(): Carbon
    {
        return $this->date;
    }

    /**
     * @return array{slug: ?string, status: string, date: ?string, parent: ?string, order: ?int, blueprint: ?string, data: array}
     */
    public function snapshot(): array
    {
        return $this->snapshot;
    }

    public function userId(): ?string
    {
        return $this->userId;
    }

    public function user(): ?User
    {
        return $this->userId ? app(UserRepository::class)->find($this->userId) : null;
    }

    public function message(): ?string
    {
        return $this->message;
    }

    public function working(): bool
    {
        return $this->working;
    }

    public function setWorking(bool $working): static
    {
        $this->working = $working;

        return $this;
    }

    public function setMessage(?string $message): static
    {
        $this->message = $message === '' ? null : $message;

        return $this;
    }

    public function setSnapshot(array $snapshot): static
    {
        $this->snapshot = $snapshot;

        return $this;
    }

    public function setAction(string $action): static
    {
        $this->action = $action;

        return $this;
    }

    public function setDate(Carbon $date): static
    {
        $this->date = $date;

        return $this;
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'entry_id' => $this->entryId,
            'collection' => $this->collection,
            'site' => $this->site,
            'user' => $this->userId,
            'action' => $this->action,
            'message' => $this->message,
            'date' => $this->date->toIso8601String(),
            'working' => $this->working,
            'snapshot' => $this->snapshot,
        ];
    }
}
