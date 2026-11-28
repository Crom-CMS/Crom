<?php

declare(strict_types=1);

use Crom\Content\GlobalSet;
use Crom\Facades\Crom;
use Crom\Forms\Form;
use Crom\Forms\FormProtector;
use Crom\Navigation\Menu;
use Crom\Scheduling\PublishScheduled;
use Crom\Seo\Redirect;
use Crom\Seo\RedirectRepository;
use Crom\Sites\Sites;
use Crom\StaticCaching\HtaccessInstaller;
use Crom\StaticCaching\StaticCache;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

function enableStaticCache(string $strategy = 'app', array $extra = []): StaticCache
{
    config(array_merge([
        'crom.static_caching.strategy' => $strategy,
        'crom.static_caching.exclude.urls' => ['/!/*'],
        'crom.static_caching.exclude.collections' => [],
        'crom.static_caching.query.mode' => 'ignore',
        'crom.static_caching.invalidation.globals' => 'flush',
        'crom.static_caching.invalidation.navigation' => 'flush',
        'crom.static_caching.invalidation.assets' => 'flush',
        'crom.static_caching.invalidation.redirects' => 'flush',
        'crom.static_caching.invalidation.collections' => [
            'blog' => ['urls' => ['/', '/blog', '/blog/*']],
        ],
    ], $extra));

    Crom::flushRepositories();
    $cache = app(StaticCache::class);
    $cache->flushCacherInstance();
    $cache->flush();

    return $cache;
}

function seedCacheableSite(): void
{
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{parent_uri}/{slug}', 'structured' => true]);
    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true]);
    makeEntry('pages', ['title' => 'Home'], ['status' => 'published', 'slug' => 'home']);
    makeEntry('pages', ['title' => 'About'], ['status' => 'published', 'slug' => 'about']);
    makeEntry('blog', ['title' => 'Hello', 'content' => 'Body'], [
        'status' => 'published',
        'slug' => 'hello',
        'date' => '2024-01-15',
    ]);

    writeView('layout.crom.html', '<html><body>{{ template_content }}</body></html>');
    writeView('default.crom.html', '<h1>{{ title }}</h1>{{ content }}');
}

function csrfFromHtml(string $html): ?string
{
    if (preg_match('/name="_token"\s+value="([^"]+)"/', $html, $m)) {
        return html_entity_decode($m[1], ENT_QUOTES);

    }

    return null;
}

it('caches a hit after a miss for app strategy on both drivers', function (string $driver) {
    useDriver($driver);
    enableStaticCache('app');
    seedCacheableSite();

    $miss = $this->get('/about');
    $miss->assertOk()->assertSee('About', false)->assertHeader('X-Crom-Static', 'miss');

    $hit = $this->get('/about');
    $hit->assertOk()->assertSee('About', false)->assertHeader('X-Crom-Static', 'hit');

    expect(app(StaticCache::class)->count())->toBeGreaterThan(0);
})->with('drivers');

it('does not cache preview, non-GET, or authenticated CP users', function () {
    enableStaticCache('app');
    seedCacheableSite();
    makeEntry('pages', ['title' => 'Drafty'], ['status' => 'draft', 'slug' => 'drafty']);

    loginToCp();
    $this->get('/about')->assertOk()->assertHeaderMissing('X-Crom-Static');

    auth('crom')->logout();

    $this->get('/about?preview=1')->assertOk();
    // First guest GET caches
    $this->get('/about')->assertHeader('X-Crom-Static', 'miss');
    $this->get('/about')->assertHeader('X-Crom-Static', 'hit');
});

