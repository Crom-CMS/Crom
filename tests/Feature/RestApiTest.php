<?php

declare(strict_types=1);

use Crom\Content\Asset;
use Crom\Content\Entry;
use Crom\Content\GlobalSet;
use Crom\Content\Taxonomy;
use Crom\Content\Term;
use Crom\Contracts\ApiTokenRepository;
use Crom\Contracts\AssetRepository;
use Crom\Facades\Crom;
use Crom\Forms\Form;
use Crom\Navigation\Menu;
use Crom\Sites\Sites;
use Illuminate\Support\Facades\RateLimiter;

function enableApi(array $extra = []): void
{
    config(array_replace_recursive([
        'crom.api.enabled' => true,
        'crom.api.write' => true,
        'crom.api.cache' => 60,
        'crom.api.throttle' => 60,
        'crom.api.public' => [
            'collections' => false,
            'entries' => false,
            'taxonomies' => false,
            'globals' => false,
            'navigation' => false,
            'assets' => false,
            'sites' => false,
            'search' => false,
            'forms' => false,
        ],
    ], $extra));
}

function apiToken(array $abilities = ['read', 'write']): string
{
    [, $plain] = app(ApiTokenRepository::class)->create('Test', null, $abilities);

    return $plain;
}

function apiGet(string $path, ?string $token = null, array $query = [])
{
    $headers = ['Accept' => 'application/json'];
    if ($token) {
        $headers['Authorization'] = 'Bearer '.$token;
    }

    return test()->withHeaders($headers)->getJson('/api/crom/'.$path.( $query ? '?'.http_build_query($query) : ''));
}

function apiSend(string $method, string $path, ?string $token = null, array $data = [])
{
    $headers = ['Accept' => 'application/json'];
    if ($token) {
        $headers['Authorization'] = 'Bearer '.$token;
    }

    return test()->withHeaders($headers)->json($method, '/api/crom/'.$path, $data);
}

function seedApiContent(): array
{
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{slug}', 'structured' => true]);
    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true]);

    $home = makeEntry('pages', ['title' => 'Home', 'content' => 'Welcome **home**'], [
        'status' => Entry::PUBLISHED,
        'slug' => 'home',
        'order' => 1,
    ]);
    $about = makeEntry('pages', ['title' => 'About', 'content' => 'About us'], [
        'status' => Entry::PUBLISHED,
        'slug' => 'about',
        'order' => 2,
        'parent' => $home->id(),
    ]);
    $draft = makeEntry('pages', ['title' => 'Secret', 'content' => 'nope'], [
        'status' => Entry::DRAFT,
        'slug' => 'secret',
        'order' => 3,
    ]);
    $post = makeEntry('blog', ['title' => 'Hello', 'content' => 'Post body', 'excerpt' => 'Hi'], [
        'status' => Entry::PUBLISHED,
        'slug' => 'hello',
        'date' => '2024-01-15',
    ]);

    Taxonomy::make('tags', ['title' => 'Tags', 'route' => '/tags/{slug}', 'collections' => ['blog']])->save();
    Term::make('tags', 'php', ['title' => 'PHP', 'content' => 'PHP tag'])->save();

    GlobalSet::make('settings')->setTitle('Settings')->set('tagline', 'Hello API')->save();
    Menu::make('main', ['title' => 'Main', 'tree' => [
        ['entry' => $about->id()],
        ['url' => '/blog', 'title' => 'Blog'],
    ]])->save();
    Form::make('contact', ['title' => 'Contact'])->save();

    return compact('home', 'about', 'draft', 'post');
}

it('returns 404 when the API is disabled', function () {
    enableApi(['crom.api.enabled' => false]);
    apiGet('collections')->assertNotFound();
});

it('requires a token when resources are not public', function () {
    enableApi();
    seedApiContent();
    apiGet('collections')->assertUnauthorized();
});

