<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

use Crom\Support\Yaml as YamlSupport;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml as SymfonyYaml;

/**
 * YAML document stored as a string (or parsed array when "parse" is true).
 */
class Yaml extends Fieldtype
{
    protected static string $handle = 'yaml';

    public static function title(): string
    {
        return 'YAML';
    }

    public static function description(): string
    {
        return 'Edit a YAML document.';
    }

    public function configFields(): array
    {
        return [
            'parse' => ['type' => 'toggle', 'display' => 'Store as data', 'instructions' => 'When on, YAML is parsed to an array on save.'],
            'rows' => ['type' => 'integer', 'display' => 'Rows'],
        ];
    }

    public function rules(): array
    {
        return ['nullable', 'string', function (string $attribute, mixed $value, \Closure $fail) {
            if (! is_string($value) || trim($value) === '') return;
            try {
                SymfonyYaml::parse($value);
            } catch (ParseException $e) {
                $fail(__('Invalid YAML: :error', ['error' => $e->getMessage()]));
            }
        }];
    }

    public function process(mixed $value): mixed
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        if ($this->config('parse')) {
            try {
                return SymfonyYaml::parse($value);
            } catch (ParseException) {
                return null;
            }
        }

        return $value;
    }

    public function preProcess(mixed $value): mixed
    {
        if (is_array($value)) {
            return YamlSupport::dump($value);
        }

        return is_string($value) ? $value : '';
    }
}
