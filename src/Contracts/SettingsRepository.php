<?php

declare(strict_types=1);

namespace Crom\Contracts;

/**
 * Keyed settings bags (email, maintenance, cp, advanced, sites…).
 *
 * @phpstan-type SettingsBag array<string, mixed>
 */
interface SettingsRepository
{
    /**
     * @return SettingsBag
     */
    public function get(string $handle): array;

    /**
     * @param  SettingsBag  $data
     */
    public function put(string $handle, array $data): void;

    /**
     * @return array<string, SettingsBag>
     */
    public function all(): array;

    public function forget(string $handle): void;
}