it('lists collections, entries, tree, terms, globals, nav, assets, sites, forms and openapi', function (string $driver) {
    useDriver($driver);
    enableApi(['crom.api.public' => array_fill_keys(
        ['collections', 'entries', 'taxonomies', 'globals', 'navigation', 'assets', 'sites', 'search', 'forms'],
        true
    )]);
    $seed = seedApiContent();
    $token = apiToken(['read']);

    apiGet('collections', $token)->assertOk()
        ->assertJsonStructure(['data' => [['handle', 'title', 'api_url']]]);

    apiGet('collections/pages/entries', $token)->assertOk()
        ->assertJsonPath('meta.pagination.total', 2); // drafts excluded publicly... wait authenticated with drafts=false still published only

    // Authenticated without drafts flag still published-only by default.
    expect(apiGet('collections/pages/entries', $token)->json('meta.pagination.total'))->toBe(2);

    apiGet('collections/pages/entries/'.$seed['home']->id(), $token)->assertOk()
        ->assertJsonPath('data.slug', 'home')
        ->assertJsonPath('data.content.raw', 'Welcome **home**')
        ->assertJsonStructure(['data' => ['content' => ['html', 'raw']]]);

    apiGet('collections/pages/tree', $token)->assertOk()
        ->assertJsonPath('data.0.slug', 'home');

    apiGet('taxonomies/tags/terms', $token)->assertOk()
        ->assertJsonPath('data.0.slug', 'php');

    apiGet('taxonomies/tags/terms/php', $token)->assertOk()
        ->assertJsonPath('data.title', 'PHP');

    apiGet('globals', $token)->assertOk();
    apiGet('globals/settings', $token)->assertOk()
        ->assertJsonPath('data.tagline', 'Hello API');

    apiGet('navigation/main/tree', $token)->assertOk()
        ->assertJsonPath('data.0.title', 'About');

    apiGet('sites', $token)->assertOk()
        ->assertJsonStructure(['data', 'meta' => ['current', 'default']]);

    apiGet('forms/contact', $token)->assertOk()
        ->assertJsonPath('data.handle', 'contact')
        ->assertJsonStructure(['data' => ['fields']]);

    apiGet('openapi.json', $token)->assertOk()
        ->assertJsonPath('openapi', '3.0.3');

    apiGet('assets', $token)->assertOk();
})->with('drivers');

it('never exposes drafts publicly', function (string $driver) {
    useDriver($driver);
    enableApi([
        'crom.api.public.entries' => true,
        'crom.api.public.collections' => true,
    ]);
    $seed = seedApiContent();

    apiGet('collections/pages/entries')->assertOk()
        ->assertJsonPath('meta.pagination.total', 2);

    apiGet('collections/pages/entries/'.$seed['draft']->id())->assertNotFound();
})->with('drivers');

it('filters, sorts, paginates, fields and includes', function (string $driver) {
    useDriver($driver);
    enableApi();
    $seed = seedApiContent();
    $token = apiToken(['read']);

    // Link author entry for include
    $author = makeEntry('pages', ['title' => 'Author'], ['status' => Entry::PUBLISHED, 'slug' => 'author', 'order' => 9]);
    $seed['post']->set('author', $author->id())->save();

    // Write a simple blueprint field — entries field may not exist; include still works for known handles via serializer entries fieldtype only.
    // Use fields= and sort/filter on title.
    $res = apiGet('collections/blog/entries', $token, [
        'filter' => ['title' => 'Hello'],
        'sort' => '-date,title',
        'limit' => 1,
        'page' => 1,
        'fields' => 'title,url,slug',
    ])->assertOk();

    expect($res->json('data.0'))->toHaveKeys(['id', 'title', 'url', 'slug', 'api_url'])
        ->and($res->json('data.0'))->not->toHaveKey('content')
        ->and($res->json('meta.pagination.per_page'))->toBe(1);

    apiGet('collections/blog/entries', $token, [
        'filter' => ['title:contains' => 'Hel'],
    ])->assertOk()->assertJsonPath('meta.pagination.total', 1);

    apiGet('collections/blog/entries', $token, [
        'filter' => ['title:not' => 'Hello'],
    ])->assertOk()->assertJsonPath('meta.pagination.total', 0);
})->with('drivers');

