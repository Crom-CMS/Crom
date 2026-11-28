<?php

use Crom\Content\GlobalSet;
use Crom\Contracts\AssetRepository;
use Crom\Facades\Crom;
use Crom\Templates\Runtime;
use Crom\Templates\TemplateCache;
use Crom\Templates\TemplateException;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Http\UploadedFile;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

beforeEach(function () {
    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true]);
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{parent_uri}/{slug}', 'structured' => true]);
});

function posts(): void
{
    makeEntry('blog', ['title' => 'Alpha', 'featured' => true], ['status' => 'published', 'slug' => 'alpha', 'date' => '2026-01-01']);
    makeEntry('blog', ['title' => 'Beta'], ['status' => 'published', 'slug' => 'beta', 'date' => '2026-02-01']);
    makeEntry('blog', ['title' => 'Gamma', 'featured' => true], ['status' => 'published', 'slug' => 'gamma', 'date' => '2026-03-01']);
    makeEntry('blog', ['title' => 'Draft'], ['slug' => 'draft', 'date' => '2026-04-01']);
}

it('lists published entries with the collection tag', function (string $driver) {
    useDriver($driver);
    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true]);
    posts();

    expect(tpl('{{ collection:blog }}{{ title }}{{ unless last }}, {{ /unless }}{{ /collection:blog }}'))->toBe('Gamma, Beta, Alpha')
        ->and(tpl('{{ collection:blog limit="2" sort="title:asc" }}[{{ count }}/{{ total_results }} {{ title }} {{ url }}]{{ /collection:blog }}'))
        ->toBe('[1/2 Alpha /blog/alpha][2/2 Beta /blog/beta]')
        ->and(tpl('{{ collection:blog where="featured:true" sort="date:asc" }}{{ title }}{{ /collection:blog }}'))->toBe('AlphaGamma')
        ->and(tpl('{{ collection:blog status="any" limit="1" }}{{ title }}{{ /collection:blog }}'))->toBe('Draft')
        ->and(tpl('{{ collection:blog offset="1" limit="1" }}{{ title }}{{ /collection:blog }}'))->toBe('Beta');
})->with('drivers');

it('reports no_results and supports "as"', function () {
    posts();

    expect(tpl('{{ collection:blog where="title:Nope" }}{{ if no_results }}Nothing{{ /if }}{{ /collection:blog }}'))->toBe('Nothing')
        ->and(tpl('{{ collection:blog as="posts" }}{{ total_results }}:{{ posts }}{{ slug }} {{ /posts }}{{ /collection:blog }}'))->toBe('3:gamma beta alpha ')
        ->and(tpl('{{ collection from="blog|pages" limit="1" sort="title" }}{{ title }}{{ /collection }}'))->toBe('Alpha');
});

it('paginates the collection tag', function () {
    posts();
    $this->get('/?page=2');
    request()->query->set('page', 2);

    $html = tpl('{{ collection:blog paginate="2" }}{{ title }} {{ if last }}| {{ paginate:current_page }}/{{ paginate:last_page }} {{ paginate:prev_url }}{{ /if }}{{ /collection:blog }}');

    expect($html)->toBe('Alpha | 2/2 http://localhost?page=1');
});

it('builds navigation with recursion', function () {
    $about = makeEntry('pages', ['title' => 'About'], ['status' => 'published', 'slug' => 'about']);
    makeEntry('pages', ['title' => 'Team'], ['status' => 'published', 'slug' => 'team', 'parent' => $about->id()]);
    makeEntry('pages', ['title' => 'Contact'], ['status' => 'published', 'slug' => 'contact']);

    $source = '<ul>{{ nav:pages depth="2" }}<li{{ if is_current }} class="current"{{ /if }}>{{ title }}{{ if children }}<ul>{{ *recursive children* }}</ul>{{ /if }}</li>{{ /nav:pages }}</ul>';

    expect(tpl($source, ['current_uri' => '/about/team']))
        ->toBe('<ul><li>About<ul><li class="current">Team</li></ul></li><li>Contact</li></ul>')
        ->and(tpl('{{ nav:pages }}{{ title }}{{ if children }}!{{ /if }} {{ /nav:pages }}'))->toBe('About Contact ');
});

it('fails clearly when recursion is used outside a loop', function () {
    tpl('{{ *recursive children* }}');
})->throws(TemplateException::class, 'outside of a loop');

it('renders partials with parameters, context and slots', function () {
    writeView('partials/card.crom.html', '<div class="{{ class ?? "card" }}">{{ heading }}: {{ slot }} ({{ site_name }})</div>');
    writeView('partials/blade_card.blade.php', '<b>{{ $heading }} {{ $site_name }}</b>');

    expect(tpl('{{ partial:card heading="Hi" }}', ['site_name' => 'S']))->toBe('<div class="card">Hi:  (S)</div>')
        ->and(tpl('{{ partial:card heading="Hi" class="x" }}<em>{{ site_name }}</em>{{ /partial:card }}', ['site_name' => 'S']))
        ->toBe('<div class="x">Hi: <em>S</em> (S)</div>')
        ->and(tpl('{{ partial src="blade_card" :heading="t | upper" }}', ['t' => 'yo', 'site_name' => 'S']))->toBe('<b>YO S</b>');

    expect(fn () => tpl('{{ partial:missing }}'))->toThrow(TemplateException::class, 'Partial "missing" not found');
});

