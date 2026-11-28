<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Auth\Permissions;
use Crom\Content\Group;
use Crom\Contracts\GroupRepository;
use Crom\Contracts\UserRepository;
use Crom\Cp\Concerns\AuthorizesPermission;
use Crom\Support\Files;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * CRUD for permission groups.
 */
class GroupsController
{
    use AuthorizesPermission;

    public function __construct(private readonly GroupRepository $groups) {}

    public function index(): View
    {
        $this->authorize('groups');

        return view('crom::cp.groups.index', ['groups' => $this->groups->all()]);
    }

    public function create(): View
    {
        $this->authorize('groups');

        return view('crom::cp.groups.form', [
            'group' => null,
            'catalog' => Permissions::catalog(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('groups');
        $data = $this->validated($request, null);

        Group::make($data['handle'], $data['title'], $data['permissions'])->save();

        return redirect()->route('crom.groups.edit', $data['handle'])->with('crom.status', __('Group created.'));
    }

    public function edit(string $group): View
    {
        $this->authorize('groups');

        return view('crom::cp.groups.form', [
            'group' => $this->find($group),
            'catalog' => Permissions::catalog(),
        ]);
    }

    public function update(Request $request, string $group): RedirectResponse
    {
        $this->authorize('groups');
        $model = $this->find($group);
        $data = $this->validated($request, $model);

        $model->setTitle($data['title'])->setPermissions($data['permissions'])->save();

        return redirect()->route('crom.groups.edit', $model->handle())->with('crom.status', __('Group saved.'));
    }

    public function destroy(string $group): RedirectResponse
    {
        $this->authorize('groups');
        $model = $this->find($group);

        $assigned = app(UserRepository::class)->all()->filter(
            fn ($user) => in_array($model->handle(), $user->groups(), true),
        );

        if ($assigned->isNotEmpty()) {
            return back()->withErrors([
                'group' => __('This group is assigned to :count user(s). Remove it from them first.', ['count' => $assigned->count()]),
            ]);
        }

        $this->groups->delete($model);

        return redirect()->route('crom.groups.index')->with('crom.status', __('Group deleted.'));
    }

    private function find(string $handle): Group
    {
        return $this->groups->find($handle) ?? abort(404);
    }

    /**
     * @return array{handle: string, title: string, permissions: array<int, string>}
     */
    private function validated(Request $request, ?Group $group): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'handle' => [$group ? 'nullable' : 'required', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_-]*$/'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'max:100'],
        ]);

        $handle = $group?->handle() ?? Str::slug((string) ($data['handle'] ?: $data['title']), '_');

        try {
            Files::safeHandle($handle);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['handle' => __('Use letters, numbers, dashes and underscores.')]);
        }

        if (! $group && $this->groups->find($handle)) {
            throw ValidationException::withMessages(['handle' => __('A group with this handle already exists.')]);
        }

        $allowed = Permissions::knownKeys();
        $permissions = array_values(array_intersect($allowed, array_map('strval', $data['permissions'] ?? [])));

        return [
            'handle' => $handle,
            'title' => $data['title'],
            'permissions' => $permissions,
        ];
    }
}
