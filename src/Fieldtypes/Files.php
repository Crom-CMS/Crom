<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

/**
 * Visitor file upload field for front-end forms. Stored as relative path(s) on the assets disk.
 */
class Files extends Fieldtype
{
    protected static string $handle = 'files';

    public static function description(): string
    {
        return 'File upload(s) on front-end forms.';
    }

    public function configFields(): array
    {
        return [
            'max_files' => ['type' => 'integer', 'display' => 'Maximum files', 'instructions' => '1 stores a single path instead of a list. Default 1.'],
            'max_size' => ['type' => 'integer', 'display' => 'Max size (KB)', 'instructions' => 'Falls back to crom.assets.max_size.'],
            'extensions' => ['type' => 'list', 'display' => 'Allowed extensions', 'instructions' => 'Empty = site asset extensions.'],
        ];
    }

    public function maxFiles(): int
    {
        $max = $this->config('max_files');

        return max(1, $max === null || $max === '' ? 1 : (int) $max);
    }

    public function single(): bool
    {
        return $this->maxFiles() === 1;
    }

    /**
     * @return list<string>
     */
    public function extensions(): array
    {
        $configured = $this->config('extensions');
        if (is_array($configured) && $configured !== []) {
            return array_values(array_filter(array_map(fn ($e) => strtolower(ltrim((string) $e, '.')), $configured)));
        }

        return array_map('strtolower', (array) config('crom.assets.allowed_extensions', []));
    }

    public function maxSizeKb(): int
    {
        $max = $this->config('max_size');

        return max(1, $max === null || $max === '' ? (int) config('crom.assets.max_size', 20480) : (int) $max);
    }

    public function rules(): array
    {
        $mimes = implode(',', $this->extensions());
        $fileRules = ['file', 'max:'.$this->maxSizeKb()];
        if ($mimes !== '') {
            $fileRules[] = 'mimes:'.$mimes;
        }

        if ($this->single()) {
            return $fileRules;
        }

        return array_merge(['array', 'max:'.$this->maxFiles()], array_map(fn ($r) => $r, []));
    }

    /**
     * Rules for each uploaded file when multiple.
     *
     * @return list<string>
     */
    public function fileRules(): array
    {
        $mimes = implode(',', $this->extensions());
        $rules = ['file', 'max:'.$this->maxSizeKb()];
        if ($mimes !== '') {
            $rules[] = 'mimes:'.$mimes;
        }

        return $rules;
    }

    public function process(mixed $value): mixed
    {
        if ($value === null || $value === '' || $value === []) {
            return $this->single() ? null : [];
        }

        if ($this->single()) {
            return is_string($value) ? $value : null;
        }

        return array_values(array_filter((array) $value, 'is_string'));
    }

    public function preProcess(mixed $value): mixed
    {
        return $value;
    }

    public function augment(mixed $value): mixed
    {
        return $value;
    }
}
