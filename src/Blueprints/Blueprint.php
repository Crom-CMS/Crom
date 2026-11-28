<?php

declare(strict_types=1);

namespace Crom\Blueprints;

use Illuminate\Support\Collection;

/**
 * Describes the fields of a piece of content, grouped in tabs.
 */
class Blueprint
{
    /**
     * @param  Collection<string, Tab>  $tabs
     */
    public function __construct(
        private readonly string $handle,
        private readonly string $title,
        private Collection $tabs,
        private readonly array $config = [],
    ) {}

    public function handle(): string
    {
        return $this->handle;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function config(): array
    {
        return $this->config;
    }

    /**
     * @return Collection<string, Tab>
     */
    public function tabs(): Collection
    {
        return $this->tabs;
    }

    /**
     * @return Collection<string, Tab>
     */
    public function mainTabs(): Collection
    {
        return $this->tabs->reject(fn (Tab $tab) => $tab->isSidebar());
    }

    public function sidebar(): ?Tab
    {
        return $this->tabs->get('sidebar');
    }

    /**
     * @return Collection<string, Field> keyed by handle
     */
    public function fields(): Collection
    {
        return $this->tabs
            ->flatMap(fn (Tab $tab) => $tab->fields()->all())
            ->keyBy(fn (Field $field) => $field->handle());
    }

    public function field(string $handle): ?Field
    {
        return $this->fields()->get($handle);
    }

    public function hasField(string $handle): bool
    {
        return $this->fields()->has($handle);
    }

    public function seoEnabled(): bool
    {
        return ($this->config['seo'] ?? true) !== false;
    }

    /**
     * Add a field to a tab (creating the tab if needed) unless the handle already exists.
     */
    public function ensureField(Field $field, string $tab = 'main', bool $prepend = false, ?string $tabTitle = null): static
    {
        if ($this->hasField($field->handle())) {
            return $this;
        }

        if (! $this->tabs->has($tab)) {
            $this->tabs->put($tab, new Tab($tab, $tabTitle ?? ucfirst($tab), new Collection));
        }

        $prepend ? $this->tabs[$tab]->prepend($field) : $this->tabs[$tab]->push($field);

        return $this;
    }

    /**
     * Fill missing values with defaults and convert stored values to CP input values.
     */
    public function preProcess(array $data): array
    {
        $values = $data;

        foreach ($this->fields() as $field) {
            data_set($values, $field->handle(), $field->preProcess(data_get($data, $field->handle())));
        }

        return $values;
    }

    /**
     * Convert CP input values to stored values. Values without a field are kept as they are.
     */
    public function process(array $values): array
    {
        foreach ($this->fields() as $field) {
            data_set($values, $field->handle(), $field->process(data_get($values, $field->handle())));
        }

        return $values;
    }

    /**
     * Validation rules for visible fields, keyed by "{$prefix}{handle}".
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(array $values, string $prefix = 'values.'): array
    {
        $rules = [];

        foreach ($this->fields() as $field) {
            if ($field->conditionsMet($values)) {
                $rules[$prefix.$field->handle()] = $field->rules();
            }
        }

        return $rules;
    }

    /**
     * @return array<string, string> validation attribute names
     */
    public function attributes(string $prefix = 'values.'): array
    {
        return $this->fields()
            ->mapWithKeys(fn (Field $field) => [$prefix.$field->handle() => mb_strtolower($field->display())])
            ->all();
    }
}
