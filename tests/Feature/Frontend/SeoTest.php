<?php

use Crom\Content\GlobalSet;
use Crom\Contracts\AssetRepository;
use Crom\Seo\SeoTags;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    config(['crom.site.url' => 'https://example.com', 'crom.site.name' => 'Example']);
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{parent_uri}/{slug}', 'structured' => true]);
    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true]);
});

function seoGlobal(array $values): void
{
    $global = GlobalSet::make('seo');

    foreach ($values as $key => $value) {
        $global->set($key, $value);
    }

    $global->save();
}

function xmlLocs(SimpleXMLElement $nodes): array
{
    $locs = [];

    foreach ($nodes as $node) {
        $locs[] = (string) $node->loc;
    }

    return $locs;
}

it('renders title, description, canonical, Open Graph and Twitter tags', function (string $driver) {
    useDriver($driver);
    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true]);
    $image = app(AssetRepository::class)->upload(UploadedFile::fake()->image('cover.jpg', 1200, 630), '');
    $image->set('alt', 'A cover')->save();
    seoGlobal(['site_name' => 'Moonbase', 'title_pattern' => '{title} — {site_name}', 'twitter_handle' => 'moonbase', 'google_verification' => 'g-123']);

    $post = makeEntry('blog', [
        'title' => 'Hello "world"',
        'seo' => ['description' => 'A first post.', 'image' => 'cover.jpg'],
    ], ['status' => 'published', 'slug' => 'hello', 'date' => '2025-03-01']);

    $html = (string) app(SeoTags::class)->render($post);

    expect($html)
        ->toContain('<title>Hello &quot;world&quot; — Moonbase</title>')
        ->toContain('<meta name="description" content="A first post.">')
        ->toContain('<link rel="canonical" href="https://example.com/blog/hello">')
        ->toContain('<meta name="google-site-verification" content="g-123">')
        ->toContain('<meta property="og:type" content="article">')
        ->toContain('<meta property="og:title" content="Hello &quot;world&quot;">')
        ->toContain('<meta property="og:site_name" content="Moonbase">')
        ->toContain('<meta property="og:url" content="https://example.com/blog/hello">')
        ->toContain('<meta property="og:image" content="https://example.com'.$image->url().'">')
        ->toContain('<meta property="og:image:width" content="1200">')
        ->toContain('<meta property="og:image:alt" content="A cover">')
        ->toContain('<meta property="article:published_time" content="2025-03-01T00:00:00')
        ->toContain('<meta name="twitter:card" content="summary_large_image">')
        ->toContain('<meta name="twitter:site" content="@moonbase">')
        ->not->toContain('name="robots"');
})->with('drivers');

it('uses SEO overrides and global fallbacks', function () {
    seoGlobal(['description' => 'Default description', 'image' => 'missing.jpg']);

    $page = makeEntry('pages', [
        'title' => 'About',
        'seo' => ['title' => 'About us', 'canonical' => 'https://other.example/about', 'noindex' => true, 'nofollow' => true],
    ], ['status' => 'published', 'slug' => 'about']);

    $meta = app(SeoTags::class)->meta($page);

    expect($meta['title'])->toBe('About us | Example')
        ->and($meta['description'])->toBe('Default description')
        ->and($meta['canonical'])->toBe('https://other.example/about')
        ->and($meta['robots'])->toBe('noindex, nofollow')
        ->and($meta['image'])->toBeNull()
        ->and($meta['og']['og:type'])->toBe('website')
        // Generated OG image fills og:image when no SEO/featured asset exists.
        ->and($meta['image_url'])->toContain('/!/crom/og/')
        ->and($meta['twitter']['twitter:card'])->toBe('summary_large_image');
});

it('falls back to the excerpt for the description', function () {
    seoGlobal(['description' => 'Default description']);
    $post = makeEntry('blog', ['title' => 'Post', 'excerpt' => 'Short summary.'], ['status' => 'published', 'slug' => 'post', 'date' => '2025-01-01']);

    expect(app(SeoTags::class)->meta($post)['description'])->toBe('Short summary.');
});

it('uses the site name alone for the home page and pages without an entry', function () {
    $home = makeEntry('pages', ['title' => 'Home'], ['status' => 'published', 'slug' => 'home']);

    expect(app(SeoTags::class)->meta($home)['title'])->toBe('Example')
        ->and(app(SeoTags::class)->meta(null)['title'])->toBe('Example')
        ->and(app(SeoTags::class)->meta(null)['canonical'])->toBeNull();
});

it('adds noindex to every page when the site discourages search engines', function () {
    seoGlobal(['noindex_site' => true]);
    $page = makeEntry('pages', ['title' => 'About'], ['status' => 'published', 'slug' => 'about']);

    expect((string) app(SeoTags::class)->render($page))->toContain('<meta name="robots" content="noindex, nofollow">');
});

