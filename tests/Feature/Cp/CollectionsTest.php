<?php

use Crom\Content\Group;
use Crom\Content\User;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryRepository;
use Crom\Cp\Livewire\EntryEditor;
use Crom\Cp\Livewire\EntryList;
use Crom\Seo\RedirectRepository;
use Livewire\Livewire;

it('creates a collection named pages as the site page tree', function (string $driver) {
    useDriver($driver, true);
    loginToCp();

    $this->post(route('crom.collections.store'), [
        'title' => 'Pages',
    ])->assertRedirect(route('crom.collections.show', 'pages'));

    $pages = app(CollectionRepository::class)->find('pages');

    expect($pages)->not->toBeNull()
        ->and($pages->structured())->toBeTrue()
        ->and($pages->expectsRoot())->toBeTrue()
        ->and($pages->route())->toBe('/{parent_uri}/{slug}');

    $this->get(route('crom.collections.index'))
        ->assertOk()
        ->assertSee(__('Site pages'))
        ->assertSee(__('New collection'));
})->with('drivers');

it('creates an ordinary collection without turning it into pages', function (string $driver) {
    useDriver($driver, true);
    loginToCp();

    $this->post(route('crom.collections.store'), [
        'title' => 'Blog',
        'handle' => 'blog',
        'route' => 'blog/{slug}',
    ])->assertRedirect(route('crom.collections.show', 'blog'));

    $blog = app(CollectionRepository::class)->find('blog');

    expect($blog->structured())->toBeFalse()
        ->and($blog->expectsRoot())->toBeFalse()
        ->and($blog->route())->toBe('/blog/{slug}');
})->with('drivers');

it('refuses a duplicate handle and a user who cannot configure collections', function (string $driver) {
    useDriver($driver, true);
    loginToCp();
    makeCollection('blog', ['title' => 'Blog']);

    $this->post(route('crom.collections.store'), ['title' => 'Blog', 'handle' => 'blog'])
        ->assertSessionHasErrors('handle');

    Group::make('staff', 'Staff', ['cp'])->save();
    $user = User::make()->setName('Ed')->setEmail('ed@example.com')->setPassword('secret-password')->setSuper(false)->setGroups(['staff'])->save();
    $this->actingAs($user, 'crom');

    $this->post(route('crom.collections.store'), ['title' => 'News'])->assertForbidden();
})->with('drivers');

it('deletes a collection and its entries, then a new pages collection is the site again', function (string $driver) {
    useDriver($driver, true);
    loginToCp();
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{parent_uri}/{slug}', 'structured' => true, 'root' => true]);
    $home = makeEntry('pages', ['title' => 'Home'], ['status' => 'published', 'slug' => 'home']);

    $this->delete(route('crom.collections.destroy', 'pages'))
        ->assertRedirect(route('crom.collections.index'));

    expect(app(CollectionRepository::class)->find('pages'))->toBeNull()
        ->and(app(EntryRepository::class)->find((string) $home->id()))->toBeNull()
        ->and(is_file(contentPath('collections/pages.yaml')))->toBeFalse();

    $this->post(route('crom.collections.store'), ['title' => 'Site pages', 'handle' => 'pages'])
        ->assertRedirect(route('crom.collections.show', 'pages'));

    $pages = app(CollectionRepository::class)->find('pages');

    expect($pages->title())->toBe('Site pages')
        ->and($pages->structured())->toBeTrue()
        ->and($pages->expectsRoot())->toBeTrue()
        ->and($pages->route())->toBe('/{parent_uri}/{slug}');
})->with('drivers');

it('keeps pages structured when settings are saved', function (string $driver) {
    useDriver($driver, true);
    loginToCp();
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{slug}']);

    $this->put(route('crom.collections.update', 'pages'), [
        'title' => 'Pages',
        'route' => '',
        'template' => 'default',
    ])->assertRedirect(route('crom.collections.show', 'pages'));

    $pages = app(CollectionRepository::class)->find('pages');

    expect($pages->structured())->toBeTrue()
        ->and($pages->expectsRoot())->toBeTrue()
        ->and($pages->route())->toBe('/{parent_uri}/{slug}')
        ->and($pages->template())->toBe('default');
})->with('drivers');

