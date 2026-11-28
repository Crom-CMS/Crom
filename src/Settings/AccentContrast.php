<?php

declare(strict_types=1);

namespace Crom\Settings;

/**
 * Validates accent colors for contrast against white / near-white backgrounds.
 */
final class AccentContrast
{
    /** WCAG AA normal-text minimum (4.5:1). */
    public const MIN_RATIO = 4.5;

    public static function isValid(string $hex): bool
    {
        $rgb = self::parse($hex);
        if ($rgb === null) {
            return false;
        }

        return self::ratio($rgb, [255, 255, 255]) >= self::MIN_RATIO
            && self::ratio($rgb, [250, 250, 250]) >= self::MIN_RATIO;
    }

    /**
     * @return array{0: int, 1: int, 2: int}|null
     */
    public static function parse(string $hex): ?array
    {
        $hex = ltrim(trim($hex), '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        if (! preg_match('/^[0-9a-fA-F]{6}$/', $hex)) {
            return null;
        }

        return [
            hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)),
            hexdec(substr($hex, 4, 2)),
        ];
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $a
     * @param  array{0: int, 1: int, 2: int}  $b
     */
    public static function ratio(array $a, array $b): float
    {
        $l1 = self::luminance($a);
        $l2 = self::luminance($b);
        $lighter = max($l1, $l2);
        $darker = min($l1, $l2);

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $rgb
     */
    private static function luminance(array $rgb): float
    {
        $channels = array_map(function (int $c): float {
            $s = $c / 255;

            return $s <= 0.03928 ? $s / 12.92 : (($s + 0.055) / 1.055) ** 2.4;
        }, $rgb);

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }
}
