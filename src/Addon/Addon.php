<?php

declare(strict_types=1);

namespace Crom\Addon;

/**
 * Discovered add-on metadata (Composer package + extra.crom).
 *
 * @api
 */
final class Addon
{
    /**
     * @param  array<string, mixed>  $extra  extra.crom payload
     * @param  list<string>  $registers  human-readable list of what it registers (filled after boot)
     */
    public function __construct(
        public readonly string $package,
        public readonly string $handle,
        public readonly string $name,
        public readonly string $description,
        public readonly string $version,
        public readonly ?string $author,
        public readonly string $provider,
        public readonly string $path,
        public readonly array $extra,
        public readonly ?string $cromConstraint,
        public bool $compatible = true,
        public bool $enabled = true,
        public bool $booted = false,
        public ?string $bootError = null,
        public array $registers = [],
    ) {}

    public function settingsBlueprint(): ?string
    {
        $settings = $this->extra['settings'] ?? null;
        if (is_string($settings) && $settings !== '') {
            return $settings;
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'package' => $this->package,
            'handle' => $this->handle,
            'name' => $this->name,
            'description' => $this->description,
            'version' => $this->version,
            'author' => $this->author,
            'provider' => $this->provider,
            'path' => $this->path,
            'crom' => $this->cromConstraint,
            'compatible' => $this->compatible,
            'enabled' => $this->enabled,
            'booted' => $this->booted,
            'boot_error' => $this->bootError,
            'registers' => $this->registers,
            'has_settings' => $this->settingsBlueprint() !== null || ! empty($this->extra['settings']),
        ];
    }
}
