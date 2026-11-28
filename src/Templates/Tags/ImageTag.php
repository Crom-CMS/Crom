<?php

declare(strict_types=1);

namespace Crom\Templates\Tags;

use Crom\Content\Asset;
use Crom\Contracts\AssetRepository;
use Crom\Imaging\ImageGenerator;
use Crom\Templates\TagCall;
use Illuminate\Support\HtmlString;

/**
 * Invoked as `{{ crom:image :src="photo" w="800" fit="crop" }}` (not a top-level
 * `image` tag — that would shadow asset fields named `image`).
 */
class ImageTag
{
    public function __construct(
        private readonly AssetRepository $assets,
        private readonly ImageGenerator $images,
    ) {}

    public function __invoke(TagCall $tag): mixed
    {
        $src = $tag->param('src', $tag->param('path'));
        if (is_iterable($src) && ! $src instanceof Asset) {
            $src = collect($src)->first();
        }

        $asset = $src instanceof Asset ? $src : (is_string($src) && $src !== '' ? $this->assets->find($src) : null);
        if (! $asset) {
            return null;
        }

        $params = array_filter([
            'w' => $tag->param('w', $tag->param('width')),
            'h' => $tag->param('h', $tag->param('height')),
            'fit' => $tag->string('fit', '') ?: null,
            'fm' => $tag->string('fm', $tag->string('format', '')) ?: null,
            'q' => $tag->param('q', $tag->param('quality')),
        ], fn ($v) => $v !== null && $v !== '');

        $url = $this->images->url($asset, $params);
        $widths = $tag->param('srcset');
        $srcset = '';
        if (is_string($widths) && $widths !== '') {
            $list = array_map('intval', preg_split('/[,\s]+/', $widths) ?: []);
            $srcset = $this->images->srcset($asset, $list, $params);
        } elseif (is_array($widths)) {
            $srcset = $this->images->srcset($asset, $widths, $params);
        }

        if ($tag->isPair()) {
            return $tag->parse(array_merge($asset->toArray(), [
                'url' => $url,
                'srcset' => $srcset,
                'sizes' => $tag->string('sizes', ''),
            ]));
        }

        if ($tag->bool('tag')) {
            $attrs = [
                'src="'.e($url).'"',
                'alt="'.e((string) ($asset->alt() ?? '')).'"',
            ];
            if ($srcset !== '') {
                $attrs[] = 'srcset="'.e($srcset).'"';
            }
            if ($tag->string('sizes') !== '') {
                $attrs[] = 'sizes="'.e($tag->string('sizes')).'"';
            }
            if ($tag->has('loading')) {
                $attrs[] = 'loading="'.e($tag->string('loading', 'lazy')).'"';
            } else {
                $attrs[] = 'loading="lazy"';
            }
            if ($w = $params['w'] ?? null) {
                $attrs[] = 'width="'.(int) $w.'"';
            }
            if ($h = $params['h'] ?? null) {
                $attrs[] = 'height="'.(int) $h.'"';
            }

            return new HtmlString('<img '.implode(' ', $attrs).'>');
        }

        return $tag->runtime->output($url);
    }
}