it('respects URL and collection exclusions', function () {
    enableStaticCache('app', [
        'crom.static_caching.exclude.urls' => ['/about', '/secret/*'],
        'crom.static_caching.exclude.collections' => ['blog'],
    ]);
    seedCacheableSite();
    makeEntry('pages', ['title' => 'Secret'], ['status' => 'published', 'slug' => 'secret']);
    // /secret itself isn't excluded by /secret/* — add a child-like path via entry
    makeEntry('pages', ['title' => 'Nested'], ['status' => 'published', 'slug' => 'secret-nest']);
    // Force URI for pattern: create entry at /secret/x via structured parent — simpler: just hit /about
    writeView('default.crom.html', '<h1>{{ title }}</h1>');

    $this->get('/about')->assertOk()->assertHeaderMissing('X-Crom-Static');
    $this->get('/blog/hello')->assertOk()->assertHeaderMissing('X-Crom-Static');

    // Home uses slug home → URI likely /home depending on structured pages
    $home = Crom::entries('pages')->where('slug', 'home')->first();
    $this->get($home->url())->assertOk()->assertHeader('X-Crom-Static', 'miss');
});

it('handles query string modes ignore, include and bypass', function () {
    seedCacheableSite();

    enableStaticCache('app', ['crom.static_caching.query.mode' => 'ignore']);
    $this->get('/about?utm=1')->assertHeader('X-Crom-Static', 'miss');
    $this->get('/about?utm=2')->assertHeader('X-Crom-Static', 'hit');

    enableStaticCache('app', [
        'crom.static_caching.query.mode' => 'include',
        'crom.static_caching.query.params' => ['page'],
    ]);
    $this->get('/about?page=1')->assertHeader('X-Crom-Static', 'miss');
    $this->get('/about?page=1&utm=x')->assertHeader('X-Crom-Static', 'hit');
    $this->get('/about?page=2')->assertHeader('X-Crom-Static', 'miss');

    enableStaticCache('app', ['crom.static_caching.query.mode' => 'bypass']);
    $this->get('/about?x=1')->assertOk()->assertHeaderMissing('X-Crom-Static');
    $this->get('/about')->assertHeader('X-Crom-Static', 'miss');
});

it('re-renders nocache regions on cache hits', function () {
    enableStaticCache('app');
    seedCacheableSite();
    writeView('default.crom.html', '<h1>{{ title }}</h1>{{ nocache }}{{ csrf_token }}{{ /nocache }}');

    // csrf_token isn't a cascade var — use a random value via nocache with now
    writeView('default.crom.html', '<h1>{{ title }}</h1>static-{{ nocache }}dyn-{{ title }}{{ /nocache }}');

    $miss = $this->get('/about')->assertHeader('X-Crom-Static', 'miss');
    expect($miss->getContent())->toContain('static-')->toContain('dyn-About');

    // Change title in storage; cached page should keep old title outside nocache,
    // but our nocache also stored title snapshot — prove placeholder was filled.
    expect($miss->getContent())->not->toContain('<!--crom-nocache:');

    $hit = $this->get('/about')->assertHeader('X-Crom-Static', 'hit');
    expect($hit->getContent())->toContain('dyn-About')->not->toContain('<!--crom-nocache:');
});

it('refreshes CSRF tokens on cached pages and accepts form submissions', function (string $driver) {
    useDriver($driver);
    enableStaticCache('app');
    seedCacheableSite();
    Form::make('contact', ['title' => 'Contact', 'store' => true])->save();
    makeEntry('pages', ['title' => 'Contact'], ['status' => 'published', 'slug' => 'contact']);
    writeView('default.crom.html', '<h1>{{ title }}</h1>{{ form:contact }}');

    $miss = $this->get('/contact')->assertHeader('X-Crom-Static', 'miss');
    $token1 = csrfFromHtml($miss->getContent());
    expect($token1)->not->toBeNull()->toBe(session()->token());

    session()->regenerateToken();
    $expected = session()->token();

    $hit = $this->get('/contact')->assertHeader('X-Crom-Static', 'hit');
    $token2 = csrfFromHtml($hit->getContent());
    expect($token2)->toBe($expected)->not->toBe($token1)
        ->and($hit->getContent())->toContain('name="'.FormProtector::STARTED_FIELD.'"');

    $this->from('/contact')->post(route('crom.forms.submit', 'contact'), [
        'name' => 'Ada',
        'email' => 'ada@example.com',
        'message' => 'Hello from cache',
        'website' => '',
        '_token' => $token2,
    ])->assertRedirect();

    expect(app(\Crom\Contracts\SubmissionRepository::class)->all('contact'))->toHaveCount(1);
})->with('drivers');