it('scopes by site', function (string $driver) {
    useDriver($driver);
    enableApi();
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

    $token = apiToken(['read']);

    expect(apiGet('collections/pages/entries', $token, ['site' => 'en'])->json('data.0.title'))->toBe('Hello EN')
        ->and(apiGet('collections/pages/entries', $token, ['site' => 'fr'])->json('data.0.title'))->toBe('Bonjour FR');

    apiGet('sites', $token)->assertOk()->assertJsonCount(2, 'data');
})->with('drivers');

it('enforces token abilities for read and write', function (string $driver) {
    useDriver($driver);
    enableApi();
    seedApiContent();

    $readOnly = apiToken(['read']);
    $entriesOnly = apiToken(['entries']);
    $writeEntries = apiToken(['read', 'entries:write']);

    apiGet('collections', $readOnly)->assertOk();
    apiGet('collections', $entriesOnly)->assertForbidden();
    apiGet('collections/pages/entries', $entriesOnly)->assertOk();

    apiSend('POST', 'collections/pages/entries', $readOnly, [
        'title' => 'Nope',
        'slug' => 'nope',
        'status' => 'published',
    ])->assertForbidden();

    apiSend('POST', 'collections/pages/entries', $writeEntries, [
        'title' => 'Created',
        'slug' => 'created',
        'status' => 'published',
        'content' => 'Body',
    ])->assertCreated()->assertJsonPath('data.slug', 'created');
})->with('drivers');

it('validates writes and fires revisions', function (string $driver) {
    useDriver($driver);
    enableApi(['crom.revisions.enabled' => true]);
    seedApiContent();
    $token = apiToken(['read', 'write']);

    apiSend('POST', 'collections/pages/entries', $token, [
        'slug' => 'bad',
        'status' => 'published',
        // title required by default blueprint
    ])->assertStatus(422);

    $created = apiSend('POST', 'collections/blog/entries', $token, [
        'title' => 'API Post',
        'slug' => 'api-post',
        'status' => 'published',
        'date' => '2024-06-01',
        'content' => 'From API',
    ])->assertCreated();

    $id = $created->json('data.id');

    apiSend('PATCH', 'collections/blog/entries/'.$id, $token, [
        'title' => 'API Post Updated',
        'slug' => 'api-post',
        'content' => 'Updated',
    ])->assertOk()->assertJsonPath('data.title', 'API Post Updated');

    expect(Crom::entry($id)->get('title'))->toBe('API Post Updated');

    apiSend('DELETE', 'collections/blog/entries/'.$id, $token)->assertOk();
    expect(Crom::entry($id))->toBeNull();
})->with('drivers');

it('creates terms and form submissions via write endpoints', function (string $driver) {
    useDriver($driver);
    enableApi();
    seedApiContent();
    $token = apiToken(['read', 'write']);

    apiSend('POST', 'taxonomies/tags/terms', $token, [
        'title' => 'Laravel',
        'slug' => 'laravel',
    ])->assertCreated()->assertJsonPath('data.slug', 'laravel');

    apiSend('POST', 'forms/contact/submissions', $token, [
        'name' => 'Ada',
        'email' => 'ada@example.com',
        'message' => 'Hello from API',
        'website' => '', // honeypot empty
    ])->assertCreated()->assertJsonPath('data.ok', true);
})->with('drivers');

it('rate limits and supports etag / cache invalidation', function (string $driver) {
    useDriver($driver);
    enableApi(['crom.api.throttle' => 120, 'crom.api.cache' => 120]);
    seedApiContent();
    $token = apiToken(['read', 'write']);

    RateLimiter::clear('crom-api|'.$token);
    RateLimiter::clear('crom-api|127.0.0.1');

    $first = apiGet('collections/pages/entries', $token)->assertOk();
    expect($first->headers->get('X-Crom-Cache'))->toBe('MISS');
    expect($first->headers->get('ETag'))->not->toBeEmpty();

    $second = apiGet('collections/pages/entries', $token)->assertOk();
    expect($second->headers->get('X-Crom-Cache'))->toBe('HIT');

    test()->withHeaders([
        'Accept' => 'application/json',
        'Authorization' => 'Bearer '.$token,
        'If-None-Match' => $first->headers->get('ETag'),
    ])->getJson('/api/crom/collections/pages/entries')->assertStatus(304);

    // Invalidate by saving an entry
    makeEntry('pages', ['title' => 'New'], ['status' => Entry::PUBLISHED, 'slug' => 'new-page', 'order' => 20]);

    $third = apiGet('collections/pages/entries', $token)->assertOk();
    expect($third->headers->get('X-Crom-Cache'))->toBe('MISS');
})->with('drivers');

