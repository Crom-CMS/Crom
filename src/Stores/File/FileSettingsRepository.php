<?php

declare(strict_types=1);

namespace Crom\Stores\File;

use Crom\Contracts\SettingsRepository;
use Crom\Events\SettingsSaved;
use Crom\Support\Files;
use Crom\Support\Yaml;
use Illuminate\Contracts\Events\Dispatcher;

/**
 * Settings bags as content/settings/{handle}.yaml (sites → content/sites.yaml).
 */
class FileSettingsRepository implements SettingsRepository
{
    /** @var array<string, array>|null */
    private ?array $cache = null;

    public function __construct(
        private readonly string $contentPath,
        private readonly Dispatcher $events,
    ) {}

    public function get(string $handle): array
    {
        return $this->all()[$handle] ?? [];
    }

    public function put(string $handle, array $data): void
    {
        $path = $this->path($handle);
        $payload = $handle === 'sites' ? ['sites' => $data] : ['data' => $data];
        Files::atomicWrite($path, Yaml::dump($payload));
        $this->cache = null;
        $this->events->dispatch(new SettingsSaved($handle, $data));
    }

    public function all(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        $bags = [];

        foreach (glob($this->contentPath.'/settings/*.yaml') ?: [] as $file) {
            $handle = basename($file, '.yaml');
            $raw = Yaml::parseFile($file);
            $bags[$handle] = (array) ($raw['data'] ?? $raw);
        }

        $sitesPath = $this->contentPath.'/sites.yaml';
        if (is_file($sitesPath)) {
            $raw = Yaml::parseFile($sitesPath);
            $bags['sites'] = (array) ($raw['sites'] ?? $raw['data'] ?? $raw);
        }

        return $this->cache = $bags;
    }

    public function forget(string $handle): void
    {
        $path = $this->path($handle);
        if (is_file($path)) {
            Files::delete($path);
        }
        $this->cache = null;
    }

    private function path(string $handle): string
    {
        if ($handle === 'sites') {
            return $this->contentPath.'/sites.yaml';
        }

        return $this->contentPath.'/settings/'.Files::safeHandle($handle).'.yaml';
    }
}
