<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

use Crom\Support\Yaml;

/**
 * Replicator preloaded with Crom's starter page blocks (hero, text, CTA, …).
 * Custom `sets` in the blueprint replace the defaults when provided.
 */
class PageBuilder extends Replicator
{
    protected static string $handle = 'page_builder';

    private static ?array $defaultSets = null;

    public static function title(): string
    {
        return 'Page builder';
    }

    public static function description(): string
    {
        return 'Page sections: hero, text, image, CTA, FAQ, and more.';
    }

    public function configFields(): array
    {
        $fields = parent::configFields();
        $fields['sets']['instructions'] = 'Leave empty to use the built-in starter blocks. YAML replaces them entirely when set.';

        return $fields;
    }

    public function sets(): array
    {
        $configured = parent::sets();

        return $configured !== [] ? $configured : $this->defaultSets();
    }

    public function view(): string
    {
        return 'crom::fieldtypes.replicator';
    }

    /**
     * @return array<string, array{display: string, fields: \Illuminate\Support\Collection}>
     */
    private function defaultSets(): array
    {
        if (self::$defaultSets === null) {
            $path = dirname(__DIR__, 2).'/resources/fieldtypes/page_builder_sets.yaml';
            $raw = is_file($path) ? Yaml::parseFile($path) : [];
            self::$defaultSets = $raw;
        }

        $sets = [];
        foreach (self::$defaultSets as $handle => $set) {
            if (! is_array($set) || ! is_string($handle) || $handle === '') {
                continue;
            }
            $sets[$handle] = [
                'display' => (string) ($set['display'] ?? \Illuminate\Support\Str::headline($handle)),
                'fields' => $this->nestedFields($set['fields'] ?? []),
            ];
        }

        return $sets;
    }
}
