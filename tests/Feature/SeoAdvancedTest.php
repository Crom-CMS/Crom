<?php

declare(strict_types=1);

use Crom\Cp\Livewire\EntryEditor;
use Crom\Facades\Crom;
use Crom\Seo\NotFoundLog;
use Crom\Seo\Redirect;
use Crom\Seo\RedirectRepository;
use Crom\Seo\SeoTags;
use Livewire\Livewire;

it('stores and applies redirects', function () {
    app(RedirectRepository::class)->put(new Redirect('/old-about', '/about', 301));

    makeCollection('pages', ['route' => '/{slug}']);
    makeEntry('pages', ['title' => 'About'], ['slug' => 'about', 'status' => 'published']);
    writeView('layout.crom.html', '<body>{{ template_content }}</body>');
    writeView('default.crom.html', '{{ title }}');

    $this->get('/old-about')->assertRedirect('/about');
});

it('logs 404s and can promote them to redirects', function () {
    writeView('layout.crom.html', '<body>{{ template_content }}</body>');
    writeView('errors/404.crom.html', 'Missing');

    $this->get('/does-not-exist')->assertNotFound();
    expect(app(NotFoundLog::class)->all()->first()['uri'])->toBe('/does-not-exist');

    loginToCp();
    $this->get(route('crom.redirects.index'))->assertOk()->assertSee('/does-not-exist');
    $this->post(route('crom.redirects.promote'), ['from' => '/does-not-exist', 'to' => '/about'])
        ->assertRedirect(route('crom.redirects.index'));
    expect(app(RedirectRepository::class)->find('/does-not-exist')?->to)->toBe('/about');
});

it('emits json-ld and a manifest link in seo tags', function () {
    makeCollection('blog', ['route' => '/blog/{slug}', 'dated' => true]);
    $entry = makeEntry('blog', ['title' => 'Hello', 'excerpt' => 'Hi there'], [
        'slug' => 'hello',
        'status' => 'published',
        'date' => '2026-01-02',
    ]);

    $html = (string) app(SeoTags::class)->render($entry);

    expect($html)->toContain('application/ld+json')
        ->and($html)->toContain('"@type":"Article"')
        ->and($html)->toContain('site.webmanifest');

    $this->get('/site.webmanifest')->assertOk()->assertJsonPath('display', 'standalone');
});

it('auto-redirects from the entry editor when the slug changes', function () {
    loginToCp();
    makeCollection('blog', ['route' => '/blog/{slug}', 'dated' => true]);
    $entry = makeEntry('blog', ['title' => 'Team'], ['slug' => 'team', 'status' => 'published', 'date' => '2026-01-01']);

    Livewire::test(EntryEditor::class, [
        'collection' => 'blog',
        'entryId' => $entry->id(),
    ])
        ->set('values.title', 'Team')
        ->set('values.slug', 'our-team')
        ->call('save')
        ->call('publishChanges')
        ->assertHasNoErrors();

    expect(Crom::entry($entry->id())->url())->toBe('/blog/our-team')
        ->and(app(RedirectRepository::class)->find('/blog/team')?->to)->toBe('/blog/our-team');
});
