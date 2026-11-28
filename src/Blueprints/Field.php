<?php

declare(strict_types=1);

namespace Crom\Blueprints;

use Crom\Fieldtypes\Fieldtype;
use Crom\Fieldtypes\FieldtypeRegistry;
use Illuminate\Support\Str;

/**
 * A single field of a blueprint: a handle plus a config that selects and configures a fieldtype.
 *
 * Handles may be dotted (seo.title) to store values in nested arrays.
 */
class Field
{
    public const WIDTHS = [25, 33, 50, 66, 75, 100];

    private ?Fieldtype $fieldtype = null;

    public function __construct(
        private readonly string $handle,
        private readonly array $config = [],
    ) {}

    public function handle(): string
    {
        return $this->handle;
    }

    public function type(): string
    {
        return (string) ($this->config['type'] ?? 'text');
    }

    public function config(): array
    {
        return $this->config;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->config[$key] ?? $default;
    }

    public function display(): string
    {
        return (string) ($this->config['display'] ?? Str::of(Str::afterLast($this->handle, '.'))->replace('_', ' ')->ucfirst());
    }

    public function instructions(): ?string
    {
        return $this->config['instructions'] ?? null;
    }

    public function width(): int
    {
        $width = (int) ($this->config['width'] ?? 100);

        return in_array($width, self::WIDTHS, true) ? $width : 100;
    }

    /**
     * @return array<string, mixed> show-when conditions ({ field: value })
     */
    public function conditions(): array
    {
        return (array) ($this->config['if'] ?? []);
    }

    /**
     * Whether the field is visible for the given (nested) values.
     */
    public function conditionsMet(array $values): bool
    {
        foreach ($this->conditions() as $field => $expected) {
            $actual = data_get($values, $field);

            if (is_array($expected) ? ! in_array($actual, $expected, false) : $actual != $expected) {
                return false;
            }
        }

        return true;
    }

    public function fieldtype(): Fieldtype
    {
        return $this->fieldtype ??= app(FieldtypeRegistry::class)->make($this->type())->setField($this);
    }

    public function defaultValue(): mixed
    {
        return array_key_exists('default', $this->config) ? $this->config['default'] : $this->fieldtype()->defaultValue();
    }

    public function isRequired(): bool
    {
        return in_array('required', $this->validationRules(), true);
    }

    /**
     * @return array<int, mixed>
     */
    public function rules(): array
    {
        $rules = [...$this->validationRules(), ...$this->fieldtype()->rules()];

        if (! in_array('required', $rules, true)) {
            array_unshift($rules, 'nullable');
        }

        return array_values(array_unique($rules, SORT_REGULAR));
    }

    public function process(mixed $value): mixed
    {
        return $this->fieldtype()->process($value);
    }

    public function preProcess(mixed $value): mixed
    {
        return $this->fieldtype()->preProcess($value ?? $this->defaultValue());
    }

    public function augment(mixed $value): mixed
    {
        return $this->fieldtype()->augment($value ?? $this->defaultValue());
    }

    /**
     * @return array<int, mixed>
     */
    private function validationRules(): array
    {
        $rules = $this->config['validate'] ?? [];

        return is_string($rules) ? explode('|', $rules) : (array) $rules;
    }
}
