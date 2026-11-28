<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Auth\Permissions;
use Crom\Content\User;
use Crom\Contracts\GroupRepository;
use Crom\Contracts\UserRepository;
use Crom\Cp\Concerns\AuthorizesPermission;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * CRUD for control panel users (super admins and permissioned users).
 */
class UsersController
{
    use AuthorizesPermission;

    public function __construct(
        private readonly UserRepository $users,
        private readonly GroupRepository $groups,
    ) {}

    public function index(): View
    {
        $this->authorize('users');

        return view('crom::cp.users.index', ['users' => $this->users->all()]);
    }

    public function create(): View
    {
        $this->authorize('users');

        return view('crom::cp.users.form', [
            'user' => null,
            'groups' => $this->groups->all(),
            'catalog' => Permissions::catalog(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('users');
        $data = $this->validated($request, null);

        User::make()
            ->setName($data['name'])
            ->setEmail($data['email'])
            ->setPassword($data['password'])
            ->setSuper($data['super'])
            ->setGroups($data['groups'])
            ->setPermissions($data['permissions'])
            ->save();

        return redirect()->route('crom.users.index')->with('crom.status', __('User created.'));
    }

    public function edit(string $user): View
    {
        $this->authorize('users');

        return view('crom::cp.users.form', [
            'user' => $this->find($user),
            'groups' => $this->groups->all(),
            'catalog' => Permissions::catalog(),
        ]);
    }

    public function update(Request $request, string $user): RedirectResponse
    {
        $this->authorize('users');
        $model = $this->find($user);
        $data = $this->validated($request, $model);

        $model->setName($data['name'])->setEmail($data['email'])
            ->setSuper($data['super'])
            ->setGroups($data['groups'])
            ->setPermissions($data['permissions']);

        if (! empty($data['password'])) {
            $model->setPassword($data['password']);
        }

        $this->users->save($model);

        return redirect()->route('crom.users.index')->with('crom.status', __('User updated.'));
    }

    public function destroy(string $user): RedirectResponse
    {
        $this->authorize('users');
        $model = $this->find($user);

        if ($model->id() === Auth::guard('crom')->id()) {
            return back()->withErrors(['user' => __('You cannot delete your own account.')]);
        }

        $this->users->delete($model);

        return redirect()->route('crom.users.index')->with('crom.status', __('User deleted.'));
    }

    private function find(string $id): User
    {
        return $this->users->find($id) ?? abort(404);
    }

    private function validated(Request $request, ?User $user): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => [$user ? 'nullable' : 'required', 'confirmed', Password::min(8)],
            'super' => ['sometimes', 'boolean'],
            'groups' => ['nullable', 'array'],
            'groups.*' => ['string', 'max:60'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'max:100'],
        ]);

        $existing = $this->users->findByEmail($data['email']);

        if ($existing && $existing->id() !== $user?->id()) {
            throw ValidationException::withMessages(['email' => __('A user with this email already exists.')]);
        }

        $actor = Auth::guard('crom')->user();
        $super = (bool) ($data['super'] ?? false);

        if ($super && (! $actor instanceof User || ! $actor->isSuper())) {
            throw ValidationException::withMessages(['super' => __('Only super admins can grant super admin.')]);
        }

        if ($user?->isSuper() && ! $super && $user->id() === $actor?->id()) {
            throw ValidationException::withMessages(['super' => __('You cannot remove your own super admin status.')]);
        }

        $groupHandles = $this->groups->all()->map->handle()->all();
        $groups = array_values(array_intersect($groupHandles, array_map('strval', $data['groups'] ?? [])));
        $permissions = array_values(array_intersect(Permissions::knownKeys(), array_map('strval', $data['permissions'] ?? [])));

        if (! $super) {
            $probe = User::make()->setSuper(false)->setGroups($groups)->setPermissions($permissions);

            if (! $probe->can('cp')) {
                throw ValidationException::withMessages([
                    'groups' => __('Give this user the “cp” permission (directly or via a group) or make them a super admin.'),
                ]);
            }
        }

        return [
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'] ?? null,
            'super' => $super,
            'groups' => $groups,
            'permissions' => $permissions,
        ];
    }
}
