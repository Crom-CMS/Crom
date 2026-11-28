<?php

use Crom\Content\GlobalSet;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{parent_uri}/{slug}', 'structured' => true]);
    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true]);

    writeView('layout.blade.php', '<html><title>@yield(\'title\', \'Default title\')</title><body>{{ $template_content }}</body></html>');
    writeView('default.blade.php', '<h1>{{ $title }}</h1>{{ $content }}');
});

it('serves published entries at their URIs', function (string $driver) {
    useDriver($driver);
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{parent_uri}/{slug}', 'structured' => true]);
    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true]);
    makeEntry('blog', ['title' => 'Hello', 'content' => 'Some **bold** text'], ['status' => 'published', 'slug' => 'hello']);

    $this->get('/blog/hello')
        ->assertOk()
        ->assertSee('<h1>Hello</h1>', false)
        ->assertSee('<strong>bold</strong>', false)
        ->assertSee('<body>', false);
})->with('drivers');

it('serves the home page at the root URL', function () {
    makeEntry('pages', ['title' => 'Welcome home'], ['status' => 'published', 'slug' => 'home']);

    $this->get('/')->assertOk()->assertSee('Welcome home');
});

it('serves nested pages and tolerates a trailing slash', function () {
    $about = makeEntry('pages', ['title' => 'About'], ['status' => 'published', 'slug' => 'about']);
    makeEntry('pages', ['title' => 'Team'], ['status' => 'published', 'slug' => 'team', 'parent' => $about->id()]);

    $this->get('/about/team')->assertOk()->assertSee('Team');
    $this->get('/about/team/')->assertOk()->assertSee('Team');
});

it('hides drafts unless a CP user previews them', function () {
    makeEntry('blog', ['title' => 'Secret'], ['slug' => 'secret']);

    $this->get('/blog/secret')->assertNotFound();
    $this->get('/blog/secret?preview=1')->assertNotFound();

    loginToCp();
    $this->get('/blog/secret')->assertNotFound();
    $this->get('/blog/secret?preview=1')
        ->assertOk()
        ->assertSee('Secret')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

it('returns 404 for unknown URIs', function () {
    $this->get('/does-not-exist')->assertNotFound();
});

it('renders the errors/404 template with the layout and cascade', function () {
    config(['crom.site.name' => 'Moonbase']);
    writeView('errors/404.blade.php', 'Lost in {{ $site->name }}');

    $this->get('/nowhere')->assertNotFound()->assertSee('Lost in Moonbase')->assertSee('<body>', false);
});

it('picks the entry template, then the collection template, then default', function () {
    writeView('blog/show.blade.php', 'collection template: {{ $title }}');
    writeView('special.blade.php', 'entry template: {{ $title }}');
    makeCollection('blog', ['route' => '/blog/{slug}', 'dated' => true, 'template' => 'blog/show']);

    makeEntry('blog', ['title' => 'One'], ['status' => 'published', 'slug' => 'one']);
    makeEntry('blog', ['title' => 'Two', 'template' => 'special'], ['status' => 'published', 'slug' => 'two']);
    makeEntry('pages', ['title' => 'Three'], ['status' => 'published', 'slug' => 'three']);

    $this->get('/blog/one')->assertSee('collection template: One');
    $this->get('/blog/two')->assertSee('entry template: Two');
    $this->get('/three')->assertSee('<h1>Three</h1>', false);
});

it('refuses template names outside the views directory', function (string $template) {
    makeEntry('pages', ['title' => 'Sneaky', 'template' => $template], ['status' => 'published', 'slug' => 'sneaky']);

    $this->withoutExceptionHandling();
    $this->get('/sneaky');
})->with(['../../.env', 'crom::cp.dashboard', 'blog/../../secret', 'x.y'])->throws(InvalidArgumentException::class, 'Invalid template name');

it('uses the collection layout, or none when it is false', function () {
    writeView('minimal.blade.php', '<main>{{ $template_content }}</main>');
    makeCollection('blog', ['route' => '/blog/{slug}', 'dated' => true, 'layout' => 'minimal']);
    makeCollection('pages', ['route' => '/{parent_uri}/{slug}', 'structured' => true, 'layout' => false]);
    makeEntry('blog', ['title' => 'Post'], ['status' => 'published', 'slug' => 'post']);
    makeEntry('pages', ['title' => 'Bare'], ['status' => 'published', 'slug' => 'bare']);

    $this->get('/blog/post')->assertSee('<main><h1>Post</h1>', false)->assertDontSee('<body>', false);
    expect($this->get('/bare')->getContent())->toBe('<h1>Bare</h1>');
});

it('renders the template alone when the default layout does not exist', function () {
    unlink(config('view.paths')[0].'/layout.blade.php');
    makeEntry('pages', ['title' => 'Alone'], ['status' => 'published', 'slug' => 'alone']);

    expect($this->get('/alone')->getContent())->toBe('<h1>Alone</h1>');
});

it('shares template sections with the layout', function () {
    writeView('default.blade.php', '@section(\'title\', $title.\' (custom)\')<p>body</p>');
    makeEntry('pages', ['title' => 'Sections'], ['status' => 'published', 'slug' => 'sections']);

    $this->get('/sections')->assertSee('<title>Sections (custom)</title>', false);

    // Sections must not leak into the next page.
    writeView('plain.blade.php', '<p>plain</p>');
    makeEntry('pages', ['title' => 'Plain', 'template' => 'plain'], ['status' => 'published', 'slug' => 'plain']);
    $this->get('/plain')->assertSee('<title>Default title</title>', false);
});

it('provides the view data cascade', function () {
    config(['crom.site.name' => 'Moonbase']);
    GlobalSet::make('settings')->set('tagline', 'Out of this world')->save();
    writeView('default.blade.php', implode('|', [
        '{{ $title }}',
        '{{ $entry->slug() }}',
        '{{ $site->name }}',
        '{{ $settings->tagline }}',
        '{{ $globals[\'settings\'][\'tagline\'] }}',
        '{{ $current_uri }}',
        '{{ $current_url }}',
        '{{ $now->year }}',
        '{{ $logged_in ? \'in\' : \'out\' }}',
        '{{ $url }}',
    ]));
    makeEntry('pages', ['title' => 'Cascade'], ['status' => 'published', 'slug' => 'cascade']);

    $this->get('/cascade')->assertSee(
        'Cascade|cascade|Moonbase|Out of this world|Out of this world|/cascade|http://localhost/cascade|'.now()->year.'|out|/cascade',
        false,
    );
});

it('lets entry fields override globals of the same name but not reserved keys', function () {
    GlobalSet::make('settings')->set('x', 1)->save();
    writeView('default.blade.php', '{{ $settings }}|{{ $site->name }}');
    makeEntry('pages', ['title' => 'Clash', 'settings' => 'from entry'], ['status' => 'published', 'slug' => 'clash']);

    $this->get('/clash')->assertSee('from entry|'.config('crom.site.name'), false);
});

it('never shadows routes defined by the application or the CP', function () {
    Route::get('/blog/hello', fn () => 'app route');
    makeEntry('blog', ['title' => 'Hello'], ['status' => 'published', 'slug' => 'hello']);

    $this->get('/blog/hello')->assertSee('app route');
    $this->get('/crom/login')->assertOk()->assertSee(__('Log in'));
});
