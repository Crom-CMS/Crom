<?php

declare(strict_types=1);

use Crom\Contracts\AssetRepository;
use Crom\Facades\Crom;
use Crom\Seo\SeoTags;
use Crom\Seo\SocialImage\SocialImageGenerator;
use Crom\Seo\SocialImage\SocialImageService;
use Crom\Seo\SocialImage\TextLayout;
use Crom\StaticCaching\StaticCache;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    if (! extension_loaded('gd') || ! function_exists('imagettftext')) {
        $this->markTestSkipped('GD + FreeType required for social images.');
    }

    Storage::fake('public');
    config([
        'crom.seo.og_cache_path' => storage_path('framework/testing/og-'.uniqid()),
        'crom.seo.og_image_order' => ['seo_image', 'featured', 'generated', 'default'],
        'crom.site.url' => 'https://example.com',
    ]);

    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true]);
    writeView('layout.crom.html', '{{ template_content }}');
    writeView('default.crom.html', '<h1>{{ title }}</h1>{{ crom:seo }}');
});

it('generates a 1200x630 png with wrapping and french accents', function () {
    $generator = app(SocialImageGenerator::class);
    $title = 'Café déjà vu — été français avec un titre très long qui doit passer à la ligne correctement';
    $png = $generator->render($title, [
        'background_color' => '#0f172a',
        'background_image' => null,
        'logo' => null,
        'title_size' => 48,
        'title_color' => '#ffffff',
        'padding' => 64,
        'show_entry_image' => false,
    ]);

    expect($png)->not->toBeEmpty();
    $info = getimagesizefromstring($png);
    expect($info[0])->toBe(1200)
        ->and($info[1])->toBe(630)
        ->and($info['mime'])->toBe('image/png');

    $layout = app(TextLayout::class);
    $font = $generator->fontPath('Inter-Regular.ttf');
    $lines = $layout->wrap($title, $font, 48, 1000);
    expect(count($lines))->toBeGreaterThan(1);
});

it('caches og images and regenerates when forced after invalidation', function () {
    $entry = makeEntry('blog', ['title' => 'Hello OG'], ['status' => 'published', 'slug' => 'hello-og']);
    $service = app(SocialImageService::class);

    $path = $service->ensureEntry($entry);
    expect(is_file($path))->toBeTrue();
    $mtime = filemtime($path);

    expect($service->ensureEntry($entry))->toBe($path)
        ->and(filemtime($path))->toBe($mtime);

    event(new \Crom\Events\EntrySaved($entry));
    expect(is_file($path))->toBeFalse();

    $path2 = $service->ensureEntry($entry);
    expect(is_file($path2))->toBeTrue();
});

it('serves the og url and uses generated image in the fallback order', function () {
    $entry = makeEntry('blog', ['title' => 'Social'], ['status' => 'published', 'slug' => 'social']);
    $site = $entry->site() ?: 'default';

    $response = $this->get('/!/crom/og/'.$site.'/'.$entry->id().'.png');
    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('image/png');

    $meta = app(SeoTags::class)->meta($entry);
    expect($meta['image_url'])->toContain('/!/crom/og/')
        ->and($meta['og']['og:image:width'])->toBe('1200');
});

it('respects configurable image order preferring seo image over generated', function () {
    $image = app(AssetRepository::class)->upload(UploadedFile::fake()->image('cover.jpg', 800, 600), '');
    $entry = makeEntry('blog', [
        'title' => 'Has cover',
        'seo' => ['image' => $image->path()],
    ], ['status' => 'published', 'slug' => 'has-cover']);

    $meta = app(SeoTags::class)->meta($entry);
    expect($meta['image_url'])->toContain($image->path())
        ->and($meta['image_url'])->not->toContain('/!/crom/og/');
});

it('invalidates the og disk cache when the entry is saved', function () {
    config(['crom.static_caching.strategy' => 'app']);
    Crom::flushRepositories();
    app(StaticCache::class)->flushCacherInstance();

    $entry = makeEntry('blog', ['title' => 'Cached OG'], ['status' => 'published', 'slug' => 'cached-og']);
    $service = app(SocialImageService::class);
    $service->ensureEntry($entry);
    expect(is_file($service->cachePathForEntry($entry)))->toBeTrue();

    event(new \Crom\Events\EntrySaved($entry));
    expect(is_file($service->cachePathForEntry($entry)))->toBeFalse();
});

it('applies an rtl-safe fallback without blanking the canvas', function () {
    $generator = app(SocialImageGenerator::class);
    $png = $generator->render('مرحبا بالعالم Hello', [
        'background_color' => '#111827',
        'background_image' => null,
        'logo' => null,
        'title_size' => 40,
        'title_color' => '#ffffff',
        'padding' => 48,
        'show_entry_image' => false,
    ]);
    $info = getimagesizefromstring($png);
    expect($info[0])->toBe(1200)->and($info[1])->toBe(630);
});