it('serves the chosen page at / and keeps its children at the root', function (string $driver) {
    useDriver($driver, true);
    loginToCp();
    writeView('layout.blade.php', '<html><body>{{ $template_content }}</body></html>');
    writeView('default.blade.php', '<h1>{{ $title }}</h1>');
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{parent_uri}/{slug}', 'structured' => true]);
    $home = makeEntry('pages', ['title' => 'Welcome'], ['status' => 'published', 'slug' => 'home']);
    $about = makeEntry('pages', ['title' => 'About'], ['status' => 'published', 'slug' => 'about']);
    $team = makeEntry('pages', ['title' => 'Team'], ['status' => 'published', 'slug' => 'team', 'parent' => $about->id()]);

    expect($home->uri())->toBe('/')
        ->and($team->uri())->toBe('/about/team');

    $this->post(route('crom.collections.home', 'pages'), ['entry' => $about->id()])
        ->assertRedirect()
        ->assertSessionHas('crom.status');

    $entries = app(EntryRepository::class);
    $home = $entries->find((string) $home->id());
    $about = $entries->find((string) $about->id());
    $team = $entries->find((string) $team->id());

    expect($about->uri())->toBe('/')
        ->and($about->parent())->toBeNull()
        ->and($home->uri())->toBe('/home')
        ->and($team->uri())->toBe('/team')
        ->and(app(RedirectRepository::class)->find('/about')?->to)->toBe('/');

    $this->get('/')->assertOk()->assertSee('About');
    $this->get('/home')->assertOk()->assertSee('Welcome');
    $this->get('/team')->assertOk()->assertSee('Team');
})->with('drivers');

it('sets the homepage from the entry list and editor', function (string $driver) {
    useDriver($driver, true);
    loginToCp();
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{parent_uri}/{slug}', 'structured' => true]);
    makeEntry('pages', ['title' => 'Welcome'], ['status' => 'published', 'slug' => 'home']);
    $about = makeEntry('pages', ['title' => 'About'], ['status' => 'published', 'slug' => 'about']);

    Livewire::test(EntryList::class, ['collection' => 'pages'])
        ->assertSee(__('Set as homepage'))
        ->call('setHomepage', $about->id());

    expect(app(EntryRepository::class)->find((string) $about->id())?->uri())->toBe('/');

    $contact = makeEntry('pages', ['title' => 'Contact'], ['status' => 'published', 'slug' => 'contact']);

    Livewire::test(EntryEditor::class, ['collection' => 'pages', 'entryId' => $contact->id()])
        ->call('setHomepage');

    expect(app(EntryRepository::class)->find((string) $contact->id())?->uri())->toBe('/')
        ->and(app(EntryRepository::class)->find((string) $about->id())?->uri())->toBe('/about');
})->with('drivers');

it('lets the home slug take / again after the chosen homepage is deleted', function (string $driver) {
    useDriver($driver, true);
    loginToCp();
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{parent_uri}/{slug}', 'structured' => true, 'root' => true]);
    $home = makeEntry('pages', ['title' => 'Welcome'], ['status' => 'published', 'slug' => 'home']);
    $about = makeEntry('pages', ['title' => 'About'], ['status' => 'published', 'slug' => 'about']);

    $this->post(route('crom.collections.home', 'pages'), ['entry' => $about->id()])->assertRedirect();
    $about->delete();

    expect(app(EntryRepository::class)->find((string) $home->id())?->uri())->toBe('/')
        ->and(app(CollectionRepository::class)->find('pages')?->homeEntryId('default'))->toBeNull();
})->with('drivers');

it('refuses to set a homepage on a collection that has none', function (string $driver) {
    useDriver($driver, true);
    loginToCp();
    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true]);
    $post = makeEntry('blog', ['title' => 'Hello'], ['status' => 'published', 'slug' => 'hello']);

    $this->post(route('crom.collections.home', 'blog'), ['entry' => $post->id()])->assertNotFound();
})->with('drivers');
