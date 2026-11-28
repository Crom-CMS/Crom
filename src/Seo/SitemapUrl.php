<?php

declare(strict_types=1);

namespace Crom\Seo;

use Illuminate\Support\Carbon;

/**
 * A plain URL row for the sitemap (custom resources, etc.).
 */
final class SitemapUrl
{
    public function __construct(
        private readonly string $loc,
        private readonly ?Carbon $lastmod = null,
    ) {}

    public function absoluteUrl(): string
    {
        return $this->loc;
    }

    public function url(): string
    {
        return $this->loc;
    }

    public function updatedAt(): ?Carbon
    {
        return $this->lastmod;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $default;
    }

    public function localization(string $site): null
    {
        return null;
    }

    public function published(): bool
    {
        return true;
    }
}
