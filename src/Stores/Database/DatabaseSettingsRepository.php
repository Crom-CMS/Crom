<?php

declare(strict_types=1);

namespace Crom\Stores\Database;

use Crom\Contracts\SettingsRepository;
use Crom\Events\SettingsSaved;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;

/**
 * Settings bags in crom_settings.
 */
class DatabaseSettingsRepository implements SettingsRepository
{
    /** @var array<string, array>|null */
    private ?array $cache = null;

    public function __construct(
        private readonly ConnectionInterface $connection,
        private readonly Dispatcher $events,
    ) {}

    public function get(string $handle): array
    {
        return $this->all()[$handle] ?? [];
    }

    public function put(string $handle, array $data): void
    {
        $now = Carbon::now();
        $payload = [
            'data' => json_encode($data, JSON_THROW_ON_ERROR),
            'updated_at' => $now,
        ];

        if ($this->table()->where('handle', $handle)->exists()) {
            $this->table()->where('handle', $handle)->update($payload);
        } else {
            $this->table()->insert($payload + [
                'handle' => $handle,
                'created_at' => $now,
            ]);
        }

        $this->cache = null;
        $this->events->dispatch(new SettingsSaved($handle, $data));
    }

    public function all(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        $bags = [];
        foreach ($this->table()->orderBy('handle')->get() as $row) {
            $bags[$row->handle] = json_decode((string) $row->data, true) ?: [];
        }

        return $this->cache = $bags;
    }

    public function forget(string $handle): void
    {
        $this->table()->where('handle', $handle)->delete();
        $this->cache = null;
    }

    private function table(): Builder
    {
        return $this->connection->table('crom_settings');
    }
}
