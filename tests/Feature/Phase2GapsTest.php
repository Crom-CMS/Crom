<?php

declare(strict_types=1);

use Crom\Facades\Crom;
use Crom\Index\EntryIndex;
use Crom\Seo\SeoTags;
use Illuminate\Support\Facades\File;
use Symfony\Component\Yaml\Yaml;

beforeEach(function () {
    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true, 'blueprints' => ['post']]);
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{parent_uri}/{slug}', 'structured' => true]);
});

function writeCollectionBlueprint(string $collection, string $handle, array $fields): void
{
    $path = config('crom.paths.blueprints')."/collections/{$collection}/{$handle}.yaml";
    File::ensureDirectoryExists(dirname($path));
    File::put($path, Yaml::dump([
        'title' => ucfirst($handle),
        'tabs' => [
            'main' => [
                'title' => 'Main',
                'fields' => collect($fields)->map(fn (array $field, string $name) => [
                    'handle' => $name,
                    'field' => $field,
                ])->values()->all(),
            ],
        ],
    ]));
}

it('indexes a plain-text content body so like queries work on the file driver', function () {
    useDriver('file');
    makeEntry('blog', [
        'title' => 'Alpha',
        'content' => "Unique zebra phrase.\n\nMore markdown **here**.",
    ], ['status' => 'published', 'slug' => 'alpha', 'date' => '2026-01-01']);
    makeEntry('blog', [
        'title' => 'Bravo',
        'content' => 'Nothing special.',
    ], ['status' => 'published', 'slug' => 'bravo', 'date' => '2026-01-02']);

    $ids = Crom::entries('blog')->where('content', 'like', '%zebra%')->get()->map->id()->all();
    $record = app(EntryIndex::class)->records('blog');
    $alpha = collect($record)->first(fn ($r) => ($r['data']['title'] ?? null) === 'Alpha');

    expect($ids)->toHaveCount(1)
        ->and($alpha['data']['content'] ?? '')->toContain('Unique zebra phrase')
        ->and(strlen($alpha['data']['content']))->toBeLessThanOrEqual(EntryIndex::BODY_LIMIT);
});

it('orders numeric data fields numerically on both drivers', function (string $driver) {
    useDriver($driver);
    writeCollectionBlueprint('blog', 'post', [
        'views' => ['type' => 'integer', 'display' => 'Views'],
    ]);
    Crom::flushRepositories();

    makeEntry('blog', ['title' => 'Nine', 'views' => 9], ['status' => 'published', 'slug' => 'nine', 'date' => '2026-01-01']);
    makeEntry('blog', ['title' => 'Ten', 'views' => 10], ['status' => 'published', 'slug' => 'ten', 'date' => '2026-01-02']);
    makeEntry('blog', ['title' => 'Two', 'views' => 2], ['status' => 'published', 'slug' => 'two', 'date' => '2026-01-03']);

    $titles = Crom::entries('blog')->orderBy('views')->get()->map->get('title')->all();

    expect($titles)->toBe(['Two', 'Nine', 'Ten']);
})->with('drivers');

it('builds a richer JSON-LD graph with organization, breadcrumbs, FAQ and custom schema', function () {
    config(['crom.site.url' => 'https://example.com', 'crom.site.name' => 'Example']);
    $seo = \Crom\Content\GlobalSet::make('seo');
    $seo->set('site_name', 'Acme');
    $seo->set('organization_type', 'LocalBusiness');
    $seo->set('phone', '+1 555 0100');
    $seo->set('address', '1 Main St');
    $seo->set('opening_hours', ['Mo-Fr 09:00-17:00']);
    $seo->set('same_as', ['https://twitter.com/acme']);
    $seo->save();

    $parent = makeEntry('pages', ['title' => 'About'], ['status' => 'published', 'slug' => 'about']);
    $child = makeEntry('pages', [
        'title' => 'Team',
        'blocks' => [
            ['type' => 'faq', 'items' => [['question' => 'Why?', 'answer' => 'Because.']]],
        ],
        'seo' => ['schema' => '{"@type":"Person","name":"Ada"}'],
    ], ['status' => 'published', 'slug' => 'team', 'parent' => $parent->id()]);

    $meta = app(SeoTags::class)->meta($child);
    $graph = $meta['json_ld']['@graph'] ?? [];
    $types = collect($graph)->pluck('@type')->all();

    expect($meta['json_ld']['@context'])->toBe('https://schema.org')
        ->and($types)->toContain('LocalBusiness')
        ->and($types)->toContain('WebSite')
        ->and($types)->toContain('WebPage')
        ->and($types)->toContain('BreadcrumbList')
        ->and($types)->toContain('FAQPage')
        ->and($types)->toContain('Person');
});

it('exposes read_time, toc, currency and date helper modifiers', function () {
    expect(tpl('{{ body | read_time }}', ['body' => str_repeat('word ', 400)]))->toBe('2')
        ->and(tpl('{{ 12.5 | currency("EUR") }}'))->toContain('12')
        ->and(tpl('{{ "2000-01-01" | is_past }}'))->toBe('1')
        ->and(tpl('{{ "2099-01-01" | is_future }}'))->toBe('1')
        ->and((int) tpl('{{ "2020-01-01" | days_ago }}'))->toBeGreaterThan(100)
        ->and(tpl('{{ $t = html | toc }}{{ t.items | count }}', ['html' => '<h2>Hello World</h2><h3>Nested</h3>']))->toBe('2')
        ->and(tpl('{{ $t = html | toc }}{{ t.html | raw }}', ['html' => '<h2>Hello World</h2>']))->toContain('id="hello-world"');
});

it('ships a prebuilt starter stylesheet and category cookie consent', function () {
    expect(is_file(dirname(__DIR__, 2).'/resources/dist/starter.css'))->toBeTrue()
        ->and(file_get_contents(dirname(__DIR__, 2).'/stubs/install/views/layout.crom.html'))
        ->toContain('/vendor/crom/starter.css')
        ->not->toContain('cdn.tailwindcss.com');

    $seo = \Crom\Content\GlobalSet::make('seo');
    $seo->set('cookie_consent', true);
    $seo->set('tracking_head', '<script>window.__analytics=1</script>');
    $seo->set('tracking_marketing_body', '<script>window.__marketing=1</script>');
    $seo->save();

    $html = view('crom::components.cookie-consent')->render();

    expect($html)->toContain('crom-cookie-analytics')
        ->and($html)->toContain('crom-cookie-marketing')
        ->and($html)->toContain('crom_cookies_v2')
        ->and($html)->toContain('__analytics')
        ->and($html)->toContain('__marketing');
});
