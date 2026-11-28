<?php

use Crom\Content\GlobalSet;
use Crom\Cp\Livewire\GlobalEditor;
use Crom\Facades\Crom;
use Livewire\Livewire;

beforeEach(function () {
    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true]);
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{parent_uri}/{slug}', 'structured' => true]);
    loginToCp();
});

it('renders every control panel page', function (string $driver) {
    useDriver($driver);
    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true]);
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{parent_uri}/{slug}', 'structured' => true]);
    $post = makeEntry('blog', ['title' => 'Hello world'], ['status' => 'published']);
    $page = makeEntry('pages', ['title' => 'About us']);
    GlobalSet::make('settings')->setTitle('Settings')->save();
    GlobalSet::make('seo')->setTitle('SEO')->save();

    $this->get(route('crom.dashboard'))->assertOk()->assertSee('Hello world')->assertSee('About us');
    $this->get(route('crom.collections.index'))->assertOk()->assertSee('Blog')->assertSee('Pages');
    $this->get(route('crom.collections.show', 'blog'))->assertOk()->assertSeeLivewire('crom-entry-list');
    $this->get(route('crom.collections.show', 'pages'))->assertOk()->assertSee('cromTree', false)->assertSee('About us');
    $this->get(route('crom.collections.show', ['pages', 'view' => 'list']))->assertOk()->assertSeeLivewire('crom-entry-list');
    $this->get(route('crom.entries.create', 'blog'))->assertOk()->assertSeeLivewire('crom-entry-editor');
    $this->get(route('crom.entries.edit', ['blog', $post->id()]))->assertOk()->assertSee('Hello world');
    $this->get(route('crom.entries.edit', ['pages', $page->id()]))->assertOk()->assertSee('About us');
    $this->get(route('crom.globals.index'))->assertOk()->assertSee('SEO')->assertSee('Settings');
    $this->get(route('crom.globals.edit', 'seo'))->assertOk()->assertSeeLivewire('crom-global-editor');
    $this->get(route('crom.globals.edit', 'settings'))->assertOk()->assertSeeLivewire('crom-global-editor');
    $this->get(route('crom.settings.show', 'seo'))->assertRedirect(route('crom.globals.edit', 'seo'));
    $this->get(route('crom.settings.show', 'general'))->assertRedirect(route('crom.globals.edit', 'settings'));
    $this->get(route('crom.settings.index'))->assertRedirect();
    $this->get(route('crom.assets.index'))->assertOk()->assertSee('cromAssetBrowser', false);
    $this->get(route('crom.users.index'))->assertOk()->assertSee('admin@example.com');
})->with('drivers');

it('includes the site name and a link to the site', function () {
    config(['crom.site.name' => 'Moonbase']);

    $this->get(route('crom.dashboard'))->assertSee('Moonbase')->assertSee(__('View site'));
});

it('returns 404 for unknown collections, entries and globals', function () {
    $this->get(route('crom.collections.show', 'nope'))->assertNotFound();
    $this->get(route('crom.entries.edit', ['blog', '01HNOTREAL']))->assertNotFound();
    $this->get(route('crom.globals.edit', 'nope'))->assertNotFound();
});

it('does not open an entry under the wrong collection', function () {
    $post = makeEntry('blog', ['title' => 'Hello']);

    $this->get(route('crom.entries.edit', ['pages', $post->id()]))->assertNotFound();
});

it('searches entries for the entries fieldtype', function () {
    makeEntry('blog', ['title' => 'Apples']);
    makeEntry('blog', ['title' => 'Bananas']);
    makeEntry('pages', ['title' => 'Apple pages']);

    $this->getJson(route('crom.entries.search', ['q' => 'appl', 'collections' => ['blog']]))
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.title', 'Apples');
});

it('serves the built CP assets when they are not published', function () {
    $this->get(route('crom.dist', 'crom.css'))->assertOk()->assertHeader('Content-Type', 'text/css; charset=UTF-8');
    $this->get(route('crom.dist', 'crom.js'))->assertOk();
    $this->get('/crom/_dist/other.txt')->assertNotFound();
});

it('saves a global set', function () {
    GlobalSet::make('settings')->setTitle('Settings')->save();

    Livewire::test(GlobalEditor::class, ['handle' => 'settings'])
        ->set('values.content', 'Hello *there*')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('crom-saved');

    expect(Crom::global('settings')->get('content'))->toBe('Hello *there*');
});

it('creates and deletes global sets in the control panel', function () {
    $this->get(route('crom.globals.index'))->assertOk()->assertSee(__('New global'));

    $this->post(route('crom.globals.store'), ['title' => 'Brand kit'])
        ->assertRedirect(route('crom.blueprints.edit', ['globals', 'brand_kit', 'brand_kit']));

    expect(Crom::global('brand_kit'))->not->toBeNull()
        ->and(Crom::global('brand_kit')->title())->toBe('Brand kit');

    $this->post(route('crom.globals.store'), ['title' => 'Again', 'handle' => 'brand_kit'])
        ->assertSessionHasErrors('handle');

    $this->post(route('crom.globals.store'), ['title' => 'SEO copy', 'handle' => 'seo'])
        ->assertSessionHasErrors('handle');

    $this->get(route('crom.globals.edit', 'brand_kit'))
        ->assertOk()
        ->assertSee(__('This global set has no fields yet.'))
        ->assertSee(__('Add fields'));

    $this->delete(route('crom.globals.destroy', 'brand_kit'))
        ->assertRedirect(route('crom.globals.index'));

    expect(Crom::global('brand_kit'))->toBeNull();

    GlobalSet::make('seo')->setTitle('SEO')->save();
    $this->delete(route('crom.globals.destroy', 'seo'))->assertSessionHasErrors('user');
    expect(Crom::global('seo'))->not->toBeNull();
});

it('rejects Livewire actions from guests', function () {
    auth('crom')->logout();

    Livewire::test(GlobalEditor::class, ['handle' => 'seo'])->assertForbidden();
});
