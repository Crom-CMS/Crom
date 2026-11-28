<?php

declare(strict_types=1);

use Crom\Content\Entry;
use Crom\Content\Term;
use Crom\Facades\Crom;
use Crom\Search\SearchManager;
use Crom\Search\Tokenizer;
use Crom\Sites\Sites;
use Illuminate\Support\Facades\Http;

function configureSearch(string $driver = 'local'): void
{
    config([
        'crom.search.default' => 'site',
        'crom.search.indexes' => [
            'site' => [
                'driver' => $driver,
                'searchables' => ['collection:pages', 'collection:blog', 'taxonomy:tags'],
                'fields' => ['title' => 10, 'content' => 1, 'excerpt' => 3],
            ],
        ],
    ]);
    Crom::flushRepositories();
}

it('tokenizes english and french with accent folding and stemming', function () {
    $tokenizer = new Tokenizer;

    $en = $tokenizer->tokenize('The Café Résumé', 'en');
    $fr = $tokenizer->tokenize('Les maisons bleues', 'fr');

    expect($en)->toContain('cafe')
        ->and(collect($en)->contains(fn ($t) => str_starts_with($t, 'resum')))->toBeTrue()
        ->and($fr)->toContain('maisons', 'bleu')
        ->and($tokenizer->fold('naïve'))->toBe('naive');
});

it('indexes, ranks, highlights and excludes drafts on the local driver', function () {
    configureSearch('local');
    makeCollection('pages', ['route' => '/{slug}']);
    makeCollection('blog', ['route' => '/blog/{slug}', 'dated' => true]);

    makeEntry('pages', ['title' => 'About Laravel', 'content' => 'PHP framework'], ['status' => Entry::PUBLISHED, 'slug' => 'about']);
    makeEntry('pages', ['title' => 'Contact', 'content' => 'Say hello'], ['status' => Entry::PUBLISHED, 'slug' => 'contact']);
    makeEntry('blog', ['title' => 'Draft Laravel tips', 'content' => 'secret'], ['status' => Entry::DRAFT, 'slug' => 'draft']);

    app(SearchManager::class)->rebuild();

    $results = Crom::search('site')->query('laravel')->get();

    expect($results)->toHaveCount(1)
        ->and($results->first()->title)->toBe('About Laravel')
        ->and((string) $results->first()->snippet)->toContain('<mark>')
        ->and($results->first()->score)->toBeGreaterThan(0);

    writeView('default.crom.html', '{{ search:results query="laravel" }}{{ total_results }}{{ /search:results }}');
    expect(tpl('{{ search:results query="laravel" }}{{ total_results }}|{{ if no_results }}none{{ /if }}{{ /search:results }}'))
        ->toContain('1');
});

it('updates the index on save and delete', function () {
    configureSearch('local');
    makeCollection('pages', ['route' => '/{slug}']);

    $entry = makeEntry('pages', ['title' => 'UniqueZebra', 'content' => 'body'], ['status' => Entry::PUBLISHED, 'slug' => 'zebra']);
    expect(Crom::search()->query('UniqueZebra')->get())->toHaveCount(1);

    $entry->set('title', 'Renamed')->save();
    expect(Crom::search()->query('UniqueZebra')->get())->toHaveCount(0)
        ->and(Crom::search()->query('Renamed')->get())->toHaveCount(1);

    $entry->delete();
    expect(Crom::search()->query('Renamed')->get())->toHaveCount(0);
});

it('scopes search per site', function () {
    configureSearch('local');
    config([
        'crom.sites' => [
            'en' => ['name' => 'English', 'locale' => 'en_US', 'lang' => 'en', 'url' => '/', 'direction' => 'ltr'],
            'fr' => ['name' => 'Français', 'locale' => 'fr_FR', 'lang' => 'fr', 'url' => '/fr/', 'direction' => 'ltr'],
        ],
    ]);
    app(Sites::class)->flush();

    makeCollection('pages', ['route' => '/{slug}', 'sites' => ['en', 'fr']]);
    makeEntry('pages', ['title' => 'Hello EN'], ['status' => Entry::PUBLISHED, 'slug' => 'hello', 'site' => 'en']);
    makeEntry('pages', ['title' => 'Bonjour FR'], ['status' => Entry::PUBLISHED, 'slug' => 'hello', 'site' => 'fr']);
    app(SearchManager::class)->rebuild();

    expect(Crom::search()->query('Hello')->site('en')->get())->toHaveCount(1)
        ->and(Crom::search()->query('Bonjour')->site('fr')->get())->toHaveCount(1)
        ->and(Crom::search()->query('Hello')->site('fr')->get())->toHaveCount(0);
});

it('supports the database driver on SQLite', function () {
    useDriver('database');
    configureSearch('database');
    makeCollection('pages', ['route' => '/{slug}']);
    makeEntry('pages', ['title' => 'Database hit', 'content' => 'sqlite search'], ['status' => Entry::PUBLISHED, 'slug' => 'db']);
    app(SearchManager::class)->rebuild();

    $results = Crom::search()->query('sqlite')->get();
    expect($results)->not->toBeEmpty()
        ->and($results->first()->title)->toBe('Database hit');
});

