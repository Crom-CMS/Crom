<?php

use Crom\Blueprints\Blueprint;
use Crom\Cp\Livewire\EntryEditor;
use Crom\Cp\Livewire\EntryList;
use Crom\Facades\Crom;
use Livewire\Livewire;

beforeEach(function () {
    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true]);
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{parent_uri}/{slug}', 'structured' => true]);
    loginToCp();
});

it('creates and publishes an entry', function (string $driver) {
    useDriver($driver);
    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true]);

    $component = Livewire::test(EntryEditor::class, ['collection' => 'blog'])
        ->set('values.title', 'My first post')
        ->set('values.content', '# Hi')
        ->set('values.slug', 'my-first-post')
        ->call('publish')
        ->assertHasNoErrors();

    $entry = Crom::entries('blog')->where('slug', 'my-first-post')->first();

    expect($entry)->not->toBeNull()
        ->and($entry->published())->toBeTrue()
        ->and($entry->get('content'))->toBe('# Hi')
        ->and($entry->url())->toBe('/blog/my-first-post');

    $component->assertRedirect(route('crom.entries.edit', ['blog', $entry->id()]));
})->with('drivers');

it('saves drafts, then publishes and unpublishes existing entries', function () {
    $entry = makeEntry('blog', ['title' => 'Draft post'], ['slug' => 'draft-post']);

    $component = Livewire::test(EntryEditor::class, ['collection' => 'blog', 'entryId' => $entry->id()])
        ->set('values.title', 'Renamed')
        ->call('saveDraft')
        ->assertHasNoErrors()
        ->assertDispatched('crom-saved');

    expect(Crom::entry($entry->id())->title())->toBe('Renamed')
        ->and(Crom::entry($entry->id())->published())->toBeFalse();

    $component->call('publish')->assertSet('status', 'published');
    expect(Crom::entry($entry->id())->published())->toBeTrue();

    $component->call('unpublish')->assertSet('status', 'draft');
    expect(Crom::entry($entry->id())->published())->toBeFalse();
});

it('validates required fields inline', function () {
    Livewire::test(EntryEditor::class, ['collection' => 'blog'])
        ->set('values.title', '')
        ->call('publish')
        ->assertHasErrors(['values.title' => 'required']);

    expect(Crom::entries('blog')->count())->toBe(0);
});

it('rejects a slug already used in the collection', function () {
    makeEntry('blog', ['title' => 'Taken'], ['slug' => 'taken']);

    Livewire::test(EntryEditor::class, ['collection' => 'blog'])
        ->set('values.title', 'Another')
        ->set('values.slug', 'taken')
        ->call('saveDraft')
        ->assertHasErrors('values.slug');

    expect(Crom::entries('blog')->count())->toBe(1);
});

it('derives the slug from the title when left empty', function () {
    Livewire::test(EntryEditor::class, ['collection' => 'blog'])
        ->set('values.title', 'Hello There World')
        ->set('values.slug', '')
        ->call('saveDraft');

    expect(Crom::entries('blog')->first()->slug())->toBe('hello-there-world');
});

it('deletes an entry', function () {
    $entry = makeEntry('blog', ['title' => 'Bye']);

    Livewire::test(EntryEditor::class, ['collection' => 'blog', 'entryId' => $entry->id()])
        ->call('delete')
        ->assertRedirect(route('crom.collections.show', 'blog'));

    expect(Crom::entry($entry->id()))->toBeNull();
});

it('sets the parent page of structured entries and builds nested URIs', function () {
    $about = makeEntry('pages', ['title' => 'About'], ['slug' => 'about']);

    Livewire::test(EntryEditor::class, ['collection' => 'pages', 'parent' => $about->id()])
        ->assertSet('parent', $about->id())
        ->set('values.title', 'Team')
        ->call('publish')
        ->assertHasNoErrors();

    expect(Crom::entries('pages')->where('slug', 'team')->first()->url())->toBe('/about/team');
});

it('saves SEO fields from the SEO tab', function () {
    $entry = makeEntry('blog', ['title' => 'Seo post']);

    Livewire::test(EntryEditor::class, ['collection' => 'blog', 'entryId' => $entry->id()])
        ->set('values.seo.title', 'Custom title')
        ->set('values.seo.noindex', true)
        ->call('save')
        ->assertHasNoErrors();

    expect(Crom::entry($entry->id())->get('seo.title'))->toBe('Custom title')
        ->and(Crom::entry($entry->id())->get('seo.noindex'))->toBeTrue();
});

it('lists, searches and filters entries', function () {
    makeEntry('blog', ['title' => 'Alpha'], ['status' => 'published']);
    makeEntry('blog', ['title' => 'Beta']);
    makeEntry('blog', ['title' => 'Gamma'], ['status' => 'published']);

    Livewire::test(EntryList::class, ['collection' => 'blog'])
        ->assertSee(['Alpha', 'Beta', 'Gamma'])
        ->set('search', 'alp')
        ->assertSee('Alpha')->assertDontSee('Gamma')
        ->set('search', '')
        ->set('status', 'draft')
        ->assertSee('Beta')->assertDontSee('Alpha')
        ->set('status', '')
        ->call('sortBy', 'title')
        ->assertSeeInOrder(['Alpha', 'Beta', 'Gamma'])
        ->call('sortBy', 'title')
        ->assertSeeInOrder(['Gamma', 'Beta', 'Alpha']);
});