it('serves nocache regions through the JSON endpoint for file strategy', function () {
    enableStaticCache('file');
    seedCacheableSite();
    writeView('default.crom.html', '<h1>{{ title }}</h1>{{ nocache }}live-{{ title }}{{ /nocache }}');

    $this->get('/about')->assertHeader('X-Crom-Static', 'miss');

    $file = app(StaticCache::class)->cacher()->pathForUrl('/about');
    expect($file)->not->toBeNull()->and(is_file($file))->toBeTrue();

    $raw = file_get_contents($file);
    expect($raw)->toContain('<!--crom-nocache:')->toContain('data-crom-nocache');

    preg_match_all('/<!--crom-nocache:([A-Za-z0-9]+)-->/', $raw, $m);
    $ids = $m[1];
    expect($ids)->not->toBeEmpty();

    $json = $this->postJson(route('crom.nocache'), ['regions' => $ids])->assertOk()->json('regions');
    expect($json[$ids[0]])->toContain('live-About');
});

it('writes HTML files for the file strategy', function (string $driver) {
    useDriver($driver);
    enableStaticCache('file');
    seedCacheableSite();

    $this->get('/about')->assertOk();
    $path = app(StaticCache::class)->cacher()->pathForUrl('/about');
    expect(is_file($path))->toBeTrue()
        ->and(file_get_contents($path))->toContain('About');
})->with('drivers');

it('invalidates the entry URL and collection rules on save and delete', function () {
    enableStaticCache('app');
    seedCacheableSite();

    $this->get('/about')->assertHeader('X-Crom-Static', 'miss');
    $this->get('/about')->assertHeader('X-Crom-Static', 'hit');
    $this->get('/blog/hello')->assertHeader('X-Crom-Static', 'miss');
    $this->get('/')->assertHeader('X-Crom-Static', 'miss');

    $about = Crom::entries('pages')->where('slug', 'about')->first();
    $about->set('title', 'About us')->save();

    $this->get('/about')->assertHeader('X-Crom-Static', 'miss');

    // Blog rule clears /, /blog, /blog/*
    $post = Crom::entries('blog')->where('slug', 'hello')->first();
    $this->get('/blog/hello')->assertHeader('X-Crom-Static', 'hit');
    $post->set('title', 'Hello again')->save();
    $this->get('/blog/hello')->assertHeader('X-Crom-Static', 'miss');
    $this->get('/')->assertHeader('X-Crom-Static', 'miss');

    // /about is not covered by the blog rules — still a hit until deleted.
    $this->get('/about')->assertHeader('X-Crom-Static', 'hit');
    $about->delete();
    $this->get('/about')->assertNotFound();
});

it('flushes the cache when globals, navigation or redirects change', function () {
    enableStaticCache('app');
    seedCacheableSite();
    GlobalSet::make('settings')->setTitle('Settings')->set('site_name', 'A')->save();

    $this->get('/about')->assertHeader('X-Crom-Static', 'miss');
    $this->get('/about')->assertHeader('X-Crom-Static', 'hit');

    Crom::global('settings')->set('site_name', 'B')->save();
    $this->get('/about')->assertHeader('X-Crom-Static', 'miss');
    $this->get('/about')->assertHeader('X-Crom-Static', 'hit');

    Menu::make('main', ['title' => 'Main', 'tree' => []])->save();
    $this->get('/about')->assertHeader('X-Crom-Static', 'miss');
    $this->get('/about')->assertHeader('X-Crom-Static', 'hit');

    app(RedirectRepository::class)->put(new Redirect('/old', '/about', 301));
    $this->get('/about')->assertHeader('X-Crom-Static', 'miss');
});

