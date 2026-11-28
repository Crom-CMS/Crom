<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

use Crom\Blueprints\Field;
use Illuminate\Support\Str;

/**
 * Base class of every fieldtype.
 *
 * Lifecycle: stored value --preProcess()--> CP input --process()--> stored value,
 * and stored value --augment()--> template value (Blade and Crom templates).
 */
abstract class Fieldtype
{
    public const OPTION_TYPES = ['text', 'textarea', 'integer', 'toggle', 'select', 'options', 'list'];

    protected static string $handle = '';

    protected ?Field $field = null;

    public function handle(): string
    {
        return static::$handle;
    }

    public static function typeHandle(): string
    {
        return static::$handle;
    }

    public function setField(Field $field): static
    {
        $this->field = $field;

        return $this;
    }

    public function field(): ?Field
    {
        return $this->field;
    }

    public function config(string $key, mixed $default = null): mixed
    {
        return $this->field?->get($key, $default) ?? $default;
    }

    public static function title(): string
    {
        return Str::headline(static::$handle);
    }

    /**
     * One line shown in the blueprint editor's fieldtype picker.
     */
    public static function description(): string
    {
        return '';
    }

    /**
     * Options this fieldtype accepts, shown in the blueprint editor.
     *
     * Each option is either a description string (edited as text) or an array with
     * "type" (text, textarea, integer, toggle, select, options, list), "display",
     * "instructions" and, for select and list, "choices" (value => label).
     *
     * @return array<string, string|array>
     */
    public function configFields(): array
    {
        return [];
    }

    /**
     * configFields() normalised to full option definitions.
     *
     * @return array<string, array{type: string, display: string, instructions: ?string, choices: array}>
     */
    public function configSchema(): array
    {
        $schema = [];

        foreach ($this->configFields() as $key => $definition) {
            $definition = is_string($definition) ? ['instructions' => $definition] : (array) $definition;

            $schema[$key] = [
                'type' => in_array($definition['type'] ?? 'text', self::OPTION_TYPES, true) ? $definition['type'] ?? 'text' : 'text',
                'display' => (string) ($definition['display'] ?? Str::headline($key)),
                'instructions' => $definition['instructions'] ?? null,
                'choices' => (array) ($definition['choices'] ?? []),
            ];
        }

        return $schema;
    }

    public function defaultValue(): mixed
    {
        return null;
    }

    /**
     * @return array<int, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function process(mixed $value): mixed
    {
        return $value === '' ? null : $value;
    }

    public function preProcess(mixed $value): mixed
    {
        return $value;
    }

    public function augment(mixed $value): mixed
    {
        return $value;
    }

    /**
     * JSON-safe API representation. Default path uses Serializer/JsonSafe via null
     * (returning null signals "use framework default"). Override to customise.
     *
     * Returning a non-null value is used as-is; subclasses that want the shared
     * defaults should not override this (or call parent and ignore).
     */
    public function toApi(mixed $value): mixed
    {
        return new \Crom\Api\UseDefaultApiSerialization;
    }

    /**
     * GraphQL output type for this field. Receives the TypeManager so nested /
     * union types can be registered. Returning Type::string() is the default.
     *
     * @param  \Crom\GraphQL\TypeManager  $types
     * @param  string  $typeNamePrefix  Unique prefix for nested types (blueprint + handle)
     */
    public function graphqlType(\Crom\GraphQL\TypeManager $types, string $typeNamePrefix): \GraphQL\Type\Definition\Type
    {
        return \GraphQL\Type\Definition\Type::string();
    }

    /**
     * Resolve a stored value for GraphQL. Default: same JSON-safe shape as REST (toApi / JsonSafe).
     */
    public function resolveGraphql(mixed $value, array $args = []): mixed
    {
        $custom = $this->toApi($value);

        if (! $custom instanceof \Crom\Api\UseDefaultApiSerialization) {
            return $custom;
        }

        return \Crom\Api\JsonSafe::make($this->augment($value));
    }

    /**
     * Extra data the CP input needs to display the current value (titles, thumbnails, ...).
     */
    public function preload(mixed $value): array
    {
        return [];
    }

    public function view(): string
    {
        return 'crom::fieldtypes.'.$this->handle();
    }
}