it('outputs the same tags from Blade and Crom templates on the front end', function () {
    makeEntry('blog', ['title' => 'Hello', 'seo' => ['description' => 'Hi.']], ['status' => 'published', 'slug' => 'hello', 'date' => '2025-03-01']);

    writeView('layout.blade.php', '<head>@cromSeo</head>{{ $template_content }}');
    writeView('default.blade.php', '<h1>{{ $title }}</h1>');
    $blade = $this->get('/blog/hello')->assertOk()->getContent();

    unlink(config('view.paths')[0].'/layout.blade.php');
    writeView('layout.crom.html', '<head>{{ crom:seo }}</head>{{ template_content }}');
    $crom = $this->get('/blog/hello')->assertOk()->getContent();

    expect($blade)->toContain('<meta property="og:description" content="Hi.">')
        ->and($crom)->toBe($blade);
});

it('serves a sitemap of published, indexable entries', function (string $driver) {
    useDriver($driver);
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{parent_uri}/{slug}', 'structured' => true]);
    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true]);
    makeCollection('snippets', ['title' => 'Snippets']);

    makeEntry('pages', ['title' => 'Home'], ['status' => 'published', 'slug' => 'home']);
    makeEntry('blog', ['title' => 'Post', 'seo' => ['changefreq' => 'weekly', 'priority' => '0.8']], ['status' => 'published', 'slug' => 'post', 'date' => '2025-01-01']);
    makeEntry('blog', ['title' => 'Draft'], ['slug' => 'draft', 'date' => '2025-01-02']);
    makeEntry('blog', ['title' => 'Hidden', 'seo' => ['noindex' => true]], ['status' => 'published', 'slug' => 'hidden', 'date' => '2025-01-03']);
    makeEntry('blog', ['title' => 'Excluded', 'seo' => ['sitemap_exclude' => true]], ['status' => 'published', 'slug' => 'excluded', 'date' => '2025-01-04']);
    makeEntry('snippets', ['title' => 'Snippet'], ['status' => 'published', 'slug' => 'snippet']);

    $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
    $xml = simplexml_load_string($response->getContent());

    expect($xml->getName())->toBe('urlset')
        ->and(xmlLocs($xml->url))
        ->toEqualCanonicalizing(['https://example.com/', 'https://example.com/blog/post'])
        ->and($response->getContent())->toContain('<changefreq>weekly</changefreq>')
        ->toContain('<priority>0.8</priority>')
        ->toContain('<lastmod>');
})->with('drivers');

it('splits the sitemap into an index when a collection is too large', function () {
    config(['crom.seo.sitemap_per_file' => 2]);

    foreach (range(1, 5) as $i) {
        makeEntry('blog', ['title' => "Post $i"], ['status' => 'published', 'slug' => "post-$i", 'date' => "2025-01-0$i"]);
    }
    makeEntry('pages', ['title' => 'About'], ['status' => 'published', 'slug' => 'about']);

    $index = simplexml_load_string($this->get('/sitemap.xml')->assertOk()->getContent());

    expect($index->getName())->toBe('sitemapindex')
        ->and(xmlLocs($index->sitemap))->toBe([
            'https://example.com/sitemaps/blog/1.xml',
            'https://example.com/sitemaps/blog/2.xml',
            'https://example.com/sitemaps/blog/3.xml',
            'https://example.com/sitemaps/pages/1.xml',
        ]);

    $page = simplexml_load_string($this->get('/sitemaps/blog/3.xml')->assertOk()->getContent());
    expect(count($page->url))->toBe(1);

    $this->get('/sitemaps/blog/4.xml')->assertNotFound();
    $this->get('/sitemaps/nope/1.xml')->assertNotFound();
});

it('serves robots.txt from the seo global', function () {
    $this->get('/robots.txt')->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSeeText("User-agent: *\nDisallow:\n\nSitemap: https://example.com/sitemap.xml", false);

    seoGlobal(['robots' => "User-agent: *\r\nDisallow: /private"]);
    expect($this->get('/robots.txt')->getContent())->toBe("User-agent: *\nDisallow: /private\n");

    seoGlobal(['robots' => "User-agent: *\r\nDisallow: /private", 'noindex_site' => true]);
    expect($this->get('/robots.txt')->getContent())->toBe("User-agent: *\nDisallow: /\n");
});

it('can disable the sitemap and robots.txt routes', function () {
    config(['crom.seo.sitemap' => false, 'crom.seo.robots' => false]);
    app('router')->setRoutes(new RouteCollection);
    require __DIR__.'/../../../routes/web.php';

    $this->get('/robots.txt')->assertNotFound();
    $this->get('/sitemap.xml')->assertNotFound();
});