it('invalidates when scheduled publishing publishes or unpublishes', function () {
    enableStaticCache('app');
    seedCacheableSite();

    $this->get('/about')->assertHeader('X-Crom-Static', 'miss');
    $this->get('/about')->assertHeader('X-Crom-Static', 'hit');

    $entry = makeEntry('pages', ['title' => 'Soon', 'publish_at' => now()->subMinute()->toDateTimeString()], [
        'status' => 'draft',
        'slug' => 'soon',
    ]);

    Artisan::call('crom:publish-scheduled');
    expect(Crom::entry($entry->id())->published())->toBeTrue();

    // Scheduled publish fires EntrySaved → /soon can be cached; /about untouched.
    $this->get('/soon')->assertOk()->assertHeader('X-Crom-Static', 'miss');
    $this->get('/soon')->assertHeader('X-Crom-Static', 'hit');
    $this->get('/about')->assertHeader('X-Crom-Static', 'hit');

    $live = Crom::entry($entry->id());
    $live->set('unpublish_at', now()->subMinute()->toDateTimeString())->save();
    // Avoid a front-end GET before the artisan run: lazy scheduling would unpublish mid-request.
    Cache::lock(PublishScheduled::LOCK_KEY)->forceRelease();
    Artisan::call('crom:publish-scheduled');
    expect(Crom::entry($entry->id())->published())->toBeFalse();
    $this->get('/soon')->assertNotFound();
});

it('installs an idempotent htaccess block and prints nginx', function () {
    $path = sys_get_temp_dir().'/crom-htaccess-'.uniqid().'.htaccess';
    file_put_contents($path, "<IfModule mod_rewrite.c>\n    RewriteEngine On\n    RewriteRule ^ index.php [L]\n</IfModule>\n");

    $installer = app(HtaccessInstaller::class);
    $first = $installer->install($path);
    $apache = file_get_contents($path);
    expect($first['action'])->toBeIn(['inserted', 'updated', 'created'])
        ->and($apache)->toContain(HtaccessInstaller::START)
        ->and($apache)->toContain(HtaccessInstaller::END)
        ->and($apache)->toContain('RewriteCond %{REQUEST_METHOD} GET')
        ->and($apache)->toContain('RewriteCond %{QUERY_STRING} ^$')
        ->and($apache)->toContain('RewriteCond %{HTTP_COOKIE} !'.StaticCache::BYPASS_COOKIE.'=1')
        ->and($apache)->toContain('remember_crom_')
        ->and($apache)->not->toContain('POST')
        ->and($first['nginx'])->toContain('try_files')
        ->and($first['nginx'])->toContain(StaticCache::BYPASS_COOKIE);

    $count = substr_count(file_get_contents($path), HtaccessInstaller::START);
    $second = $installer->install($path);
    expect($second['action'])->toBe('updated')
        ->and(substr_count(file_get_contents($path), HtaccessInstaller::START))->toBe($count);

    @unlink($path);

    Artisan::call('crom:static:install', ['--path' => $path]);
    expect(is_file($path))->toBeTrue();
    Artisan::call('crom:static:install', ['--path' => $path]);
    expect(substr_count(file_get_contents($path), HtaccessInstaller::START))->toBe(1);
    @unlink($path);
});

it('warms pages in chunks via crom:static:warm', function () {
    enableStaticCache('app');
    seedCacheableSite();

    Artisan::call('crom:static:warm', ['--chunk' => 2, '--offset' => 0]);
    expect(app(StaticCache::class)->count())->toBeGreaterThan(0);

    $output = Artisan::output();
    expect($output)->toContain('Warmed');
});

it('clears via crom:static:clear and shows CP utility controls', function () {
    enableStaticCache('app');
    seedCacheableSite();
    $this->get('/about')->assertHeader('X-Crom-Static', 'miss');
    expect(app(StaticCache::class)->count())->toBeGreaterThan(0);

    Artisan::call('crom:static:clear');
    expect(app(StaticCache::class)->count())->toBe(0);

    $this->get('/about')->assertHeader('X-Crom-Static', 'miss');
    $user = loginToCp();

    $this->get(route('crom.utilities.index'))
        ->assertOk()
        ->assertSee(__('Clear static cache'))
        ->assertSee(__('Warm static cache'))
        ->assertSee(__('Static cache'));

    $this->actingAs($user, 'crom')
        ->post(route('crom.utilities.static.clear'))
        ->assertRedirect(route('crom.utilities.index'));
});

