<?php

declare(strict_types=1);

use Crom\Content\Group;
use Crom\Content\User;
use Crom\Contracts\AssetRepository;
use Crom\Facades\Crom;
use Crom\Navigation\Menu;
use Crom\Seo\Health\HealthReportStore;
use Crom\Seo\Health\HealthScanner;
use Crom\Seo\Health\ScanContext;
use Crom\Seo\NotFoundLog;
use Crom\Seo\Redirect;
use Crom\Seo\RedirectRepository;
use Crom\StaticCaching\StaticCache;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
    config([
        'crom.seo.health.report_path' => storage_path('framework/testing/seo-report-'.uniqid().'.json'),
        'crom.seo.health.large_image_bytes' => 1000,
        'crom.seo.og_cache_path' => storage_path('framework/testing/og-'.uniqid()),
    ]);
    Crom::flushRepositories();

    makeCollection('pages', ['title' => 'Pages', 'route' => '/{slug}', 'structured' => true]);
    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true]);
    writeView('layout.crom.html', '{{ template_content }}');
    writeView('default.crom.html', '<h1>{{ title }}</h1><div>{{ content | raw }}</div>{{ crom:seo }}');
});

it('runs a chunked resumable scan and scores sites', function (string $driver) {
    useDriver($driver);
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{slug}', 'structured' => true]);
    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true]);

    makeEntry('pages', ['title' => 'Home'], ['status' => 'published', 'slug' => 'home']);
    writeView('default.crom.html', '<h1>{{ title }}</h1><a href="/missing-page-xyz">Broken</a>{{ crom:seo }}');
    makeEntry('blog', [
        'title' => 'Hi',
        'seo' => ['description' => ''],
    ], ['status' => 'published', 'slug' => 'hi', 'date' => '2025-01-01']);

    $scanner = app(HealthScanner::class);
    $report = $scanner->tick(null, 1, restart: true);
    expect($report['status'])->toBe('running')
        ->and($report['cursor'])->toBe(1)
        ->and($report['total'])->toBeGreaterThan(1);

    $report = $scanner->runAll(null, 5);
    expect($report['status'])->toBe('done')
        ->and($report['issues'])->not->toBeEmpty()
        ->and($report['scores'])->not->toBeEmpty();

    $checks = collect($report['issues'])->pluck('check')->unique()->all();
    expect($checks)->toContain('title')
        ->and($checks)->toContain('broken_links');
})->with('drivers');

it('detects missing and multiple h1, image alt, redirects, orphans, noindex and large images', function () {
    writeView('default.crom.html', '<h1>One</h1><h1>Two</h1><div>{{ content | raw }}</div>');

    $orphan = makeEntry('pages', ['title' => 'Orphan page title here'], [
        'status' => 'published',
        'slug' => 'orphan-page',
    ]);
    makeEntry('pages', [
        'title' => 'Nav page with a fine title',
        'seo' => ['noindex' => true],
        'content' => '<p>ok</p>',
    ], ['status' => 'published', 'slug' => 'nav-page']);

    Menu::make('main', ['title' => 'Main', 'tree' => [
        ['url' => '/nav-page', 'title' => 'Nav'],
    ]])->save();

    app(RedirectRepository::class)->put(new Redirect('/a', '/b', 301));
    app(RedirectRepository::class)->put(new Redirect('/b', '/a', 301));

    $big = UploadedFile::fake()->create('huge.jpg', 20); // KB in fake? use real bytes via image
    $asset = app(AssetRepository::class)->upload(UploadedFile::fake()->image('huge.jpg', 2000, 2000), '');
    $asset->set('size', 2_000_000)->set('alt', '')->save();

    makeEntry('blog', [
        'title' => 'Post with image',
        'image' => [$asset->path()],
        'seo' => ['description' => str_repeat('d', 40)],
    ], ['status' => 'published', 'slug' => 'img-post']);

    // Ensure blog blueprint has an assets field named image for alt check — inject via data is enough for scanner walking blueprint fields; if no field, alt check skips. Seed a field on collection blueprint.
    $bpDir = config('crom.paths.blueprints').'/collections/blog';
    @mkdir($bpDir, 0777, true);
    file_put_contents($bpDir.'/blog.yaml', <<<'YAML'
title: Blog
tabs:
  main:
    fields:
      - handle: title
        field: { type: text }
      - handle: image
        field: { type: assets, display: Image }
YAML);

    app(\Crom\Blueprints\BlueprintRepository::class)->flush();

    $report = app(HealthScanner::class)->runAll();
    $byCheck = collect($report['issues'])->groupBy('check');

    expect($byCheck->has('headings'))->toBeTrue()
        ->and($byCheck->has('redirects'))->toBeTrue()
        ->and($byCheck->has('orphans'))->toBeTrue()
        ->and($byCheck->has('noindex'))->toBeTrue()
        ->and($byCheck->has('large_images'))->toBeTrue()
        ->and($byCheck->has('image_alt'))->toBeTrue();
});

it('can ignore and restore issues and enforces seo.health.view', function () {
    makeEntry('pages', ['title' => 'X'], ['status' => 'published', 'slug' => 'x']);
    $report = app(HealthScanner::class)->runAll();
    $id = $report['issues'][0]['id'] ?? null;
    expect($id)->not->toBeNull();

    $store = app(HealthReportStore::class);
    $store->ignore($id);
    expect($store->get()['ignored'])->toContain($id);
    $store->unignore($id);
    expect($store->get()['ignored'])->not->toContain($id);

    loginToCp();
    $this->get(route('crom.seo-health'))->assertOk();
    Livewire::test('crom-seo-health')
        ->call('ignoreIssue', $id)
        ->call('unignoreIssue', $id)
        ->assertHasNoErrors();

    Group::make('editors', 'Editors', ['cp'])->save();
    $user = User::make()->setEmail('ed@example.com')->setName('Ed')->setPassword('secret-password')
        ->setSuper(false)->setGroups(['editors'])->save();
    loginToCp($user);

    $this->get(route('crom.seo-health'))->assertForbidden();
});

it('does not pollute static cache or the 404 log while probing pages', function () {
    config(['crom.static_caching.strategy' => 'app']);
    Crom::flushRepositories();
    app(StaticCache::class)->flushCacherInstance();

    makeEntry('pages', [
        'title' => 'Probe page title xx',
        'content' => '<a href="/does-not-exist-xyz">x</a>',
    ], ['status' => 'published', 'slug' => 'probe']);

    $log = app(NotFoundLog::class);
    $before = count($log->all());

    app(HealthScanner::class)->runAll();

    expect(count($log->all()))->toBe($before);
    // Probe uses PageRenderer directly — static cache should stay empty for probe URLs
    expect(app(StaticCache::class)->count())->toBe(0);
    expect(app(ScanContext::class)->active())->toBeFalse();
});

it('flags missing translations when multi-site is enabled', function () {
    config([
        'crom.sites' => [
            'en' => ['name' => 'English', 'locale' => 'en_US', 'url' => '/', 'lang' => 'en'],
            'fr' => ['name' => 'Français', 'locale' => 'fr_FR', 'url' => '/fr/', 'lang' => 'fr'],
        ],
    ]);
    Crom::flushRepositories();

    makeCollection('pages', ['title' => 'Pages', 'route' => '/{slug}']);
    makeEntry('pages', ['title' => 'About page title'], ['status' => 'published', 'slug' => 'about', 'site' => 'en']);

    $report = app(HealthScanner::class)->runAll('en');
    $translation = collect($report['issues'])->firstWhere('check', 'translations');
    expect($translation)->not->toBeNull();
});
