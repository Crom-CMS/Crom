<?php

declare(strict_types=1);

namespace Crom\Templates\Tags;

use Crom\Content\Asset;
use Crom\Contracts\AssetRepository;
use Crom\Templates\TagCall;

/**
 * `{{ asset src="photos/hero.jpg" }}` prints the URL; as a pair, the body sees
 * url, alt, title, width, height, filename, extension, is_image, ...
 * `:src` may also be an asset value from a field.
 */
class AssetTag
{
    public function __construct(private readonly AssetRepository $assets) {}

    public function __invoke(TagCall $tag): mixed
    {
        $src = $tag->param('src', $tag->param('path', $tag->method()));

        if (is_iterable($src) && ! $src instanceof Asset) {
            $src = collect($src)->first();
        }

        $asset = $src instanceof Asset ? $src : (is_string($src) && $src !== '' ? $this->assets->find($src) : null);

        if (! $asset) {
            return null;
        }

        return $tag->isPair() ? $tag->parse($asset->toArray()) : $tag->runtime->output($asset->url());
    }
}