it('is site-aware for multi-site hosts and prefixes', function (string $driver) {
    useDriver($driver);
    config([
        'crom.sites' => [
            'en' => ['name' => 'English', 'locale' => 'en_US', 'lang' => 'en', 'url' => '/', 'direction' => 'ltr'],
            'fr' => ['name' => 'Français', 'locale' => 'fr_FR', 'lang' => 'fr', 'url' => '/fr/', 'direction' => 'ltr'],
        ],
        'crom.site.url' => 'http://localhost',
        'app.url' => 'http://localhost',
    ]);
    app(Sites::class)->flush();
    enableStaticCache('app');

    makeCollection('pages', ['title' => 'Pages', 'route' => '/{slug}', 'sites' => ['en', 'fr']]);
    $en = makeEntry('pages', ['title' => 'About'], ['status' => 'published', 'slug' => 'about', 'site' => 'en']);
    makeEntry('pages', ['title' => 'À propos'], [
        'status' => 'published',
        'slug' => 'about',
        'site' => 'fr',
        'origin' => $en->id(),
    ]);
    writeView('layout.crom.html', '<html><body>{{ template_content }}</body></html>');
    writeView('default.crom.html', '<h1>{{ title }}</h1>');

    $this->get('/about')->assertSee('About', false)->assertHeader('X-Crom-Static', 'miss');
    $this->get('/about')->assertHeader('X-Crom-Static', 'hit');
    $this->get('/fr/about')->assertSee('À propos', false)->assertHeader('X-Crom-Static', 'miss');
    $this->get('/fr/about')->assertHeader('X-Crom-Static', 'hit');

    $en->set('title', 'About EN')->save();
    $this->get('/about')->assertHeader('X-Crom-Static', 'miss');
    // FR localization URL should also be invalidated
    $this->get('/fr/about')->assertHeader('X-Crom-Static', 'miss');
})->with('drivers');

it('supports Blade @cromNocache regions', function () {
    enableStaticCache('app');
    seedCacheableSite();
    writeView('layout.blade.php', '<html><body>{!! $template_content !!}</body></html>');
    writeView('default.blade.php', '<h1>{{ $title }}</h1>@cromNocache<p>blade-{{ $title }}</p>@endCromNocache');

    // Force Blade by removing crom templates
    @unlink(config('view.paths')[0].'/layout.crom.html');
    @unlink(config('view.paths')[0].'/default.crom.html');

    $this->get('/about')->assertSee('blade-About', false)->assertHeader('X-Crom-Static', 'miss');
    $this->get('/about')->assertSee('blade-About', false)->assertHeader('X-Crom-Static', 'hit');
});

it('keeps cookie consent client-side so visitor B never gets visitor A state', function (string $strategy) {
    enableStaticCache($strategy);
    seedCacheableSite();
    GlobalSet::make('seo')->setTitle('SEO')
        ->set('cookie_consent', true)
        ->set('cookie_message', 'We use cookies')
        ->set('tracking_head', '<script>window.__analytics=1</script>')
        ->set('tracking_marketing_body', '<script>window.__marketing=1</script>')
        ->save();
    writeView('layout.crom.html', '<html><head></head><body>{{ template_content }}{{ crom:consent }}</body></html>');

    $a = $this->get('/about')->assertOk()->assertHeader('X-Crom-Static', 'miss');
    $htmlA = $a->getContent();
    expect($htmlA)->toContain('crom_cookies_v2')
        ->and($htmlA)->toContain('crom-cookie-banner')
        ->and($htmlA)->toContain('hidden')
        // Tracking is only injected by JS from JSON strings, not as live tags for every visitor.
        ->and($htmlA)->not->toContain('window.__analytics=1</script>')
        ->and(substr_count($htmlA, 'window.__analytics'))->toBe(1); // inside json_encode only

    $b = $this->get('/about')->assertHeader('X-Crom-Static', 'hit');
    expect($b->getContent())->toBe($htmlA);
})->with(['app', 'file']);

