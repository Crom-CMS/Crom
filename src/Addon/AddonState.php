<?php

declare(strict_types=1);

namespace Crom\Addon;

use Crom\Support\Files;
use Crom\Support\Yaml;

/**
 * Enable/disable flags for discovered add-ons (disabled = not booted).
 */
final class AddonState
{
    public function path(): string
    {
        return rtrim((string) config('crom.paths.content', base_path('content')), '/').'/addons/_state.yaml';
    }

    public function enabled(string $handle, bool $default = true): bool
    {
        $all = $this->all();

        if (! array_key_exists($handle, $all)) {
            return $default;
        }

        return (bool) ($all[$handle]['enabled'] ?? $default);
    }

    public function setEnabled(string $handle, bool $enabled): void
    {
        $all = $this->all();
        $all[$handle] = array_merge($all[$handle] ?? [], ['enabled' => $enabled]);
        $this->write($all);
    }

    /**
     * @return array<string, array{enabled?: bool}>
     */
    public function all(): array
    {
        $path = $this->path();
        if (! is_file($path)) {
            return [];
        }

        $data = Yaml::parseFile($path);

        return is_array($data['addons'] ?? null) ? $data['addons'] : (is_array($data) ? $data : []);
    }

    /**
     * @param  array<string, array{enabled?: bool}>  $addons
     */
    private function write(array $addons): void
    {
        $path = $this->path();
        Files::atomicWrite($path, Yaml::dump(['addons' => $addons]));
    }
}
