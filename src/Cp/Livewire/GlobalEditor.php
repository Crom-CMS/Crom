<?php

declare(strict_types=1);

namespace Crom\Cp\Livewire;

use Crom\Blueprints\Blueprint;
use Crom\Content\GlobalSet;
use Crom\Contracts\GlobalRepository;
use Crom\Cp\Livewire\Concerns\HasBlueprintForm;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

/**
 * Edits a global set through its blueprint.
 */
class GlobalEditor extends CpComponent
{
    use HasBlueprintForm;

    #[Locked]
    public string $handle;

    #[Locked]
    public ?string $backUrl = null;

    #[Locked]
    public ?string $backLabel = null;

    #[Locked]
    public ?string $permission = null;

    public function mount(string $handle, ?string $backUrl = null, ?string $backLabel = null, ?string $permission = null): void
    {
        $this->permission = $permission;
        $this->authorizeAbility($this->permission ?? 'globals');
        $this->handle = $handle;
        $this->backUrl = $backUrl;
        $this->backLabel = $backLabel;
        $this->values = $this->blueprint()->preProcess($this->global()->data());
    }

    public function save(): void
    {
        $this->authorizeAbility($this->permission ?? 'globals');
        $global = $this->global();
        $global->setData($this->validatedValues());
        app(GlobalRepository::class)->save($global);

        if ($this->handle === 'settings') {
            event(new \Crom\Events\SettingsSaved('general', $global->data()));
        }
        if ($this->handle === 'seo') {
            event(new \Crom\Events\SettingsSaved('seo', $global->data()));
        }

        $this->dispatch('crom-saved');
        $this->toast(__('Saved.'));
    }

    public function render(): View
    {
        return view('crom::cp.livewire.global-editor', [
            'global' => $this->global(),
            'blueprint' => $this->blueprint(),
            'backUrl' => $this->backUrl,
            'backLabel' => $this->backLabel,
        ]);
    }

    protected function blueprint(): Blueprint
    {
        return $this->global()->blueprint();
    }

    private function global(): GlobalSet
    {
        return app(GlobalRepository::class)->find($this->handle) ?? abort(404);
    }
}