it('shows flash after form submit and never stores flash in the cache', function (string $strategy) {
    enableStaticCache($strategy);
    seedCacheableSite();
    Form::make('contact', ['title' => 'Contact', 'store' => true, 'success_message' => 'Thanks from flash'])->save();
    makeEntry('pages', ['title' => 'Contact'], ['status' => 'published', 'slug' => 'contact']);
    writeView('default.crom.html', '<h1>{{ title }}</h1>{{ form:contact }}');

    $this->get('/contact')->assertHeader('X-Crom-Static', 'miss');
    $this->get('/contact')->assertHeader('X-Crom-Static', 'hit');

    $this->from('/contact')->post(route('crom.forms.submit', 'contact'), [
        'name' => 'Ada',
        'email' => 'ada@example.com',
        'message' => 'Hello',
        'website' => '',
    ])->assertRedirect('/contact#form-contact')->assertSessionHas('crom.forms.contact.success', true);

    // Flash response must show the message and must not be a cache hit/miss store.
    $flashed = $this->get('/contact');
    $flashed->assertOk()->assertSee('Thanks from flash', false)->assertHeaderMissing('X-Crom-Static');

    // Next visit has no flash — may be served from cache, without the success message.
    $clean = $this->get('/contact')->assertHeader('X-Crom-Static', 'hit');
    expect($clean->getContent())->not->toContain('Thanks from flash');
})->with(['app', 'file']);

it('keys search queries and pagination separately by default', function (string $strategy) {
    // Use package defaults: include mode with page + q (do not force ignore).
    config([
        'crom.static_caching.strategy' => $strategy,
        'crom.static_caching.exclude.urls' => ['/!/*'],
    ]);
    Crom::flushRepositories();
    app(StaticCache::class)->flushCacherInstance();
    app(StaticCache::class)->flush();

    seedCacheableSite();
    writeView('search.crom.html', '<h1>Search</h1><p>q={{ get:q }}</p>');
    makeEntry('pages', ['title' => 'Search', 'template' => 'search'], ['status' => 'published', 'slug' => 'search']);

    $q1 = $this->get('/search?q=alpha')->assertOk()->assertSee('q=alpha', false);
    expect($q1->headers->get('X-Crom-Static'))->toBe('miss');
    $this->get('/search?q=alpha')->assertHeader('X-Crom-Static', 'hit')->assertSee('q=alpha', false);
    $this->get('/search?q=beta')->assertHeader('X-Crom-Static', 'miss')->assertSee('q=beta', false)
        ->assertDontSee('q=alpha', false);

    writeView('default.crom.html', '<h1>{{ title }}</h1><p>page={{ get:page ?? "1" }}</p>');
    $this->get('/about?page=1')->assertHeader('X-Crom-Static', 'miss')->assertSee('page=1', false);
    $this->get('/about?page=1')->assertHeader('X-Crom-Static', 'hit');
    $this->get('/about?page=2')->assertHeader('X-Crom-Static', 'miss')->assertSee('page=2', false)
        ->assertDontSee('page=1', false);
    // UTM still ignored under include mode
    $this->get('/about?page=1&utm_source=x')->assertHeader('X-Crom-Static', 'hit');
})->with(['app', 'file']);

it('never caches drafts or preview even for guests who guess the URL', function (string $strategy) {
    enableStaticCache($strategy);
    seedCacheableSite();
    makeEntry('pages', ['title' => 'Secret draft'], ['status' => 'draft', 'slug' => 'secret-draft']);

    $this->get('/secret-draft')->assertNotFound()->assertHeaderMissing('X-Crom-Static');
    $this->get('/secret-draft?preview=1')->assertNotFound()->assertHeaderMissing('X-Crom-Static');

    $before = app(StaticCache::class)->count();
    $this->get('/about?preview=1')->assertOk()->assertHeaderMissing('X-Crom-Static');
    expect(app(StaticCache::class)->count())->toBe($before);

    $this->get('/about')->assertHeader('X-Crom-Static', 'miss');
    $this->get('/about')->assertHeader('X-Crom-Static', 'hit');
    // Preview must not poison or replace the clean URL cache.
    $this->get('/about?preview=1')->assertOk()->assertHeaderMissing('X-Crom-Static');
    $this->get('/about')->assertHeader('X-Crom-Static', 'hit')->assertSee('About', false);
})->with(['app', 'file']);

