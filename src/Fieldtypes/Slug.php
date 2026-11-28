<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

use Illuminate\Support\Str;

/**
 * URL-safe slug, generated live from another field ("from") until edited by hand.
 */
class Slug extends Fieldtype
{
    protected static string $handle = 'slug';

    public static function description(): string
    {
        return 'A URL-friendly identifier generated from another field.';
    }

    public function configFields(): array
    {
        return [
            'from' => ['type' => 'text', 'display' => 'Generate from', 'instructions' => 'Handle of the source field (default: title).'],
        ];
    }

    public function from(): string
    {
        return (string) $this->config('from', 'title');
    }

    public function rules(): array
    {
        return ['string', 'max:200'];
    }

    public function process(mixed $value): mixed
    {
        $slug = is_scalar($value) ? Str::slug((string) $value) : '';

        return $slug === '' ? null : $slug;
    }

    public function preProcess(mixed $value): mixed
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
