<?php

declare(strict_types=1);

namespace Crom\Seo\SocialImage;

use Crom\Contracts\AssetRepository;
use Crom\Support\Files;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use RuntimeException;

/**
 * GD-based Open Graph image renderer (1200×630 PNG). No headless browser.
 */
final class SocialImageGenerator
{
    public const WIDTH = 1200;

    public const HEIGHT = 630;

    public function __construct(
        private readonly TextLayout $layout,
        private readonly AssetRepository $assets,
        private readonly FilesystemFactory $filesystems,
    ) {}

    /**
     * @param  array{
     *     background_color: string,
     *     background_image: ?string,
     *     logo: ?string,
     *     title_size: int,
     *     title_color: string,
     *     padding: int,
     *     show_entry_image: bool,
     * }  $template
     */
    public function render(string $title, array $template, ?string $entryImagePath = null): string
    {
        if (! extension_loaded('gd')) {
            throw new RuntimeException('The GD extension is required to generate social images.');
        }

        $image = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        if ($image === false) {
            throw new RuntimeException('Unable to create OG image canvas.');
        }

        imagesavealpha($image, true);
        $this->fillBackground($image, $template);

        $padding = $template['padding'];
        $titleColor = $this->allocate($image, $template['title_color']);
        $fontRegular = $this->fontPath('Inter-Regular.ttf');
        $fontBold = $this->fontPath('Inter-Bold.ttf');
        $titleFont = is_file($fontBold) ? $fontBold : $fontRegular;

        if ($template['logo']) {
            $this->drawAsset($image, $template['logo'], $padding, $padding, 180, 64);
        }

        $entryImageWidth = 0;
        if ($template['show_entry_image'] && $entryImagePath) {
            $entryImageWidth = 360;
            $this->drawAsset(
                $image,
                $entryImagePath,
                self::WIDTH - $padding - $entryImageWidth,
                (int) ((self::HEIGHT - 240) / 2),
                $entryImageWidth,
                240,
                cover: true,
            );
        }

        $maxTextWidth = self::WIDTH - ($padding * 2) - ($entryImageWidth > 0 ? $entryImageWidth + 40 : 0);
        $size = (float) $template['title_size'];
        $lines = $this->layout->wrap($title, $titleFont, $size, $maxTextWidth);
        while (count($lines) > 4 && $size > 28) {
            $size -= 4;
            $lines = $this->layout->wrap($title, $titleFont, $size, $maxTextWidth);
        }
        $lines = array_slice($lines, 0, 4);

        $lineHeight = $this->layout->lineHeight($size);
        $blockHeight = count($lines) * $lineHeight;
        $y = (int) ((self::HEIGHT - $blockHeight) / 2) + (int) round($size);
        $x = $padding;

        foreach ($lines as $line) {
            imagettftext($image, $size, 0, $x, $y, $titleColor, $titleFont, $line);
            $y += $lineHeight;
        }

        ob_start();
        imagepng($image, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        if ($png === '') {
            throw new RuntimeException('Failed to encode OG PNG.');
        }

        return $png;
    }

    public function fontPath(string $file): string
    {
        return dirname(__DIR__, 3).'/resources/fonts/inter/'.$file;
    }

    /**
     * @param  \GdImage  $image
     * @param  array{background_color: string, background_image: ?string, logo: ?string, title_size: int, title_color: string, padding: int, show_entry_image: bool}  $template
     */
    private function fillBackground(\GdImage $image, array $template): void
    {
        $bg = $this->allocate($image, $template['background_color']);
        imagefilledrectangle($image, 0, 0, self::WIDTH, self::HEIGHT, $bg);

        if ($template['background_image']) {
            $this->drawAsset($image, $template['background_image'], 0, 0, self::WIDTH, self::HEIGHT, cover: true);
            // Darken slightly so title stays readable.
            $overlay = imagecolorallocatealpha($image, 15, 23, 42, 60);
            imagefilledrectangle($image, 0, 0, self::WIDTH, self::HEIGHT, $overlay);
        }
    }

    private function drawAsset(\GdImage $canvas, string $assetPath, int $x, int $y, int $w, int $h, bool $cover = false): void
    {
        $absolute = $this->absoluteAssetPath($assetPath);
        if ($absolute === null) {
            return;
        }

        $src = $this->loadImage($absolute);
        if ($src === null) {
            return;
        }

        $sw = imagesx($src);
        $sh = imagesy($src);
        if ($sw < 1 || $sh < 1) {
            imagedestroy($src);

            return;
        }

        if ($cover) {
            $scale = max($w / $sw, $h / $sh);
            $cw = (int) round($w / $scale);
            $ch = (int) round($h / $scale);
            $sx = (int) max(0, ($sw - $cw) / 2);
            $sy = (int) max(0, ($sh - $ch) / 2);
            imagecopyresampled($canvas, $src, $x, $y, $sx, $sy, $w, $h, min($cw, $sw), min($ch, $sh));
        } else {
            $scale = min($w / $sw, $h / $sh, 1.0);
            $dw = (int) round($sw * $scale);
            $dh = (int) round($sh * $scale);
            imagecopyresampled($canvas, $src, $x, $y, 0, 0, $dw, $dh, $sw, $sh);
        }

        imagedestroy($src);
    }

    private function absoluteAssetPath(string $path): ?string
    {
        $asset = $this->assets->find($path);
        if (! $asset || ! $asset->isImage() || $asset->extension() === 'svg') {
            return null;
        }

        try {
            $disk = $this->filesystems->disk((string) config('crom.assets.disk', 'public'));
            $relative = trim((string) config('crom.assets.path', 'assets').'/'.$asset->path(), '/');
            if (! method_exists($disk, 'path')) {
                return null;
            }
            $absolute = $disk->path($relative);

            return is_string($absolute) && is_file($absolute) ? $absolute : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function loadImage(string $path): ?\GdImage
    {
        $info = @getimagesize($path);
        if ($info === false) {
            return null;
        }

        $src = match ($info[2] ?? null) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_GIF => @imagecreatefromgif($path),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default => false,
        };

        return $src instanceof \GdImage ? $src : null;
    }

    private function allocate(\GdImage $image, string $hex): int
    {
        $hex = ltrim($hex, '#');
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));
        $color = imagecolorallocate($image, (int) $r, (int) $g, (int) $b);

        return $color === false ? 0 : $color;
    }

    public function write(string $png, string $destination): void
    {
        Files::atomicWrite($destination, $png);
    }
}
