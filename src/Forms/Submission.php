<?php

declare(strict_types=1);

namespace Crom\Forms;

use Crom\Contracts\FormRepository;
use Crom\Contracts\SubmissionRepository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * One submission of a form: the processed field values and when it was sent.
 * Ids are ULIDs, so they sort by date.
 */
class Submission
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        private readonly string $id,
        private readonly string $form,
        private readonly array $data,
        private readonly Carbon $date,
    ) {}

    public static function make(string $form, array $data, ?Carbon $date = null): self
    {
        return new self(strtolower((string) Str::ulid()), $form, $data, $date ?? Carbon::now());
    }

    public function id(): string
    {
        return $this->id;
    }

    public function formHandle(): string
    {
        return $this->form;
    }

    public function form(): ?Form
    {
        return app(FormRepository::class)->find($this->form);
    }

    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        return $this->data;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return data_get($this->data, $key, $default);
    }

    public function date(): Carbon
    {
        return $this->date;
    }

    /**
     * A value as plain text, for lists, emails and CSV.
     */
    public function text(string $key): string
    {
        return self::stringify($this->get($key));
    }

    public static function stringify(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? __('Yes') : __('No'),
            is_array($value) => implode(', ', array_map(self::stringify(...), $value)),
            default => (string) $value,
        };
    }

    public function save(): static
    {
        app(SubmissionRepository::class)->save($this);

        return $this;
    }

    public function delete(): void
    {
        app(SubmissionRepository::class)->delete($this);
    }
}