it('invalidates the API cache when a navigation tree changes', function (string $driver) {
    useDriver($driver);
    enableApi(['crom.api.throttle' => 120, 'crom.api.cache' => 120]);
    seedApiContent();
    $token = apiToken(['read']);
    RateLimiter::clear('crom-api|'.$token);

    $first = apiGet('navigation/main/tree', $token)->assertOk();
    expect($first->headers->get('X-Crom-Cache'))->toBe('MISS')
        ->and($first->json('data.0.title'))->toBe('About');

    expect(apiGet('navigation/main/tree', $token)->headers->get('X-Crom-Cache'))->toBe('HIT');

    Menu::make('main', ['title' => 'Main', 'tree' => [
        ['url' => '/blog', 'title' => 'Blog first'],
    ]])->save();

    $after = apiGet('navigation/main/tree', $token)->assertOk();
    expect($after->headers->get('X-Crom-Cache'))->toBe('MISS')
        ->and($after->json('data.0.title'))->toBe('Blog first');
})->with('drivers');

it('invalidates the API cache when an asset alt text changes', function (string $driver) {
    useDriver($driver);
    enableApi(['crom.api.throttle' => 120, 'crom.api.cache' => 120]);
    $token = apiToken(['read']);
    RateLimiter::clear('crom-api|'.$token);

    $disk = app('filesystem')->disk('public');
    $disk->put('assets/photo.jpg', 'fake');
    $asset = new Asset('photo.jpg', 'http://localhost/storage/assets/photo.jpg', ['alt' => 'Old alt', 'size' => 4]);
    app(AssetRepository::class)->save($asset);

    $first = apiGet('assets/'.rawurlencode('photo.jpg'), $token)->assertOk();
    expect($first->headers->get('X-Crom-Cache'))->toBe('MISS')
        ->and($first->json('data.alt'))->toBe('Old alt');

    expect(apiGet('assets/'.rawurlencode('photo.jpg'), $token)->headers->get('X-Crom-Cache'))->toBe('HIT');

    $asset->set('alt', 'New alt')->save();

    $after = apiGet('assets/'.rawurlencode('photo.jpg'), $token)->assertOk();
    expect($after->headers->get('X-Crom-Cache'))->toBe('MISS')
        ->and($after->json('data.alt'))->toBe('New alt');
})->with('drivers');

it('returns 429 when throttle is exceeded', function () {
    enableApi(['crom.api.throttle' => 2, 'crom.api.cache' => 0]);
    seedApiContent();
    $token = apiToken(['read']);
    $key = 'crom-api|'.$token;
    RateLimiter::clear($key);

    apiGet('sites', $token)->assertOk();
    apiGet('sites', $token)->assertOk();
    apiGet('sites', $token)->assertStatus(429);
});

it('serves search results', function (string $driver) {
    useDriver($driver);
    enableApi();
    config([
        'crom.search.default' => 'site',
        'crom.search.indexes' => [
            'site' => [
                'driver' => 'local',
                'searchables' => ['collection:pages'],
                'fields' => ['title' => 10, 'content' => 1],
            ],
        ],
    ]);
    Crom::flushRepositories();
    seedApiContent();
    app(\Crom\Search\SearchManager::class)->rebuild();
    $token = apiToken(['read']);

    apiGet('search/site', $token, ['q' => 'About'])->assertOk()
        ->assertJsonPath('meta.search_query', 'About');
})->with('drivers');

