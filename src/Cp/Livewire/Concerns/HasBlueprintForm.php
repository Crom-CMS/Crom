<?php

declare(strict_types=1);

namespace Crom\Cp\Livewire\Concerns;

use Crom\Blueprints\Blueprint;
use Crom\Support\Markdown;
use Livewire\Attributes\Renderless;

/**
 * Shared form state and behaviour for components editing content through a blueprint.
 */
trait HasBlueprintForm
{
    public array $values = [];

    abstract protected function blueprint(): Blueprint;

    #[Renderless]
    public function previewMarkdown(string $markdown): string
    {
        return app(Markdown::class)->toHtml($markdown);
    }

    /**
     * Validate visible fields and return all values converted to their stored form.
     */
    protected function validatedValues(): array
    {
        $blueprint = $this->blueprint();

        $rules = $blueprint->rules($this->values);

        if ($rules !== []) {
            $this->validate($rules, [], $blueprint->attributes());
        } else {
            $this->resetErrorBag();
        }

        return $blueprint->process($this->values);
    }
}
