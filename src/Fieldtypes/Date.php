<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

use Illuminate\Support\Carbon;
use Throwable;

/**
 * Date (Y-m-d) or date and time (Y-m-d H:i, with "time_enabled"). Augmented to Carbon.
 */
class Date extends Fieldtype
{
    protected static string $handle = 'date';

    public static function description(): string
    {
        return 'A date, optionally with a time.';
    }

    public function configFields(): array
    {
        return [
            'time_enabled' => ['type' => 'toggle', 'display' => 'Include a time'],
        ];
    }

    public function timeEnabled(): bool
    {
        return (bool) $this->config('time_enabled', false);
    }

    public function rules(): array
    {
        return ['date'];
    }

    public function process(mixed $value): mixed
    {
        $date = $this->parse($value);

        return $date?->format($this->timeEnabled() ? 'Y-m-d H:i' : 'Y-m-d');
    }

    public function preProcess(mixed $value): mixed
    {
        return $this->parse($value)?->format($this->timeEnabled() ? 'Y-m-d\TH:i' : 'Y-m-d') ?? '';
    }

    public function augment(mixed $value): mixed
    {
        return $this->parse($value);
    }

    public function toApi(mixed $value): mixed
    {
        $date = $this->parse($value);

        return $date?->format(DATE_ATOM);
    }

    public function graphqlType(\Crom\GraphQL\TypeManager $types, string $typeNamePrefix): \GraphQL\Type\Definition\Type
    {
        return \GraphQL\Type\Definition\Type::string();
    }

    public function resolveGraphql(mixed $value, array $args = []): mixed
    {
        return $this->toApi($value);
    }

    private function parse(mixed $value): ?Carbon
    {
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value);
        }

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse(str_replace('T', ' ', $value));
        } catch (Throwable) {
            return null;
        }
    }
}
