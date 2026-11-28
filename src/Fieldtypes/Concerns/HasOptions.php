<?php

declare(strict_types=1);

namespace Crom\Fieldtypes\Concerns;

use Crom\Fieldtypes\Option;

/**
 * Shared option handling for choice fieldtypes. Options may be a list or a value => label map.
 */
trait HasOptions
{
    /**
     * @return array<string, string> value => label
     */
    public function options(): array
    {
        $options = (array) $this->config('options', []);

        if (array_is_list($options)) {
            return array_combine(array_map('strval', $options), array_map('strval', $options)) ?: [];
        }

        return array_map('strval', $options);
    }

    protected function option(mixed $value): ?Option
    {
        if ($value === null || $value === '' || is_array($value)) {
            return null;
        }

        return new Option($value, $this->options()[(string) $value] ?? (string) $value);
    }

    /**
     * @return array<int, Option>
     */
    protected function optionList(mixed $values): array
    {
        return array_values(array_filter(array_map(fn ($v) => $this->option($v), (array) $values)));
    }

    /**
     * @return array<int, string>
     */
    protected function optionRules(): array
    {
        $values = array_keys($this->options());

        return $values === [] ? [] : ['in:'.implode(',', array_map(fn ($v) => str_replace(',', '\,', (string) $v), $values))];
    }
}
