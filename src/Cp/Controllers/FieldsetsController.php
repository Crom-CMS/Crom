<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Blueprints\BlueprintRepository;
use Crom\Blueprints\BlueprintSchema;
use Crom\Cp\Concerns\AuthorizesPermission;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Lists and edits fieldsets: reusable groups of fields that blueprints link to.
 */
class FieldsetsController
{
    use AuthorizesPermission;

    public function __construct(
        private readonly BlueprintRepository $blueprints,
        private readonly BlueprintSchema $schema,
    ) {}

    public function index(): View
    {
        $this->authorize('fieldsets');
        $fieldsets = array_map(function (string $handle) {
            $contents = (array) $this->blueprints->rawFieldset($handle);

            return [
                'handle' => $handle,
                'title' => (string) ($contents['title'] ?? Str::headline($handle)),
                'fields' => count((array) ($contents['fields'] ?? [])),
                'usages' => count($this->blueprints->fieldsetUsages($handle)),
                'url' => route('crom.fieldsets.edit', $handle),
            ];
        }, $this->blueprints->fieldsetHandles());

        return view('crom::cp.fieldsets.index', ['fieldsets' => $fieldsets]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('fieldsets');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'handle' => ['nullable', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_]*$/'],
        ]);

        $handle = ($data['handle'] ?? null) ?: Str::snake(Str::slug($data['title'], '_'));

        if (! preg_match('/^[a-z][a-z0-9_]*$/', $handle) || $this->blueprints->rawFieldset($handle) !== null) {
            return back()->withErrors(['handle' => __('A fieldset with this handle already exists, or the handle is invalid.')])->withInput();
        }

        $this->blueprints->writeFieldset($handle, ['title' => $data['title'], 'fields' => []]);

        return redirect()->route('crom.fieldsets.edit', $handle)->with('crom.status', __('Fieldset created.'));
    }

    public function edit(string $fieldset): View
    {
        $this->authorize('fieldsets');
        $contents = $this->find($fieldset);

        return view('crom::cp.fieldsets.edit', [
            'handle' => $fieldset,
            'title' => (string) ($contents['title'] ?? Str::headline($fieldset)),
            'state' => $this->schema->toEditor($contents, false),
            'fieldtypes' => $this->schema->fieldtypes(),
            'fieldsets' => array_values(array_diff($this->blueprints->fieldsetHandles(), [$fieldset])),
            'saveUrl' => route('crom.fieldsets.update', $fieldset),
            'usages' => $this->blueprints->fieldsetUsages($fieldset),
        ]);
    }

    public function update(Request $request, string $fieldset): JsonResponse
    {
        $this->authorize('fieldsets');
        $contents = $this->find($fieldset);

        $updated = $this->schema->fromEditor(
            (array) $request->input('blueprint', []),
            $contents,
            false,
            $this->blueprints->fieldsetHandles(),
            $fieldset,
        );

        $this->blueprints->writeFieldset($fieldset, $updated);
        app(\Crom\Git\GitManager::class)->queue(new \Crom\Git\PendingChange(
            'Updated',
            'fieldset',
            $fieldset,
            auth('crom')->user()?->name() ?: 'system',
        ));

        return response()->json([
            'message' => __('Fieldset saved.'),
            'blueprint' => $this->schema->toEditor((array) $this->blueprints->rawFieldset($fieldset), false),
        ]);
    }

    public function destroy(string $fieldset): RedirectResponse
    {
        $this->authorize('fieldsets');
        $this->find($fieldset);

        if ($usages = $this->blueprints->fieldsetUsages($fieldset)) {
            return back()->withErrors(['user' => __('This fieldset is used by :list. Remove it from there first.', ['list' => implode(', ', $usages)])]);
        }

        $this->blueprints->removeFieldset($fieldset);

        return redirect()->route('crom.fieldsets.index')->with('crom.status', __('Fieldset deleted.'));
    }

    private function find(string $handle): array
    {
        abort_unless((bool) preg_match('/^[A-Za-z0-9_-]+$/', $handle), 404);

        return $this->blueprints->rawFieldset($handle) ?? abort(404);
    }
}
