<?php

declare(strict_types=1);

use Crom\Contracts\EntryRepository;
use Crom\Facades\Crom;
use Crom\Index\EntryIndex;
use Crom\Support\FrontMatter;

beforeEach(function () {
    makeCollection('blog', ['route' => '/blog/{slug}', 'dated' => true]);
    makeCollection('pages', ['route' => '/{parent_uri}/{slug}', 'structured' => true]);
});

it('writes dated and undated entry files', function () {
    makeEntry('blog', ['title' => 'My first post', 'content' => 'Hello **world**'], ['date' => '2026-11-24', 'status' => 'published']);
    makeEntry('pages', ['title' => 'About']);

    $post = contentPath('collections/blog/2026-11-24.my-first-post.md');

    expect($post)->toBeFile()
        ->and(contentPath('collections/pages/about.md'))->toBeFile();

    [$front, $body] = FrontMatter::parse(file_get_contents($post));

    expect(array_keys($front))->toBe(['id', 'title', 'status', 'date', 'blueprint'])
        ->and($front['date'])->toBe('2026-11-24')
        ->and($body)->toBe("Hello **world**\n");
});

it('renames the file when the slug changes but keeps the id', function () {
    $entry = makeEntry('pages', ['title' => 'About']);
    $id = $entry->id();

    $entry->setSlug('about-us')->save();

    expect(contentPath('collections/pages/about.md'))->not->toBeFile()
        ->and(contentPath('collections/pages/about-us.md'))->toBeFile()
        ->and(Crom::entry($id)->slug())->toBe('about-us');
});

it('picks up hand-written files and assigns an id', function () {
    file_put_contents(contentPath('collections/pages/contact.md'), "---\ntitle: Contact\n---\nWrite to us.");

    $entry = Crom::findByUri('/contact');

    expect($entry)->not->toBeNull()
        ->and($entry->get('content'))->toBe('Write to us.')
        ->and($entry->published())->toBeTrue()
        ->and(FrontMatter::parse(file_get_contents(contentPath('collections/pages/contact.md')))[0]['id'])->toBe($entry->id());
});

it('re-indexes changed files when watching', function () {
    $entry = makeEntry('pages', ['title' => 'About']);
    $path = contentPath('collections/pages/about.md');

    // Fresh index instance = a new request.
    app()->forgetInstance(EntryIndex::class);
    app()->forgetInstance(EntryRepository::class);

    file_put_contents($path, str_replace('title: About', "title: Changed\nfeatured: true", file_get_contents($path)));
    touch($path, time() + 5);

    expect(Crom::entries('pages')->where('featured', true)->first()?->get('title'))->toBe('Changed');

    unlink($path);
    app()->forgetInstance(EntryIndex::class);
    app()->forgetInstance(EntryRepository::class);

    expect(Crom::entry($entry->id()))->toBeNull();
});

it('serves the cached index when watching is disabled', function () {
    config(['crom.index.watch' => false]);
    Crom::flushRepositories();
    makeEntry('pages', ['title' => 'About']);

    file_put_contents(contentPath('collections/pages/manual.md'), "---\ntitle: Manual\n---\n");
    Crom::flushRepositories();

    expect(Crom::entries('pages')->count())->toBe(1);

    $this->artisan('crom:index')->assertSuccessful();

    expect(Crom::entries('pages')->count())->toBe(2);
});

it('rejects duplicate slugs in a collection', function () {
    makeEntry('pages', ['title' => 'About']);
    makeEntry('pages', ['title' => 'About']);
})->throws(InvalidArgumentException::class);

it('clears the index', function () {
    makeEntry('pages', ['title' => 'About']);

    $this->artisan('crom:index:clear')->assertSuccessful();

    expect(Crom::entries('pages')->count())->toBe(1);
});
