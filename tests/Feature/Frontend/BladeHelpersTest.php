<?php

use Crom\Content\GlobalSet;
use Crom\Navigation\Nav;
use Crom\Navigation\NavItem;
use Illuminate\Support\Facades\Blade;

beforeEach(function () {
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{parent_uri}/{slug}', 'structured' => true]);
    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true]);
    writeView('layout.blade.php', '<head>@cromSeo</head><body>{{ $template_content }}</body>');
    writeView('default.blade.php', '<h1>{{ $title }}</h1>');
});

it('queries entries from Blade', function () {
    makeEntry('blog', ['title' => 'Old'], ['status' => 'published', 'slug' => 'old', 'date' => '2024-01-01']);
    makeEntry('blog', ['title' => 'New'], ['status' => 'published', 'slug' => 'new', 'date' => '2025-01-01']);
    makeEntry('blog', ['title' => 'Draft'], ['slug' => 'draft']);

    $html = Blade::render('@foreach (Crom::entries(\'blog\')->where(\'status\', \'published\')->get() as $post)<a href="{{ $post->url }}">{{ $post->title }}</a>@endforeach');

    expect($html)->toBe('<a href="/blog/new">New</a><a href="/blog/old">Old</a>');
});

it('reads globals with crom_global', function () {
    GlobalSet::make('settings')->set('site_name', 'Moonbase')->save();

    expect(crom_global('settings', 'site_name'))->toBe('Moonbase')
        ->and(crom_global('settings')['site_name'])->toBe('Moonbase')
        ->and(crom_global('settings', 'missing', 'fallback'))->toBe('fallback')
        ->and(crom_global('nope', 'x'))->toBeNull();
});

it('builds navigation trees with crom_nav', function () {
    $home = makeEntry('pages', ['title' => 'Home'], ['status' => 'published', 'slug' => 'home']);
    $about = makeEntry('pages', ['title' => 'About'], ['status' => 'published', 'slug' => 'about']);
    $team = makeEntry('pages', ['title' => 'Team'], ['status' => 'published', 'slug' => 'team', 'parent' => $about->id()]);
    makeEntry('pages', ['title' => 'Deep'], ['status' => 'published', 'slug' => 'deep', 'parent' => $team->id()]);
    makeEntry('pages', ['title' => 'Hidden'], ['slug' => 'hidden']);

    $nav = app(Nav::class)->build('pages', 2, '/about/team');

    expect($nav->map->title()->all())->toBe(['Home', 'About'])
        ->and($nav[1])->toBeInstanceOf(NavItem::class)
        ->and($nav[1]->isActive)->toBeTrue()
        ->and($nav[1]->isCurrent)->toBeFalse()
        ->and($nav[0]->isActive)->toBeFalse()
        ->and($nav[1]->children->map->title()->all())->toBe(['Team'])
        ->and($nav[1]->children[0]->isCurrent)->toBeTrue()
        ->and($nav[1]->children[0]->children)->toBeEmpty()
        ->and($nav[1]['url'])->toBe('/about')
        ->and($nav[1]->has_children)->toBeTrue();

    expect(crom_nav('pages', depth: 1, includeHome: false)->map->title()->all())->toBe(['About']);
    expect($home->url())->toBe('/');
});

it('hides children of draft pages from navigation', function () {
    $draft = makeEntry('pages', ['title' => 'Draft parent'], ['slug' => 'draft-parent']);
    makeEntry('pages', ['title' => 'Child'], ['status' => 'published', 'slug' => 'child', 'parent' => $draft->id()]);

    expect(crom_nav('pages', 3))->toBeEmpty();
});

it('outputs SEO tags through @cromSeo and <x-crom::seo />', function () {
    config(['crom.site.name' => 'Moonbase', 'crom.site.url' => 'https://moon.test']);
    makeEntry('blog', ['title' => 'Launch', 'seo' => ['description' => 'We have lift-off & more']], ['status' => 'published', 'slug' => 'launch']);

    $this->get('/blog/launch')
        ->assertSee('<title>Launch | Moonbase</title>', false)
        ->assertSee('<meta name="description" content="We have lift-off &amp; more">', false)
        ->assertSee('<link rel="canonical" href="https://moon.test/blog/launch">', false);

    writeView('layout.blade.php', '<head><x-crom::seo /></head>{{ $template_content }}');
    $this->get('/blog/launch')->assertSee('<title>Launch | Moonbase</title>', false);
});

it('uses the site name alone for the home page title', function () {
    config(['crom.site.name' => 'Moonbase']);
    makeEntry('pages', ['title' => 'Home'], ['status' => 'published', 'slug' => 'home']);

    $this->get('/')->assertSee('<title>Moonbase</title>', false);
});

it('exposes entry values through properties, get() and augmented()', function () {
    $entry = makeEntry('blog', ['title' => 'Props', 'content' => '*hi*'], ['status' => 'published', 'slug' => 'props']);

    $html = Blade::render('{{ $e->title }}|{{ $e->get(\'content\') }}|{{ $e->url }}|{{ $e->augmented()->get(\'content\') }}', ['e' => $entry]);

    expect(trim($html))->toBe('Props|*hi*|/blog/props|<p><em>hi</em></p>');
});
