<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Blueprints\BlueprintRepository;
use Crom\Content\GlobalSet;
use Crom\Contracts\GlobalRepository;
use Crom\Cp\Concerns\AuthorizesPermission;
use Crom\Stores\File\FileGlobalRepository;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Lists, creates and deletes global sets; hosts the Livewire global editor.
 */
class GlobalsController
{
    use AuthorizesPermission;

    public function __construct(
        private readonly GlobalRepository $globals,
        private readonly BlueprintRepository $blueprints,
    ) {}

    public function index(): View
    {
        $this->authorize('globals');

        return view('crom::cp.globals.index', ['globals' => $this->globals->all()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('globals');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'handle' => ['nullable', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_]*$/'],
        ]);
        $handle = ($data['handle'] ?? null) ?: Str::snake(Str::slug($data['title'], '_'));

        if (! preg_match('/^[a-z][a-z0-9_]*$/', $handle) || $this->globals->find($handle)) {
            return back()->withErrors(['handle' => __('A global set with this handle already exists, or the handle is invalid.')])->withInput();
        }

        GlobalSet::make($handle)->setTitle($data['title'])->save();

        return redirect()->route('crom.blueprints.edit', ['globals', $handle, $handle])
            ->with('crom.status', __('Global set created. Add the fields you need, then edit its values.'));
    }

    public function edit(string $global): View
    {
        $this->authorize('globals');

        return view('crom::cp.globals.edit', ['global' => $this->globals->find($global) ?? abort(404)]);
    }

    public function destroy(string $global): RedirectResponse
    {
        $this->authorize('globals');
        $model = $this->globals->find($global) ?? abort(404);

        if (isset(FileGlobalRepository::BUILT_IN[$model->handle()])) {
            return back()->withErrors(['user' => __('The :handle global is built in and cannot be deleted.', ['handle' => $model->handle()])]);
        }

        $this->globals->delete($model);
        $this->blueprints->remove('globals/'.$model->blueprintHandle());

        return redirect()->route('crom.globals.index')->with('crom.status', __('Global set deleted.'));
    }
}