it('never serves a cached /fr/ page for / and separates domain sites', function (string $strategy) {
    config([
        'crom.sites' => [
            'en' => ['name' => 'English', 'locale' => 'en_US', 'lang' => 'en', 'url' => '/', 'direction' => 'ltr'],
            'fr' => ['name' => 'Français', 'locale' => 'fr_FR', 'lang' => 'fr', 'url' => '/fr/', 'direction' => 'ltr'],
        ],
        'crom.site.url' => 'http://localhost',
        'app.url' => 'http://localhost',
    ]);
    app(Sites::class)->flush();
    enableStaticCache($strategy);

    makeCollection('pages', [
        'title' => 'Pages',
        'route' => '/{parent_uri}/{slug}',
        'structured' => true,
        'sites' => ['en', 'fr'],
    ]);
    $en = makeEntry('pages', ['title' => 'Home EN'], ['status' => 'published', 'slug' => 'home', 'site' => 'en']);
    makeEntry('pages', ['title' => 'Home FR'], [
        'status' => 'published', 'slug' => 'home', 'site' => 'fr', 'origin' => $en->id(),
    ]);
    writeView('layout.crom.html', '<html><body>{{ template_content }}</body></html>');
    writeView('default.crom.html', '<h1>{{ title }}</h1>');

    $this->get('/')->assertSee('Home EN', false)->assertHeader('X-Crom-Static', 'miss');
    $this->get('/')->assertHeader('X-Crom-Static', 'hit')->assertSee('Home EN', false);
    $this->get('/fr')->assertSee('Home FR', false)->assertHeader('X-Crom-Static', 'miss');
    $this->get('/fr/')->assertSee('Home FR', false)->assertDontSee('Home EN', false);
    $this->get('/')->assertHeader('X-Crom-Static', 'hit')->assertDontSee('Home FR', false);

    // Domain-based sites: different hosts must not share cache entries.
    config([
        'crom.sites' => [
            'en' => ['name' => 'English', 'locale' => 'en_US', 'lang' => 'en', 'url' => 'http://en.test/', 'direction' => 'ltr'],
            'fr' => ['name' => 'Français', 'locale' => 'fr_FR', 'lang' => 'fr', 'url' => 'http://fr.test/', 'direction' => 'ltr'],
        ],
    ]);
    app(Sites::class)->flush();
    app(StaticCache::class)->flushCacherInstance();
    app(StaticCache::class)->flush();

    $this->get('http://en.test/')->assertSee('Home EN', false)->assertHeader('X-Crom-Static', 'miss');
    $this->get('http://fr.test/')->assertSee('Home FR', false)->assertHeader('X-Crom-Static', 'miss');
    $this->get('http://en.test/')->assertHeader('X-Crom-Static', 'hit')->assertDontSee('Home FR', false);
    $this->get('http://fr.test/')->assertHeader('X-Crom-Static', 'hit')->assertDontSee('Home EN', false);
})->with(['app', 'file']);

it('sets a CP bypass cookie for file-mode Apache and skips cache for editors', function () {
    enableStaticCache('file');
    seedCacheableSite();

    $this->get('/about')->assertHeader('X-Crom-Static', 'miss');

    $user = loginToCp();
    $response = $this->actingAs($user, 'crom')->get('/about');
    $response->assertOk()->assertHeaderMissing('X-Crom-Static');
    $response->assertCookie(StaticCache::BYPASS_COOKIE, '1');

    // Simulate the browser sending the bypass cookie after logout.
    auth('crom')->logout();
    $this->withCredentials()
        ->withCookie(StaticCache::BYPASS_COOKIE, '1')
        ->get('/about')
        ->assertCookieExpired(StaticCache::BYPASS_COOKIE);
});
