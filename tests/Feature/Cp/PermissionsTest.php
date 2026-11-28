<?php

use Crom\Auth\Permissions;
use Crom\Content\Group;
use Crom\Content\User;
use Crom\Contracts\GroupRepository;
use Crom\Contracts\UserRepository;

beforeEach(function () {
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{parent_uri}/{slug}', 'structured' => true]);
    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true]);
});

function makeEditorsGroup(array $extra = []): Group
{
    $permissions = array_values(array_unique([
        'cp',
        'collections.blog.view',
        'collections.blog.create',
        'collections.blog.edit',
        'collections.blog.publish',
        ...$extra,
    ]));

    $existing = app(GroupRepository::class)->find('editors');

    if ($existing) {
        return $existing->setPermissions(array_values(array_unique([...$existing->permissions(), ...$permissions])))->save();
    }

    return Group::make('editors', 'Editors', $permissions)->save();
}

function makeEditor(string $email = 'editor@example.com'): User
{
    makeEditorsGroup();

    return User::make()
        ->setName('Ed Editor')
        ->setEmail($email)
        ->setPassword('secret-password')
        ->setSuper(false)
        ->setGroups(['editors'])
        ->save();
}

it('matches broader permissions to children', function () {
    expect(Permissions::allows(['collections'], 'collections.blog.edit'))->toBeTrue()
        ->and(Permissions::allows(['collections.blog'], 'collections.blog.edit'))->toBeTrue()
        ->and(Permissions::allows(['collections.blog.edit'], 'collections.blog.edit'))->toBeTrue()
        ->and(Permissions::allows(['collections.blog.view'], 'collections.blog.edit'))->toBeFalse()
        ->and(Permissions::allows(['globals'], 'collections.blog.view'))->toBeFalse();
});

it('stores groups as YAML and resolves them on users with both drivers', function (string $driver) {
    useDriver($driver);
    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true]);
    makeEditorsGroup(['globals']);

    $user = makeEditor();

    expect(app(GroupRepository::class)->find('editors')?->permissions())->toContain('cp', 'globals')
        ->and($user->can('cp'))->toBeTrue()
        ->and($user->can('collections.blog.edit'))->toBeTrue()
        ->and($user->can('collections.pages.view'))->toBeFalse()
        ->and($user->can('utilities'))->toBeFalse()
        ->and(makeUser()->can('utilities'))->toBeTrue();

    $fresh = app(UserRepository::class)->findByEmail('editor@example.com');
    expect($fresh?->groups())->toBe(['editors'])
        ->and($fresh->can('collections.blog.publish'))->toBeTrue();
})->with('drivers');

it('lets editors into the CP and blocks areas they cannot use', function () {
    $editor = makeEditor();
    $this->actingAs($editor, 'crom');

    $this->get(route('crom.dashboard'))->assertOk();
    $this->get(route('crom.collections.show', 'blog'))->assertOk();
    $this->get(route('crom.entries.create', 'blog'))->assertOk();
    $this->get(route('crom.collections.show', 'pages'))->assertForbidden();
    $this->get(route('crom.utilities.index'))->assertForbidden();
    $this->get(route('crom.users.index'))->assertForbidden();
    $this->get(route('crom.groups.index'))->assertForbidden();
});

it('still refuses users without the cp permission', function () {
    $user = User::make()->setName('Nobody')->setEmail('nobody@example.com')->setPassword('secret-password')->setSuper(false)->save();

    $this->actingAs($user, 'crom')->get(route('crom.dashboard'))->assertForbidden();
});

it('manages groups in the control panel', function () {
    loginToCp();

    $this->get(route('crom.groups.index'))->assertOk();
    $this->get(route('crom.permissions.index'))->assertOk()->assertSee('collections');

    $this->post(route('crom.groups.store'), [
        'title' => 'Writers',
        'handle' => 'writers',
        'permissions' => ['cp', 'collections.blog.view', 'collections.blog.edit'],
    ])->assertRedirect(route('crom.groups.edit', 'writers'));

    expect(app(GroupRepository::class)->find('writers')?->title())->toBe('Writers');

    $this->put(route('crom.groups.update', 'writers'), [
        'title' => 'Blog writers',
        'permissions' => ['cp', 'collections.blog.view'],
    ])->assertRedirect(route('crom.groups.edit', 'writers'));

    expect(app(GroupRepository::class)->find('writers')?->permissions())->toBe(['cp', 'collections.blog.view']);

    $this->delete(route('crom.groups.destroy', 'writers'))->assertRedirect(route('crom.groups.index'));
    expect(app(GroupRepository::class)->find('writers'))->toBeNull();
});

it('assigns groups when creating a user', function () {
    loginToCp();
    makeEditorsGroup();

    $this->post(route('crom.users.store'), [
        'name' => 'Pat',
        'email' => 'pat@example.com',
        'password' => 'secret-password',
        'password_confirmation' => 'secret-password',
        'super' => '0',
        'groups' => ['editors'],
    ])->assertRedirect(route('crom.users.index'));

    $pat = app(UserRepository::class)->findByEmail('pat@example.com');
    expect($pat?->isSuper())->toBeFalse()
        ->and($pat->groups())->toBe(['editors'])
        ->and($pat->can('collections.blog.edit'))->toBeTrue();
});

it('hides unavailable sidebar sections from editors', function () {
    $html = $this->actingAs(makeEditor(), 'crom')->get(route('crom.dashboard'))->assertOk()->getContent();

    expect($html)->toContain(__('Collections'))
        ->and($html)->not->toContain('href="'.route('crom.utilities.index').'"')
        ->and($html)->not->toContain('href="'.route('crom.users.index').'"')
        ->and($html)->not->toContain('href="'.route('crom.groups.index').'"');
});

it('creates the editors group on install', function () {
    $this->artisan('crom:install', [
        '--name' => 'Ada',
        '--email' => 'ada@example.com',
        '--password' => 'secret-password',
        '--keep-welcome' => true,
        '--no-theme' => true,
        '--no-interaction' => true,
    ])->assertSuccessful();

    expect(app(GroupRepository::class)->find('editors')?->permissions())->toContain('cp', 'collections');
});
