<?php

declare(strict_types=1);

namespace Crom\Cp\Livewire;

use Crom\Blueprints\Blueprint;
use Crom\Cp\Livewire\Concerns\HasBlueprintForm;
use Crom\Resources\Resource;
use Crom\Resources\ResourceManager;
use Crom\Resources\ResourceWriter;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;

/**
 * Creates and edits a custom resource record through its blueprint.
 */
class ResourceEditor extends CpComponent
{
    use HasBlueprintForm;

    #[Locked]
    public string $resource;

    #[Locked]
    public string|int|null $id = null;

    public function mount(string $resource, string|int|null $id = null): void
    {
        $this->resource = $resource;
        $this->id = $id;
        if ($id === null) {
            $this->authorizeAbility('resources.'.$resource.'.create');
            abort_if($this->resourceModel()->readOnly(), 403);
        } else {
            $user = \Illuminate\Support\Facades\Auth::guard('crom')->user();
            abort_unless(
                $user && ($user->can('resources.'.$resource.'.edit') || $user->can('resources.'.$resource.'.view')),
                403
            );
        }

        $model = $id !== null ? $this->model() : null;
        $raw = $model ? app(ResourceWriter::class)->extract($this->resourceModel(), $model) : [];
        $this->values = $this->blueprint()->preProcess($raw);
    }

    public function save(): void
    {
        $resource = $this->resourceModel();
        abort_if($resource->readOnly(), 403);

        $ability = $this->id === null ? 'create' : 'edit';
        $this->authorizeAbility('resources.'.$this->resource.'.'.$ability);

        $data = $this->validatedValues();
        $model = $this->id !== null ? $this->model() : $resource->newModel();
        app(ResourceWriter::class)->save($resource, $model, $data);

        if ($this->id === null) {
            session()->flash('crom.status', __('Created.'));
            $this->redirectRoute('crom.resources.edit', [$this->resource, $model->getKey()]);

            return;
        }

        $this->dispatch('crom-saved');
        $this->toast(__('Saved.'));
    }

    public function delete(): void
    {
        $this->authorizeAbility('resources.'.$this->resource.'.delete');
        abort_if($this->resourceModel()->readOnly(), 403);
        abort_if($this->id === null, 404);

        app(ResourceWriter::class)->delete($this->resourceModel(), $this->model());
        session()->flash('crom.status', __('Deleted.'));
        $this->redirectRoute('crom.resources.show', $this->resource);
    }

    public function render(): View
    {
        $resource = $this->resourceModel();
        $blueprint = $this->blueprint();
        $fieldMeta = [];

        if ($resource->readOnly()) {
            foreach ($blueprint->fields() as $field) {
                $fieldMeta[$field->handle()] = [
                    'locked' => true,
                    'badge' => __('Read only'),
                    'help' => __('This resource is read-only.'),
                ];
            }
        }

        return view('crom::cp.livewire.resource-editor', [
            'resourceModel' => $resource,
            'record' => $this->id !== null ? $this->model() : null,
            'blueprint' => $blueprint,
            'fieldMeta' => $fieldMeta,
        ]);
    }

    protected function blueprint(): Blueprint
    {
        return $this->resourceModel()->blueprint();
    }

    private function resourceModel(): Resource
    {
        return app(ResourceManager::class)->find($this->resource) ?? abort(404);
    }

    private function model(): Model
    {
        return $this->resourceModel()->find((string) $this->id) ?? abort(404);
    }
}
