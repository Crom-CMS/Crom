<?php

declare(strict_types=1);

namespace Crom\Imaging;

use Crom\Content\Asset;
use Crom\Contracts\AssetRepository;
use Crom\Support\Files;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Builds and caches transformed images; serves them through `/!/crom/img/...`.
 */
class ImageGenerator
{
    public function __construct(
        private readonly AssetRepository $assets,
        private readonly Transformer $transformer,
        private readonly FilesystemFactory $filesystems,
    ) {}

    /**
     * @param  array<string, mixed>|Params  $params
     */
    public function url(Asset|string $asset, array|Params $params = []): string
    {
        $asset = $this->resolve($asset);
        if (! $asset || ! $asset->isImage() || $asset->extension() === 'svg') {
            return $asset?->url() ?? '';
        }

        $params = $this->withFocal($asset, $params instanceof Params ? $params : Params::fromArray($params));
        if ($params->isEmpty()) {
            return $asset->url();
        }

        return URL::to('/!/crom/img/'.$params->toString().'/'.$this->encodePath($asset->path()));
    }

    /**
     * @param  array<int, int>  $widths
     * @param  array<string, mixed>  $params
     */
    public function srcset(Asset|string $asset, array $widths, array $params = []): string
    {
        $asset = $this->resolve($asset);
        if (! $asset) {
            return '';
        }

        $parts = [];
        foreach (array_values(array_unique(array_filter($widths, fn ($w) => is_numeric($w) && (int) $w > 0))) as $width) {
            $url = $this->url($asset, array_merge($params, ['w' => (int) $width]));
            $parts[] = $url.' '.$width.'w';
        }

        return implode(', ', $parts);
    }

    public function response(string $params, string $path): Response
    {
        $asset = $this->assets->find($this->decodePath($path)) ?? abort(404);
        if (! $asset->isImage() || $asset->extension() === 'svg' || ! $this->transformer->supports($asset->extension())) {
            abort(404);
        }

        $params = Params::fromString($params);
        $params = $this->withFocal($asset, $params);
        $cached = $this->ensure($asset, $params);

        return response()->file($cached, [
            'Content-Type' => $this->mime($params->format ?? pathinfo($cached, PATHINFO_EXTENSION)),
            'Cache-Control' => 'public, max-age='.(int) config('crom.images.cache_max_age', 31536000).', immutable',
        ]);
    }

    public function clearCache(): int
    {
        $root = $this->cacheRoot();
        if (! is_dir($root)) {
            return 0;
        }

        $count = 0;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $file) {
            $file->isDir() ? @rmdir($file->getPathname()) : (@unlink($file->getPathname()) && $count++);
        }

        return $count;
    }

    private function ensure(Asset $asset, Params $params): string
    {
        $format = $params->format ?? $this->defaultFormat($asset);
        $params = Params::fromArray([
            'w' => $params->width,
            'h' => $params->height,
            'fit' => $params->fit,
            'fm' => $format,
            'q' => $params->quality,
            'fx' => $params->focusX,
            'fy' => $params->focusY,
        ]);

        $cached = $this->cachePath($asset, $params);
        $source = $this->sourcePath($asset);

        if (is_file($cached) && filemtime($cached) >= filemtime($source)) {
            return $cached;
        }

        $this->transformer->transform($source, $cached, $params);

        return $cached;
    }

    private function withFocal(Asset $asset, Params $params): Params
    {
        if ($params->focusX !== null || $params->focusY !== null) {
            return $params;
        }

        $fx = $asset->get('focus_x');
        $fy = $asset->get('focus_y');
        if ($fx === null && $fy === null) {
            return $params;
        }

        return Params::fromArray([
            'w' => $params->width,
            'h' => $params->height,
            'fit' => $params->fit,
            'fm' => $params->format,
            'q' => $params->quality,
            'fx' => $fx ?? 50,
            'fy' => $fy ?? 50,
        ]);
    }

    private function sourcePath(Asset $asset): string
    {
        $disk = $this->filesystems->disk((string) config('crom.assets.disk', 'public'));
        $relative = trim((string) config('crom.assets.path', 'assets').'/'.$asset->path(), '/');

        if (! method_exists($disk, 'path')) {
            throw new \RuntimeException('Asset disk must expose local paths for image transforms.');
        }

        $path = $disk->path($relative);
        if (! is_file($path)) {
            abort(404);
        }

        return $path;
    }

    private function cachePath(Asset $asset, Params $params): string
    {
        $hash = substr(hash('sha256', $asset->path().'|'.$params->toString().'|'.(string) $asset->get('updated_at')), 0, 16);
        $ext = $params->format ?? $this->defaultFormat($asset);

        return $this->cacheRoot().'/'.$hash.'.'.$ext;
    }

    private function cacheRoot(): string
    {
        return rtrim((string) config('crom.images.cache_path', storage_path('crom/img')), '/');
    }

    private function defaultFormat(Asset $asset): string
    {
        $preferred = strtolower((string) config('crom.images.format', 'webp'));
        if ($preferred === 'webp' && function_exists('imagewebp')) {
            return 'webp';
        }
        if ($preferred === 'avif' && function_exists('imageavif')) {
            return 'avif';
        }

        $ext = $asset->extension();

        return in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true) ? ($ext === 'jpeg' ? 'jpg' : $ext) : 'jpg';
    }

    private function encodePath(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }

    private function decodePath(string $path): string
    {
        return Files::safeRelative(rawurldecode($path));
    }

    private function resolve(Asset|string $asset): ?Asset
    {
        return $asset instanceof Asset ? $asset : $this->assets->find($asset);
    }

    private function mime(string $format): string
    {
        return match (strtolower($format)) {
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'avif' => 'image/avif',
            default => 'image/jpeg',
        };
    }
}
