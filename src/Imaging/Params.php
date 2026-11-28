<?php

declare(strict_types=1);

namespace Crom\Imaging;

/**
 * Image transform parameters. Encoded for URLs as `w800-h600-fitcrop-fmwebp-q80`.
 */
final class Params
{
    public const FITS = ['contain', 'cover', 'crop'];

    public const FORMATS = ['jpg', 'jpeg', 'png', 'webp', 'avif', 'gif'];

    public function __construct(
        public readonly ?int $width = null,
        public readonly ?int $height = null,
        public readonly string $fit = 'contain',
        public readonly ?string $format = null,
        public readonly int $quality = 80,
        public readonly ?float $focusX = null,
        public readonly ?float $focusY = null,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public static function fromArray(array $input): self
    {
        $fit = strtolower((string) ($input['fit'] ?? 'contain'));
        if ($fit === 'fill') {
            $fit = 'cover';
        }
        if (! in_array($fit, self::FITS, true)) {
            $fit = 'contain';
        }

        $format = isset($input['fm']) || isset($input['format'])
            ? strtolower((string) ($input['fm'] ?? $input['format']))
            : null;
        if ($format === 'jpeg') {
            $format = 'jpg';
        }
        if ($format !== null && ! in_array($format, self::FORMATS, true)) {
            $format = null;
        }

        $max = max(1, (int) config('crom.images.max_size', 4000));

        $width = isset($input['w']) || isset($input['width']) ? (int) ($input['w'] ?? $input['width']) : null;
        $height = isset($input['h']) || isset($input['height']) ? (int) ($input['h'] ?? $input['height']) : null;

        return new self(
            width: $width !== null ? max(1, min($max, $width)) : null,
            height: $height !== null ? max(1, min($max, $height)) : null,
            fit: $fit,
            format: $format,
            quality: max(1, min(100, (int) ($input['q'] ?? $input['quality'] ?? config('crom.images.quality', 80)))),
            focusX: self::focus($input['focus_x'] ?? $input['fx'] ?? null),
            focusY: self::focus($input['focus_y'] ?? $input['fy'] ?? null),
        );
    }

    public static function fromString(string $encoded): self
    {
        $parts = [];
        foreach (explode('-', $encoded) as $part) {
            if (preg_match('/^w(\d+)$/', $part, $m)) {
                $parts['w'] = (int) $m[1];
            } elseif (preg_match('/^h(\d+)$/', $part, $m)) {
                $parts['h'] = (int) $m[1];
            } elseif (preg_match('/^fit(contain|cover|crop)$/', $part, $m)) {
                $parts['fit'] = $m[1];
            } elseif (preg_match('/^fm(jpg|jpeg|png|webp|avif|gif)$/', $part, $m)) {
                $parts['fm'] = $m[1];
            } elseif (preg_match('/^q(\d+)$/', $part, $m)) {
                $parts['q'] = (int) $m[1];
            } elseif (preg_match('/^fx([\d.]+)$/', $part, $m)) {
                $parts['fx'] = (float) $m[1];
            } elseif (preg_match('/^fy([\d.]+)$/', $part, $m)) {
                $parts['fy'] = (float) $m[1];
            }
        }

        return self::fromArray($parts);
    }

    public function toString(): string
    {
        $parts = [];
        if ($this->width !== null) {
            $parts[] = 'w'.$this->width;
        }
        if ($this->height !== null) {
            $parts[] = 'h'.$this->height;
        }
        if ($this->fit !== 'contain') {
            $parts[] = 'fit'.$this->fit;
        }
        if ($this->format !== null) {
            $parts[] = 'fm'.$this->format;
        }
        if ($this->quality !== (int) config('crom.images.quality', 80)) {
            $parts[] = 'q'.$this->quality;
        }
        if ($this->focusX !== null) {
            $parts[] = 'fx'.$this->focusX;
        }
        if ($this->focusY !== null) {
            $parts[] = 'fy'.$this->focusY;
        }

        return $parts === [] ? 'original' : implode('-', $parts);
    }

    public function isEmpty(): bool
    {
        return $this->width === null && $this->height === null && $this->format === null;
    }

    private static function focus(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return max(0.0, min(100.0, (float) $value));
    }
}