it('paginates the entry list', function () {
    foreach (range(1, 30) as $i) {
        makeEntry('blog', ['title' => sprintf('Post %02d', $i)]);
    }

    Livewire::test(EntryList::class, ['collection' => 'blog'])
        ->call('sortBy', 'title')
        ->assertSee('Post 25')->assertDontSee('Post 26')
        ->call('nextPage')
        ->assertSee('Post 26')->assertDontSee('Post 25');
});

it('runs bulk actions only on entries of its collection', function () {
    $a = makeEntry('blog', ['title' => 'A']);
    $b = makeEntry('blog', ['title' => 'B']);
    $page = makeEntry('pages', ['title' => 'Page']);

    $list = Livewire::test(EntryList::class, ['collection' => 'blog'])
        ->set('selected', [$a->id(), $b->id(), $page->id()])
        ->call('bulk', 'publish')
        ->assertSet('selected', []);

    expect(Crom::entry($a->id())->published())->toBeTrue()
        ->and(Crom::entry($b->id())->published())->toBeTrue()
        ->and(Crom::entry($page->id())->published())->toBeFalse();

    $list->set('selected', [$a->id()])->call('bulk', 'unpublish');
    expect(Crom::entry($a->id())->published())->toBeFalse();

    $list->set('selected', [$a->id(), $page->id()])->call('bulk', 'delete');
    expect(Crom::entry($a->id()))->toBeNull()
        ->and(Crom::entry($page->id()))->not->toBeNull();
});

it('saves the page tree', function (string $driver) {
    useDriver($driver);
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{parent_uri}/{slug}', 'structured' => true]);
    $about = makeEntry('pages', ['title' => 'About'], ['slug' => 'about']);
    $team = makeEntry('pages', ['title' => 'Team'], ['slug' => 'team']);
    $contact = makeEntry('pages', ['title' => 'Contact'], ['slug' => 'contact']);

    $this->postJson(route('crom.collections.tree', 'pages'), ['tree' => [
        ['id' => $contact->id(), 'children' => []],
        ['id' => $about->id(), 'children' => [['id' => $team->id(), 'children' => []]]],
    ]])->assertOk()->assertJsonPath('saved', 3)->assertJsonPath('tree.1.children.0.url', '/about/team');

    expect(Crom::entry($contact->id())->order())->toBe(1)
        ->and(Crom::entry($about->id())->order())->toBe(2)
        ->and(Crom::entry($team->id())->parent())->toBe($about->id())
        ->and(Crom::entry($team->id())->url())->toBe('/about/team');
})->with('drivers');

it('refuses tree saving for unstructured collections', function () {
    $this->postJson(route('crom.collections.tree', 'blog'), ['tree' => []])->assertNotFound();
});

it('uses a blueprint whose fields render in the editor', function () {
    $component = Livewire::test(EntryEditor::class, ['collection' => 'blog']);

    expect($component->viewData('blueprint'))->toBeInstanceOf(Blueprint::class);
    $component->assertSee(__('Save draft'))->assertSee(__('Publish'))->assertSee('field-title', false);
});

it('shows a listing thumbnail beside entry titles when the collection names one', function () {
    \Illuminate\Support\Facades\Storage::fake('public');
    makeCollection('teams', ['title' => 'Team', 'route' => '/team/{slug}', 'listing' => ['thumbnail' => 'photo', 'thumbnail_shape' => 'circle']]);

    $photo = app(\Crom\Contracts\AssetRepository::class)->upload(\Illuminate\Http\UploadedFile::fake()->image('alex.jpg', 200, 200), 'team');
    makeEntry('teams', ['title' => 'Alex', 'photo' => $photo->path()], ['status' => 'published', 'slug' => 'alex']);
    makeEntry('teams', ['title' => 'Sam'], ['status' => 'published', 'slug' => 'sam']);

    Livewire::test(EntryList::class, ['collection' => 'teams'])
        ->assertSee('data-crom-thumbnail', false)
        ->assertSee('rounded-full', false)
        ->assertSee($photo->manipulate(['w' => 64, 'h' => 64, 'fit' => 'crop']), false)
        ->assertSee('Sam');

    expect(app(\Crom\Contracts\CollectionRepository::class)->find('teams')->listingThumbnailShape())->toBe('circle');
});

it('omits listing thumbnails when the collection has none', function () {
    makeEntry('blog', ['title' => 'Plain'], ['status' => 'published', 'slug' => 'plain']);

    Livewire::test(EntryList::class, ['collection' => 'blog'])
        ->assertSee('Plain')
        ->assertDontSee('data-crom-thumbnail', false);
});
