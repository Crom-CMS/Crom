<?php

declare(strict_types=1);

namespace Crom\Support;

/**
 * Splits and composes Markdown documents with a YAML front matter block.
 */
class FrontMatter
{
    /**
     * @return array{0: array, 1: string} [front matter data, body]
     */
    public static function parse(string $contents): array
    {
        $contents = str_replace("\r\n", "\n", $contents);

        if (! str_starts_with($contents, "---\n")) {
            return [[], $contents];
        }

        $end = strpos($contents, "\n---", 3);

        if ($end === false) {
            return [Yaml::parse(substr($contents, 4)), ''];
        }

        $yaml = substr($contents, 4, $end - 4);
        $body = substr($contents, $end + 4);
        $body = preg_replace('/^[^\n]*\n/', '', $body, 1) ?? '';

        return [Yaml::parse($yaml), ltrim($body, "\n")];
    }

    public static function compose(array $data, string $body): string
    {
        $yaml = $data === [] ? '' : rtrim(Yaml::dump($data), "\n")."\n";
        $body = rtrim($body)."\n";

        return "---\n{$yaml}---\n".($body === "\n" ? '' : $body);
    }
}
