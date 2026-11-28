<?php

declare(strict_types=1);

namespace Crom\Addon;

use Crom\Stores\Drivers;
use Crom\Support\Files;
use Crom\Support\Yaml;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Per-add-on settings bags (file: content/addons/{handle}.yaml, or crom_addon_settings).
 * Env-backed fields store only the env key name — never secret values.
 */
final class AddonSettingsRepository
{
    public function get(string $handle): array
    {
        if ($this->useDatabase()) {
            $this->ensureTable();
            $row = DB::connection(config('crom.database.connection'))
                ->table('crom_addon_settings')
                ->where('handle', $handle)
                ->first();

            if ($row === null) {
                return [];
            }

            $data = json_decode((string) $row->data, true);

            return is_array($data) ? $data : [];
        }

        $path = $this->path($handle);
        if (! is_file($path)) {
            return [];
        }

        $data = Yaml::parseFile($path);

        return is_array($data) ? $data : [];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function put(string $handle, array $data): void
    {
        // Never persist raw secret values for env fields — only the env key reference.
        $clean = [];
        foreach ($data as $key => $value) {
            if (is_array($value) && array_key_exists('env', $value)) {
                $clean[$key] = ['env' => (string) $value['env']];
            } else {
                $clean[$key] = $value;
            }
        }

        if ($this->useDatabase()) {
            $this->ensureTable();
            $connection = DB::connection(config('crom.database.connection'));
            $payload = [
                'handle' => $handle,
                'data' => json_encode($clean, JSON_UNESCAPED_SLASHES),
                'updated_at' => now(),
            ];
            if ($connection->table('crom_addon_settings')->where('handle', $handle)->exists()) {
                $connection->table('crom_addon_settings')->where('handle', $handle)->update($payload);
            } else {
                $payload['created_at'] = now();
                $connection->table('crom_addon_settings')->insert($payload);
            }

            return;
        }

        Files::atomicWrite($this->path($handle), Yaml::dump($clean));
    }

    /**
     * Resolve a setting value, reading from .env when the field is env-backed.
     */
    public function value(string $handle, string $key, mixed $default = null): mixed
    {
        $data = $this->get($handle);
        if (! array_key_exists($key, $data)) {
            return $default;
        }

        $value = $data[$key];
        if (is_array($value) && isset($value['env']) && is_string($value['env'])) {
            $env = $_ENV[$value['env']] ?? $_SERVER[$value['env']] ?? getenv($value['env']);

            return ($env === false || $env === null || $env === '') ? $default : $env;
        }

        return $value;
    }

    public function envIsSet(string $envKey): bool
    {
        $env = $_ENV[$envKey] ?? $_SERVER[$envKey] ?? getenv($envKey);

        return ! ($env === false || $env === null || $env === '');
    }

    private function path(string $handle): string
    {
        return rtrim((string) config('crom.paths.content', base_path('content')), '/').'/addons/'.$handle.'.yaml';
    }

    private function useDatabase(): bool
    {
        return Drivers::for('settings') === Drivers::DATABASE
            || Drivers::for('addons') === Drivers::DATABASE;
    }

    private function ensureTable(): void
    {
        $connection = config('crom.database.connection');
        if (Schema::connection($connection)->hasTable('crom_addon_settings')) {
            return;
        }

        Schema::connection($connection)->create('crom_addon_settings', function ($table): void {
            $table->string('handle')->primary();
            $table->json('data');
            $table->timestamps();
        });
    }
}