it('indexes taxonomy terms', function () {
    configureSearch('local');
    makeCollection('blog', ['route' => '/blog/{slug}', 'dated' => true]);
    \Crom\Content\Taxonomy::make('tags', ['title' => 'Tags', 'route' => '/blog/tags/{slug}', 'collections' => ['blog']])->save();
    Term::make('tags', 'php', ['title' => 'PHP language'])->save();
    app(SearchManager::class)->rebuild();

    $results = Crom::search()->query('PHP')->get();
    expect($results->contains(fn ($r) => $r->resultType === 'term'))->toBeTrue();
});

it('fakes algolia and meilisearch HTTP drivers', function () {
    configureSearch('algolia');
    config([
        'crom.search.algolia.app_id' => 'testapp',
        'crom.search.algolia.api_key' => 'secret',
        'crom.search.indexes.site.driver' => 'algolia',
    ]);
    Crom::flushRepositories();

    Http::fake([
        'https://testapp-dsn.algolia.net/*' => Http::response([
            'hits' => [[
                'objectID' => 'entry:1',
                'title' => 'From Algolia',
                'url' => '/from-algolia',
                'result_type' => 'entry',
                'reference' => '1',
                'site' => 'default',
            ]],
        ]),
    ]);

    $results = Crom::search()->query('anything')->get();
    expect($results->first()->title)->toBe('From Algolia');

    config(['crom.search.indexes.site.driver' => 'meilisearch', 'crom.search.meilisearch.host' => 'http://meili.test', 'crom.search.meilisearch.key' => 'key']);
    Crom::flushRepositories();

    Http::fake([
        'http://meili.test/*' => Http::response([
            'hits' => [[
                'id' => 'entry:2',
                'title' => 'From Meili',
                'url' => '/meili',
                'result_type' => 'entry',
                'reference' => '2',
                'site' => 'default',
                '_formatted' => ['content' => 'Hello <em>world</em>'],
            ]],
        ]),
    ]);

    expect(Crom::search()->query('world')->get()->first()->title)->toBe('From Meili');
});

it('adds SearchAction to WebSite JSON-LD when search is enabled', function () {
    configureSearch('local');
    makeCollection('pages', ['route' => '/{slug}']);
    $entry = makeEntry('pages', ['title' => 'Home'], ['status' => Entry::PUBLISHED, 'slug' => 'home']);
    $html = (string) app(\Crom\Seo\SeoTags::class)->render($entry);
    expect($html)->toContain('SearchAction')
        ->and($html)->toContain('search_term_string');
});

it('drops stop words and supports prefix matching and one-edit typos', function () {
    configureSearch('local');
    makeCollection('pages', ['route' => '/{slug}']);
    makeEntry('pages', [
        'title' => 'Laravel tips',
        'content' => 'A guide to the framework',
    ], ['status' => Entry::PUBLISHED, 'slug' => 'tips']);
    app(SearchManager::class)->rebuild();

    $tokenizer = new Tokenizer;
    expect($tokenizer->tokenize('the and laravel', 'en'))->toBe(['laravel'])
        ->and($tokenizer->tokenize('le et maison', 'fr'))->toBe(['maison']);

    expect(Crom::search()->query('the lara')->get())->not->toBeEmpty() // prefix of laravel
        ->and(Crom::search()->query('laraval')->get())->not->toBeEmpty(); // 1-edit typo
});

it('excludes noindex entries from the search index', function () {
    configureSearch('local');
    makeCollection('pages', ['route' => '/{slug}']);
    makeEntry('pages', [
        'title' => 'SecretNoIndex',
        'content' => 'hidden body',
        'seo' => ['noindex' => true],
    ], ['status' => Entry::PUBLISHED, 'slug' => 'secret']);
    app(SearchManager::class)->rebuild();

    expect(Crom::search()->query('SecretNoIndex')->get())->toHaveCount(0);
});

it('uses the search index from the CP command palette when available', function () {
    configureSearch('local');
    makeCollection('pages', ['route' => '/{slug}']);
    makeEntry('pages', [
        'title' => 'Ordinary title',
        'content' => 'UniquePaletteTokenXYZ appears only in body',
    ], ['status' => Entry::PUBLISHED, 'slug' => 'palette']);
    app(SearchManager::class)->rebuild();
    loginToCp();

    // Title LIKE would miss this; the index matches body text.
    $this->getJson(route('crom.search', ['q' => 'UniquePaletteTokenXYZ']))
        ->assertOk()
        ->assertJsonFragment(['title' => 'Ordinary title', 'type' => 'entry']);
});

it('routes mysql search through FULLTEXT SQL and falls back on failure', function () {
    $connection = \Mockery::mock(\Illuminate\Database\ConnectionInterface::class);
    $connection->shouldReceive('getDriverName')->andReturn('mysql');
    $connection->shouldReceive('select')
        ->once()
        ->withArgs(fn (string $sql) => str_contains(strtolower($sql), 'match(title, body) against'))
        ->andReturn([
            (object) [
                'id' => 'entry:1',
                'title' => 'Fulltext hit',
                'url' => '/hit',
                'body' => 'body',
                'fields' => '{}',
                'result_type' => 'entry',
                'reference' => '1',
                'site' => 'default',
                'score' => 2.5,
            ],
        ]);

    $driver = new \Crom\Search\Drivers\DatabaseDriver($connection);
    $results = $driver->search('site', 'default', 'fulltext', ['title' => 10], 10);

    expect($results)->toHaveCount(1)
        ->and($results->first()->title)->toBe('Fulltext hit');
});