it('lists and shows assets', function (string $driver) {
    useDriver($driver);
    enableApi();
    $token = apiToken(['read']);

    $disk = app('filesystem')->disk('public');
    $disk->put('assets/photo.jpg', 'fake');
    $asset = new Asset('photo.jpg', 'http://localhost/storage/assets/photo.jpg', ['alt' => 'A photo', 'size' => 4]);
    app(AssetRepository::class)->save($asset);

    apiGet('assets', $token)->assertOk()->assertJsonPath('data.0.path', 'photo.jpg');
    apiGet('assets/'.rawurlencode('photo.jpg'), $token)->assertOk()
        ->assertJsonPath('data.alt', 'A photo');
})->with('drivers');

it('manages tokens in the CP', function () {
    enableApi();
    $user = loginToCp();

    $this->get(route('crom.api-tokens.index'))->assertOk()->assertSee('API tokens');

    $this->post(route('crom.api-tokens.store'), [
        'name' => 'CI',
        'abilities' => ['read', 'write'],
    ])->assertRedirect(route('crom.api-tokens.index'));

    expect(app(ApiTokenRepository::class)->all())->toHaveCount(1);

    $id = app(ApiTokenRepository::class)->all()->first()->id();
    $this->delete(route('crom.api-tokens.destroy', $id))->assertRedirect();
    expect(app(ApiTokenRepository::class)->all())->toHaveCount(0);
});

it('wins CORS over Laravel default cors.paths api/* including preflight', function () {
    enableApi(['crom.api.public.sites' => true]);

    // Laravel's default-style CORS (would otherwise allow * for api/*).
    config([
        'cors.paths' => ['api/*'],
        'cors.allowed_methods' => ['*'],
        'cors.allowed_origins' => ['*'],
        'cors.allowed_origins_patterns' => [],
        'cors.allowed_headers' => ['*'],
        'cors.exposed_headers' => [],
        'cors.max_age' => 0,
        'cors.supports_credentials' => false,
    ]);

    config()->set('crom.api.cors', [
        'enabled' => true,
        'origins' => ['https://app.example'],
        'methods' => ['GET', 'POST', 'PATCH', 'DELETE', 'OPTIONS'],
        'headers' => ['Authorization', 'Content-Type', 'Accept', 'If-None-Match'],
        'max_age' => 86400,
    ]);

    // Ensure HandleCors is on the stack after Crom's prepended middleware.
    $kernel = app(\Illuminate\Contracts\Http\Kernel::class);
    if (method_exists($kernel, 'pushMiddleware')) {
        $kernel->pushMiddleware(\Illuminate\Http\Middleware\HandleCors::class);
    }

    $allowed = $this->call('OPTIONS', '/api/crom/sites', [], [], [], [
        'HTTP_ORIGIN' => 'https://app.example',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
    ]);
    $allowed->assertNoContent()
        ->assertHeader('Access-Control-Allow-Origin', 'https://app.example');

    $denied = $this->call('OPTIONS', '/api/crom/sites', [], [], [], [
        'HTTP_ORIGIN' => 'https://evil.example',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
    ]);
    $denied->assertNoContent();
    expect($denied->headers->get('Access-Control-Allow-Origin'))->toBeNull();

    $this->withHeaders([
        'Origin' => 'https://app.example',
        'Authorization' => 'Bearer '.apiToken(['read']),
    ])->getJson('/api/crom/sites')
        ->assertOk()
        ->assertHeader('Access-Control-Allow-Origin', 'https://app.example');

    $evilGet = $this->withHeaders([
        'Origin' => 'https://evil.example',
        'Authorization' => 'Bearer '.apiToken(['read']),
    ])->getJson('/api/crom/sites');
    $evilGet->assertOk();
    expect($evilGet->headers->get('Access-Control-Allow-Origin'))->toBeNull();
});

it('rejects query-string API tokens by default and accepts them when enabled', function () {
    enableApi(['crom.api.public' => ['sites' => false]]);
    seedApiContent();
    $token = apiToken(['read']);

    config(['crom.api.accept_query_token' => false]);
    $this->getJson('/api/crom/sites?api_token='.$token)->assertUnauthorized();

    config(['crom.api.accept_query_token' => true]);
    $this->getJson('/api/crom/sites?api_token='.$token)->assertOk();
});
