<?php

use Crom\Facades\Crom;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->user = loginToCp();
});

it('uploads, browses, describes and deletes assets', function () {
    $this->post(route('crom.assets.upload'), [
        'folder' => '',
        'files' => [UploadedFile::fake()->image('Hero Image.jpg', 40, 30), UploadedFile::fake()->create('guide.pdf', 10)],
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonCount(2, 'assets')
        ->assertJsonPath('assets.0.path', 'hero-image.jpg')
        ->assertJsonPath('assets.0.width', 40);

    Storage::disk('public')->assertExists('assets/hero-image.jpg');

    $this->getJson(route('crom.assets.browse'))->assertOk()->assertJsonCount(2, 'assets');

    $this->patchJson(route('crom.assets.meta'), ['path' => 'hero-image.jpg', 'alt' => 'A hero'])
        ->assertOk()->assertJsonPath('asset.alt', 'A hero');
    expect(Crom::asset('hero-image.jpg')->get('alt'))->toBe('A hero');

    $this->deleteJson(route('crom.assets.destroy'), ['path' => 'hero-image.jpg'])->assertOk();
    Storage::disk('public')->assertMissing('assets/hero-image.jpg');
});

it('rejects disallowed file types', function () {
    $this->postJson(route('crom.assets.upload'), ['files' => [UploadedFile::fake()->create('evil.php', 1)]])
        ->assertUnprocessable();
    $this->postJson(route('crom.assets.upload'), ['files' => [UploadedFile::fake()->create('logo.svg', 1)]])
        ->assertUnprocessable();
});

it('manages folders and blocks path traversal', function () {
    $this->postJson(route('crom.assets.folders.store'), ['parent' => '', 'name' => 'Photos'])->assertOk();
    $this->postJson(route('crom.assets.upload'), ['folder' => 'photos', 'files' => [UploadedFile::fake()->image('a.png')]])->assertOk();

    $this->getJson(route('crom.assets.browse'))->assertJsonPath('folders.0.path', 'photos');
    $this->getJson(route('crom.assets.browse', ['folder' => 'photos']))->assertJsonPath('assets.0.path', 'photos/a.png');

    $this->getJson(route('crom.assets.browse', ['folder' => '../']))->assertUnprocessable();
    $this->postJson(route('crom.assets.folders.store'), ['parent' => '..', 'name' => 'x'])->assertUnprocessable();
    $this->deleteJson(route('crom.assets.destroy'), ['path' => '../../.env'])->assertNotFound();
});

it('creates, updates and deletes users', function (string $driver) {
    useDriver($driver);
    $me = loginToCp(makeUser('me@example.com'));

    $this->post(route('crom.users.store'), [
        'name' => 'Grace', 'email' => 'grace@example.com', 'password' => 'long-password', 'password_confirmation' => 'long-password', 'super' => '1',
    ])->assertRedirect(route('crom.users.index'));

    $grace = Crom::users()->findByEmail('grace@example.com');
    expect($grace)->not->toBeNull()->and($grace->isSuper())->toBeTrue();

    $this->put(route('crom.users.update', $grace->id()), ['name' => 'Grace H', 'email' => 'grace@example.com', 'super' => '1'])
        ->assertRedirect(route('crom.users.index'));
    expect(Crom::users()->find($grace->id())->name())->toBe('Grace H');

    $this->delete(route('crom.users.destroy', $grace->id()))->assertRedirect(route('crom.users.index'));
    expect(Crom::users()->find($grace->id()))->toBeNull();

    $this->delete(route('crom.users.destroy', $me->id()))->assertSessionHasErrors('user');
    expect(Crom::users()->find($me->id()))->not->toBeNull();
})->with('drivers');

it('rejects duplicate user emails', function () {
    $this->from(route('crom.users.create'))->post(route('crom.users.store'), [
        'name' => 'Dup', 'email' => $this->user->email(), 'password' => 'long-password', 'password_confirmation' => 'long-password', 'super' => '1',
    ])->assertSessionHasErrors('email');

    expect(Crom::users()->count())->toBe(1);
});

it('puts every CP route behind the web group and an auth middleware', function () {
    $public = ['crom.frontend', 'crom.sitemap', 'crom.sitemap.page', 'crom.robots', 'crom.forms.submit', 'crom.image', 'crom.og.entry', 'crom.og.term', 'crom.og.resource', 'crom.nocache', 'crom.manifest', 'crom.dist', 'crom.addon.asset', 'crom.login', 'crom.login.attempt', 'crom.password.request', 'crom.password.email', 'crom.password.reset', 'crom.password.update'];

    collect(app('router')->getRoutes()->getRoutes())
        ->filter(function ($route) {
            $name = (string) $route->getName();

            // REST / GraphQL routes use token auth, not the CP web/session stack.
            return str_starts_with($name, 'crom.')
                && ! str_starts_with($name, 'crom.api.')
                && ! str_starts_with($name, 'crom.graphql');
        })
        ->each(function ($route) use ($public) {
            $middleware = $route->gatherMiddleware();
            expect($middleware)->toContain('web');

            if (! in_array($route->getName(), $public, true)) {
                expect($middleware)->toContain('crom.auth');
            }
        });
});