it('reads globals by handle', function () {
    GlobalSet::make('settings')->set('site_name', 'Moonbase')->save();
    writeView('layout.crom.html', '{{ template_content }}');
    writeView('default.crom.html', '{{ settings:site_name }}|{{ globals:settings:site_name }}|{{ title }}');
    makeEntry('pages', ['title' => 'Home'], ['status' => 'published', 'slug' => 'home']);

    expect($this->get('/')->getContent())->toBe('Moonbase|Moonbase|Home');
});

it('renders pages with Crom templates, layouts, sections and SEO', function () {
    config(['crom.site.name' => 'Moonbase']);
    writeView('layout.crom.html', "<head>{{ crom:seo }}<meta name=\"x\" content=\"{{ yield:meta }}none{{ /yield:meta }}\"></head>\n<body>{{ template_content }}{{ yield:footer default=\"no footer\" }}</body>");
    writeView('default.crom.html', '{{ section:meta }}{{ title | lower }}{{ /section:meta }}<h1>{{ title }}</h1>{{ content }}');
    writeView('default.blade.php', 'blade should lose');
    makeEntry('blog', ['title' => 'Launch', 'content' => 'We **launch**'], ['status' => 'published', 'slug' => 'launch']);

    $this->get('/blog/launch')
        ->assertOk()
        ->assertSee('<title>Launch | Moonbase</title>', false)
        ->assertSee('<meta name="x" content="launch">', false)
        ->assertSee('<h1>Launch</h1><p>We <strong>launch</strong></p>no footer', false)
        ->assertDontSee('blade should lose');
});

it('shares sections between Crom templates and Blade layouts', function () {
    writeView('layout.blade.php', '<title>@yield(\'title\')</title>{{ $template_content }}');
    writeView('default.crom.html', '{{ section:title }}{{ title }} page{{ /section:title }}body');
    makeEntry('pages', ['title' => 'Mixed'], ['status' => 'published', 'slug' => 'mixed']);

    expect($this->get('/mixed')->getContent())->toBe('<title>Mixed page</title>body');
});

it('renders assets with the asset tag and asset fields', function () {
    $asset = app(AssetRepository::class)->upload(UploadedFile::fake()->image('hero.jpg', 30, 20), '');
    $asset->set('alt', 'A hero')->save();

    expect(tpl('{{ asset src="hero.jpg" }}'))->toBe('http://localhost/storage/assets/hero.jpg')
        ->and(tpl('{{ asset src="hero.jpg" }}<img src="{{ url }}" alt="{{ alt }}" width="{{ width }}">{{ /asset }}'))
        ->toBe('<img src="http://localhost/storage/assets/hero.jpg" alt="A hero" width="30">')
        ->and(tpl('{{ asset :src="image" }}{{ filename }}{{ /asset }}', ['image' => Crom::asset('hero.jpg')]))->toBe('hero.jpg')
        ->and(tpl('{{ image:alt }}', ['image' => Crom::asset('hero.jpg')]))->toBe('A hero')
        ->and(tpl('{{ asset src="missing.jpg" }}'))->toBe('');
});

it('renders entry values: markdown, options, dates and related entries', function () {
    $author = makeEntry('pages', ['title' => 'Ada'], ['status' => 'published', 'slug' => 'ada']);
    $entry = makeEntry('blog', ['title' => 'Typed', 'content' => '*hi*'], ['status' => 'published', 'slug' => 'typed', 'date' => '2026-05-06']);

    expect(tpl('{{ entry:content }}|{{ entry:date | date("Y") }}|{{ entry:title | upper }}|{{ entry:url }}', ['entry' => $entry]))
        ->toBe('<p><em>hi</em></p>|2026|TYPED|/blog/typed');

    expect($author->url())->toBe('/ada');
});

it('caches parsed templates on disk and re-parses changed files', function () {
    writeView('cached.crom.html', 'v1 {{ x }}');
    $path = config('view.paths')[0].'/cached.crom.html';
    $cacheDir = config('crom.templates.cache_path');

    expect(view('cached', ['x' => 'a'])->render())->toBe('v1 a')
        ->and(glob($cacheDir.'/*.ast'))->toHaveCount(1);

    file_put_contents($path, 'v2 {{ x }}');
    touch($path, time() + 10);

    expect(view('cached', ['x' => 'b'])->render())->toBe('v2 b');

    $this->app->forgetInstance(TemplateCache::class);
    $this->app->forgetInstance(Runtime::class);
    expect(view('cached', ['x' => 'c'])->render())->toBe('v2 c');

    expect(app(TemplateCache::class)->clear())->toBe(1);
});

it('git-ignores the cache directory and clears it with view:clear', function () {
    writeView('cached.crom.html', '{{ x }}');
    view('cached', ['x' => 'a'])->render();
    $cacheDir = config('crom.templates.cache_path');

    expect(file_get_contents($cacheDir.'/.gitignore'))->toBe("*\n!.gitignore\n");

    event(new CommandFinished('view:clear', new ArrayInput([]), new NullOutput, 0));

    expect(glob($cacheDir.'/*.ast'))->toBe([])
        ->and(is_file($cacheDir.'/.gitignore'))->toBeTrue();
});

it('reports errors with the template path', function () {
    writeView('broken.crom.html', "ok\n{{ if x }}never closed");

    try {
        view('broken')->render();
        $this->fail('Expected an exception');
    } catch (Throwable $e) {
        $previous = $e instanceof TemplateException ? $e : $e->getPrevious();
        expect($previous)->toBeInstanceOf(TemplateException::class)
            ->and($previous->getMessage())->toContain('broken.crom.html on line 2, column 1');
    }
});
