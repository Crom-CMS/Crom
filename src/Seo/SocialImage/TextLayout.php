<?php

declare(strict_types=1);

namespace Crom\Seo\SocialImage;

/**
 * UTF-8 word wrapping for GD TrueType text. Falls back to LTR line boxes when
 * the host lacks a shaping engine for complex RTL scripts (Arabic/Hebrew still
 * render glyph-by-glyph so the image never blanks).
 */
final class TextLayout
{
    /**
     * @return list<string>
     */
    public function wrap(string $text, string $font, float $size, int $maxWidth): array
    {
        $text = trim(preg_replace("/\s+/u", ' ', $text) ?? $text);
        if ($text === '') {
            return [];
        }

        // Soft LTR mark so RTL runs don't reverse the whole canvas awkwardly.
        if ($this->looksRtl($text)) {
            $text = "\u{200E}".$text;
        }

        $words = preg_split('/\s+/u', $text) ?: [$text];
        $lines = [];
        $current = '';

        foreach ($words as $word) {
            $candidate = $current === '' ? $word : $current.' '.$word;
            if ($this->width($candidate, $font, $size) <= $maxWidth) {
                $current = $candidate;

                continue;
            }

            if ($current !== '') {
                $lines[] = $current;
                $current = '';
            }

            if ($this->width($word, $font, $size) <= $maxWidth) {
                $current = $word;

                continue;
            }

            foreach ($this->splitLongWord($word, $font, $size, $maxWidth) as $chunk) {
                $lines[] = $chunk;
            }
        }

        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines;
    }

    public function width(string $text, string $font, float $size): int
    {
        $box = @imagettfbbox($size, 0, $font, $text);
        if ($box === false) {
            return (int) round(mb_strlen($text) * $size * 0.55);
        }

        return (int) abs($box[2] - $box[0]);
    }

    public function lineHeight(float $size): int
    {
        return (int) round($size * 1.25);
    }

    private function looksRtl(string $text): bool
    {
        return (bool) preg_match('/[\x{0590}-\x{05FF}\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{08A0}-\x{08FF}]/u', $text);
    }

    /**
     * @return list<string>
     */
    private function splitLongWord(string $word, string $font, float $size, int $maxWidth): array
    {
        $chars = preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $chunks = [];
        $current = '';

        foreach ($chars as $char) {
            $candidate = $current.$char;
            if ($current !== '' && $this->width($candidate, $font, $size) > $maxWidth) {
                $chunks[] = $current;
                $current = $char;
            } else {
                $current = $candidate;
            }
        }

        if ($current !== '') {
            $chunks[] = $current;
        }

        return $chunks;
    }
}
