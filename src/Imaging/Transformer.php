<?php

declare(strict_types=1);

namespace Crom\Imaging;

use RuntimeException;

/**
 * Resizes / crops images with GD. Focal point (0–100%) biases cover/crop.
 */
class Transformer
{
    public function supports(string $extension): bool
    {
        $extension = strtolower($extension);

        return in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)
            || ($extension === 'avif' && function_exists('imagecreatefromavif'));
    }

    public function transform(string $source, string $destination, Params $params): array
    {
        if (! extension_loaded('gd')) {
            throw new RuntimeException('The PHP GD extension is required for image transforms.');
        }

        $image = $this->load($source);
        $srcW = imagesx($image);
        $srcH = imagesy($image);

        [$dstW, $dstH, $srcX, $srcY, $cropW, $cropH] = $this->geometry($srcW, $srcH, $params);

        $canvas = imagecreatetruecolor($dstW, $dstH);
        if ($canvas === false) {
            imagedestroy($image);
            throw new RuntimeException('Could not create image canvas.');
        }

        $this->preserveAlpha($canvas, $params->format ?? pathinfo($destination, PATHINFO_EXTENSION));
        imagecopyresampled($canvas, $image, 0, 0, $srcX, $srcY, $dstW, $dstH, $cropW, $cropH);
        imagedestroy($image);

        $this->save($canvas, $destination, $params);
        imagedestroy($canvas);

        return ['width' => $dstW, 'height' => $dstH];
    }

    /**
     * @return array{0: int, 1: int, 2: int, 3: int, 4: int, 5: int} dstW, dstH, srcX, srcY, cropW, cropH
     */
    private function geometry(int $srcW, int $srcH, Params $params): array
    {
        $fit = $params->fit;
        $targetW = $params->width;
        $targetH = $params->height;

        if ($targetW === null && $targetH === null) {
            return [$srcW, $srcH, 0, 0, $srcW, $srcH];
        }

        if ($targetW === null) {
            $targetW = (int) max(1, round($srcW * ($targetH / $srcH)));
        }
        if ($targetH === null) {
            $targetH = (int) max(1, round($srcH * ($targetW / $srcW)));
        }

        if ($fit === 'contain') {
            $ratio = min($targetW / $srcW, $targetH / $srcH);
            $dstW = max(1, (int) round($srcW * $ratio));
            $dstH = max(1, (int) round($srcH * $ratio));

            return [$dstW, $dstH, 0, 0, $srcW, $srcH];
        }

        // cover / crop: fill the box, cropping overflow around the focal point
        $ratio = max($targetW / $srcW, $targetH / $srcH);
        $cropW = max(1, (int) round($targetW / $ratio));
        $cropH = max(1, (int) round($targetH / $ratio));
        $fx = ($params->focusX ?? 50.0) / 100;
        $fy = ($params->focusY ?? 50.0) / 100;
        $srcX = (int) round(($srcW - $cropW) * $fx);
        $srcY = (int) round(($srcH - $cropH) * $fy);
        $srcX = max(0, min($srcW - $cropW, $srcX));
        $srcY = max(0, min($srcH - $cropH, $srcY));

        return [$targetW, $targetH, $srcX, $srcY, $cropW, $cropH];
    }

    private function load(string $path): \GdImage
    {
        $info = @getimagesize($path);
        if ($info === false) {
            throw new RuntimeException('Not a readable image.');
        }

        $image = match ($info[2]) {
            IMAGETYPE_JPEG => imagecreatefromjpeg($path),
            IMAGETYPE_PNG => imagecreatefrompng($path),
            IMAGETYPE_GIF => imagecreatefromgif($path),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? imagecreatefromwebp($path) : false,
            defined('IMAGETYPE_AVIF') ? IMAGETYPE_AVIF : -1 => function_exists('imagecreatefromavif') ? imagecreatefromavif($path) : false,
            default => false,
        };

        if ($image === false) {
            throw new RuntimeException('Unsupported or unreadable image type.');
        }

        return $image;
    }

    private function preserveAlpha(\GdImage $canvas, string $format): void
    {
        if (in_array(strtolower($format), ['png', 'webp', 'avif', 'gif'], true)) {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            imagefilledrectangle($canvas, 0, 0, imagesx($canvas), imagesy($canvas), $transparent);
        }
    }

    private function save(\GdImage $image, string $destination, Params $params): void
    {
        $dir = dirname($destination);
        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException('Could not create image cache directory.');
        }

        $format = strtolower($params->format ?? pathinfo($destination, PATHINFO_EXTENSION) ?: 'jpg');
        $quality = $params->quality;

        $ok = match ($format) {
            'png' => imagepng($image, $destination, (int) max(0, min(9, round((100 - $quality) / 10)))),
            'gif' => imagegif($image, $destination),
            'webp' => function_exists('imagewebp') && imagewebp($image, $destination, $quality),
            'avif' => function_exists('imageavif') && imageavif($image, $destination, $quality),
            default => imagejpeg($image, $destination, $quality),
        };

        if ($ok === false) {
            throw new RuntimeException('Could not write transformed image.');
        }
    }
}
