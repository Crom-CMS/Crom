<?php

declare(strict_types=1);

namespace Crom\Support;

use DateTimeInterface;
use Symfony\Component\Yaml\Yaml as SymfonyYaml;

/**
 * YAML reading/writing with Crom's conventions (dates are kept as plain strings).
 */
class Yaml
{
    public static function parse(string $yaml): array
    {
        if (trim($yaml) === '') {
            return [];
        }

        $parsed = SymfonyYaml::parse($yaml, SymfonyYaml::PARSE_DATETIME);

        return is_array($parsed) ? self::normalize($parsed) : [];
    }

    public static function parseFile(string $path): array
    {
        return self::parse((string) file_get_contents($path));
    }

    public static function dump(array $data): string
    {
        return SymfonyYaml::dump(
            $data,
            20,
            2,
            SymfonyYaml::DUMP_MULTI_LINE_LITERAL_BLOCK | SymfonyYaml::DUMP_EMPTY_ARRAY_AS_SEQUENCE
        );
    }

    private static function normalize(array $data): array
    {
        foreach ($data as $key => $value) {
            if ($value instanceof DateTimeInterface) {
                $data[$key] = $value->format('H:i:s') === '00:00:00'
                    ? $value->format('Y-m-d')
                    : $value->format('Y-m-d H:i');
            } elseif (is_array($value)) {
                $data[$key] = self::normalize($value);
            }
        }

        return $data;
    }
}
