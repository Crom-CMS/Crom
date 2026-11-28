<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

/**
 * URL or relative path, optionally with a label.
 *
 * Stored as `{ url, text, new_window }` or a plain URL string when text is empty
 * and new_window is false (compact form).
 */
class Link extends Fieldtype
{
    protected static string $handle = 'link';

    public function graphqlType(\Crom\GraphQL\TypeManager $types, string $typeNamePrefix): \GraphQL\Type\Definition\Type
    {
        return $types->remember('Link', fn () => new \GraphQL\Type\Definition\ObjectType([
            'name' => 'Link',
            'fields' => [
                'url' => \GraphQL\Type\Definition\Type::string(),
                'text' => \GraphQL\Type\Definition\Type::string(),
                'new_window' => \GraphQL\Type\Definition\Type::boolean(),
            ],
        ]));
    }

    public function resolveGraphql(mixed $value, array $args = []): mixed
    {
        if (is_string($value) && $value !== '') {
            return ['url' => $value, 'text' => null, 'new_window' => false];
        }
        if (! is_array($value)) {
            return null;
        }

        return [
            'url' => $value['url'] ?? null,
            'text' => $value['text'] ?? null,
            'new_window' => (bool) ($value['new_window'] ?? false),
        ];
    }

    public static function description(): string
    {
        return 'A URL with an optional label.';
    }

    public function configFields(): array
    {
        return [
            'with_text' => ['type' => 'toggle', 'display' => 'Show link text'],
            'collections' => [
                'type' => 'list',
                'display' => 'Entry collections',
                'instructions' => 'Optional: allow picking an entry URL (not wired in M15 picker; paste URLs).',
            ],
        ];
    }

    public function rules(): array
    {
        return ['nullable'];
    }

    public function process(mixed $value): mixed
    {
        if (is_string($value)) {
            $url = trim($value);

            return $url === '' ? null : $url;
        }

        if (! is_array($value)) {
            return null;
        }

        $url = trim((string) ($value['url'] ?? ''));
        if ($url === '') {
            return null;
        }

        $text = trim((string) ($value['text'] ?? ''));
        $newWindow = (bool) ($value['new_window'] ?? false);

        if ($text === '' && ! $newWindow) {
            return $url;
        }

        return array_filter([
            'url' => $url,
            'text' => $text !== '' ? $text : null,
            'new_window' => $newWindow ?: null,
        ], fn ($v) => $v !== null);
    }

    public function preProcess(mixed $value): mixed
    {
        if (is_string($value)) {
            return ['url' => $value, 'text' => '', 'new_window' => false];
        }

        if (! is_array($value)) {
            return ['url' => '', 'text' => '', 'new_window' => false];
        }

        return [
            'url' => (string) ($value['url'] ?? ''),
            'text' => (string) ($value['text'] ?? ''),
            'new_window' => (bool) ($value['new_window'] ?? false),
        ];
    }

    public function augment(mixed $value): mixed
    {
        if (is_string($value) && $value !== '') {
            return ['url' => $value, 'text' => $value, 'new_window' => false];
        }

        if (! is_array($value) || empty($value['url'])) {
            return null;
        }

        $url = (string) $value['url'];
        $text = (string) ($value['text'] ?? $url);

        return [
            'url' => $url,
            'text' => $text !== '' ? $text : $url,
            'new_window' => (bool) ($value['new_window'] ?? false),
        ];
    }
}
