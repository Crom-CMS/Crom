<?php

declare(strict_types=1);

namespace Crom\Search;

/**
 * Tokenizes search text: lowercasing, accent folding, stop words, light stemming.
 */
final class Tokenizer
{
    private const STOP_EN = [
        'a', 'an', 'the', 'and', 'or', 'but', 'in', 'on', 'at', 'to', 'for', 'of', 'is', 'it', 'as', 'by', 'with', 'from', 'this', 'that', 'are', 'was', 'be', 'been',
    ];

    private const STOP_FR = [
        'le', 'la', 'les', 'un', 'une', 'des', 'et', 'ou', 'mais', 'dans', 'sur', 'au', 'aux', 'de', 'du', 'en', 'est', 'sont', 'pour', 'par', 'avec', 'ce', 'cette', 'ces',
    ];

    /**
     * @return list<string>
     */
    public function tokenize(string $text, string $lang = 'en'): array
    {
        $text = mb_strtolower($this->fold($text));
        $parts = preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $stops = $lang === 'fr' ? self::STOP_FR : self::STOP_EN;
        $tokens = [];

        foreach ($parts as $part) {
            if (in_array($part, $stops, true) || mb_strlen($part) < 2) {
                continue;
            }

            $tokens[] = $this->stem($part, $lang);
        }

        return array_values(array_unique($tokens));
    }

    /**
     * Query tokens; the last one is marked for prefix matching.
     *
     * @return list<array{token: string, prefix: bool}>
     */
    public function queryTokens(string $query, string $lang = 'en'): array
    {
        $raw = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($this->fold($query)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $stops = $lang === 'fr' ? self::STOP_FR : self::STOP_EN;
        $kept = [];

        foreach ($raw as $part) {
            if (in_array($part, $stops, true) || mb_strlen($part) < 2) {
                continue;
            }

            $kept[] = $part;
        }

        $out = [];
        $last = count($kept) - 1;

        foreach ($kept as $i => $part) {
            $out[] = [
                'token' => $this->stem($part, $lang),
                'prefix' => $i === $last,
                'raw' => $part,
            ];
        }

        return $out;
    }

    public function fold(string $text): string
    {
        $mapped = strtr($text, [
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a', 'æ' => 'ae',
            'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o', 'ø' => 'o',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
            'ý' => 'y', 'ÿ' => 'y', 'ñ' => 'n', 'ç' => 'c', 'ß' => 'ss',
            'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ä' => 'A', 'Ã' => 'A', 'Å' => 'A',
            'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ë' => 'E',
            'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I',
            'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O', 'Ö' => 'O', 'Õ' => 'O',
            'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U', 'Ü' => 'U',
            'Ñ' => 'N', 'Ç' => 'C', 'œ' => 'oe', 'Œ' => 'OE',
        ]);

        // Drop leftover combining marks / non-ascii after the map.
        $ascii = @iconv('UTF-8', 'ASCII//IGNORE', $mapped);

        return is_string($ascii) && $ascii !== '' ? $ascii : $mapped;
    }

    public function stem(string $token, string $lang = 'en'): string
    {
        if (mb_strlen($token) < 4) {
            return $token;
        }

        if ($lang === 'fr') {
            foreach (['issements', 'issement', 'ations', 'ation', 'ements', 'ement', 'euses', 'eurs', 'euse', 'eur', 'iques', 'ique', 'ments', 'ment', 'tions', 'tion', 'nes', 'nes', 'aux', 'eux', 'ais', 'ait', 'ant', 'ees', 'ée', 'es', 'ée', 'er', 'ez', 'ent'] as $suffix) {
                if (str_ends_with($token, $suffix) && mb_strlen($token) - mb_strlen($suffix) >= 3) {
                    return mb_substr($token, 0, -mb_strlen($suffix));
                }
            }

            return $token;
        }

        foreach (['ational', 'tional', 'enci', 'anci', 'izer', 'alli', 'entli', 'eli', 'ousli', 'ization', 'ation', 'ator', 'alism', 'iveness', 'fulness', 'ousness', 'aliti', 'iviti', 'biliti', 'ingly', 'edly', 'ness', 'ment', 'ence', 'ance', 'able', 'ible', 'ully', 'less', 'ies', 'ied', 'ing', 'ers', 'ied', 'ly', 'es', 'ed', 'er', 's'] as $suffix) {
            if (str_ends_with($token, $suffix) && mb_strlen($token) - mb_strlen($suffix) >= 3) {
                return mb_substr($token, 0, -mb_strlen($suffix));
            }
        }

        return $token;
    }

    /**
     * Levenshtein distance limited to short strings.
     */
    public function withinEditDistance(string $a, string $b, int $max = 1): bool
    {
        if ($a === $b) {
            return true;
        }

        if (abs(mb_strlen($a) - mb_strlen($b)) > $max) {
            return false;
        }

        return levenshtein($a, $b) <= $max;
    }
}
