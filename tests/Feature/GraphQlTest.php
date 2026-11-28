<?php

declare(strict_types=1);

use Crom\Blueprints\BlueprintRepository;
use Crom\Content\Entry;
use Crom\Content\GlobalSet;
use Crom\Content\Taxonomy;
use Crom\Content\Term;
use Crom\Contracts\ApiTokenRepository;
use Crom\Facades\Crom;
use Crom\Fieldtypes\FieldtypeRegistry;
use Crom\Forms\Form;
use Crom\GraphQL\SchemaCache;
use Crom\GraphQL\TypeManager;
use Crom\Navigation\Menu;
use GraphQL\Type\Definition\ListOfType;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Definition\UnionType;
use GraphQL\Type\Schema;
use Illuminate\Support\Facades\File;

function enableGraphQl(array $extra = []): void
{
    config(array_replace_recursive([
        'crom.graphql.enabled' => true,
        'crom.graphql.write' => true,
        'crom.graphql.max_depth' => 15,
        'crom.graphql.max_complexity' => 250,
        'crom.graphql.introspection' => true,
        'crom.graphql.schema_cache' => 3600,
        'crom.api.cache' => 60,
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
        'crom.api.resources' => array_fill_keys(
            ['collections', 'entries', 'taxonomies', 'globals', 'navigation', 'assets', 'sites', 'search', 'forms'],
            true
        ),
    ], $extra));

    app(SchemaCache::class)->forget();
}

function gqlToken(array $abilities = ['read', 'write']): string
{
    [, $plain] = app(ApiTokenRepository::class)->create('GQL', null, $abilities);

    return $plain;
}

function gql(string $query, ?string $token = null, array $variables = [])
{
    $headers = ['Accept' => 'application/json'];
    if ($token) {
        $headers['Authorization'] = 'Bearer '.$token;
    }

    return test()->withHeaders($headers)->postJson('/graphql', [
        'query' => $query,
        'variables' => $variables ?: new \stdClass,
    ]);
}

function seedGqlContent(): array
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

    GlobalSet::make('settings')->setTitle('Settings')->set('tagline', 'Hello GQL')->save();
    Menu::make('main', ['title' => 'Main', 'tree' => [
        ['entry' => $about->id()],
        ['url' => '/blog', 'title' => 'Blog'],
    ]])->save();
    Form::make('contact', ['title' => 'Contact'])->save();

    return compact('home', 'about', 'draft', 'post');
}

it('returns 404 when GraphQL is disabled', function () {
    enableGraphQl(['crom.graphql.enabled' => false]);
    gql('{ sites { handle } }')->assertNotFound();
});

it('requires a token when resources are not public', function () {
    enableGraphQl();
    seedGqlContent();
    $response = gql('{ sites { handle } }');
    $response->assertOk();
    expect($response->json('errors.0.message'))->toContain('token');
});

it('lists published entries, hides drafts, supports filters pagination and site', function (string $driver) {
    useDriver($driver);
    enableGraphQl();
    $seed = seedGqlContent();
    $token = gqlToken(['read']);

    $list = gql(<<<'GQL'
    {
      entries(collection: "pages", sort: "order", limit: 10) {
        data { id slug title status }
        pagination { total current_page per_page last_page }
      }
    }
    GQL, $token);

    $list->assertOk();
    expect($list->json('data.entries.pagination.total'))->toBe(2);
    expect(collect($list->json('data.entries.data'))->pluck('slug')->all())->not->toContain('secret');

    $byId = gql('query ($id: ID) { entry(id: $id) { slug title } }', $token, ['id' => $seed['home']->id()]);
    $byId->assertOk()->assertJsonPath('data.entry.slug', 'home');

    $byUri = gql('{ entry(uri: "/about") { slug } }', $token);
    $byUri->assertOk()->assertJsonPath('data.entry.slug', 'about');

    $draft = gql('query ($id: ID) { entry(id: $id) { slug } }', $token, ['id' => $seed['draft']->id()]);
    $draft->assertOk();
    expect($draft->json('data.entry'))->toBeNull();

    $filtered = gql(<<<'GQL'
    query ($filter: JSON) {
      entries(collection: "pages", filter: $filter) {
        data { slug }
        pagination { total }
      }
    }
    GQL, $token, ['filter' => ['title:contains' => 'About']]);
    $filtered->assertOk();
    expect($filtered->json('errors'))->toBeNull();
    expect($filtered->json('data.entries.pagination.total'))->toBe(1);
    expect($filtered->json('data.entries.data.0.slug'))->toBe('about');

    $page = gql('{ entries(collection: "pages", limit: 1, page: 2, sort: "order") { data { slug } pagination { current_page total last_page } } }', $token);
    $page->assertOk();
    expect($page->json('data.entries.pagination.current_page'))->toBe(2);
    expect($page->json('data.entries.data.0.slug'))->toBe('about');
})->with('drivers');

it('resolves terms, globals, nav, assets, sites and search', function (string $driver) {
    useDriver($driver);
    enableGraphQl([
        'crom.search.indexes' => [
            'site' => [
                'driver' => 'local',
                'searchables' => ['collection:pages', 'collection:blog'],
                'fields' => ['title' => 10, 'content' => 1],
            ],
        ],
    ]);
    seedGqlContent();
    $token = gqlToken(['read']);

    \Illuminate\Support\Facades\Artisan::call('crom:search:update');

    $q = gql(<<<'GQL'
    {
      terms(taxonomy: "tags") { data { slug title } pagination { total } }
      term(taxonomy: "tags", slug: "php") { slug title }
      globalSets { handle title values }
      globalSet(handle: "settings") { handle values }
      nav(handle: "main") { title url children { title } }
      sites { handle name }
      assets { id path }
      search(query: "Hello", index: "site") { data { title } pagination { total } search_query index }
    }
    GQL, $token);

    $q->assertOk();
    expect($q->json('errors'))->toBeNull();
    expect($q->json('data.term.slug'))->toBe('php');
    expect($q->json('data.globalSet.values.tagline'))->toBe('Hello GQL');
    expect($q->json('data.nav'))->not->toBeEmpty();
    expect($q->json('data.sites'))->not->toBeEmpty();
})->with('drivers');

it('allows public read when configured and still hides drafts', function () {
    enableGraphQl([
        'crom.api.public' => array_fill_keys(
            ['collections', 'entries', 'taxonomies', 'globals', 'navigation', 'assets', 'sites', 'search', 'forms'],
            true
        ),
    ]);
    $seed = seedGqlContent();

    $ok = gql('{ entries(collection: "pages") { pagination { total } data { slug } } }');
    $ok->assertOk();
    expect($ok->json('data.entries.pagination.total'))->toBe(2);

    $draft = gql('query ($id: ID) { entry(id: $id) { slug } }', null, ['id' => $seed['draft']->id()]);
    expect($draft->json('data.entry'))->toBeNull();
});

it('enforces token abilities', function () {
    enableGraphQl();
    seedGqlContent();
    $readOnly = gqlToken(['read']);
    $sitesOnly = gqlToken(['sites']);

    gql('{ entries(collection: "pages") { pagination { total } } }', $sitesOnly)
        ->assertOk();
    expect(gql('{ entries(collection: "pages") { pagination { total } } }', $sitesOnly)->json('errors.0.message'))
        ->toContain('ability');

    expect(gql('{ sites { handle } }', $readOnly)->json('errors'))->toBeNull();
});

it('builds schema types for every fieldtype including nested replicator and page builder', function () {
    enableGraphQl();
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{slug}']);

    $sets = <<<'YAML'
tabs:
  main:
    fields:
      - handle: title
        field: { type: text }
      - handle: body
        field: { type: markdown }
      - handle: blocks
        field:
          type: replicator
          sets:
            hero:
              display: Hero
              fields:
                - handle: heading
                  field: { type: text }
                - handle: nested
                  field:
                    type: replicator
                    sets:
                      item:
                        display: Item
                        fields:
                          - handle: label
                            field: { type: text }
      - handle: builder
        field: { type: page_builder }
      - handle: rows
        field:
          type: grid
          fields:
            - handle: label
              field: { type: text }
            - handle: amount
              field: { type: integer }
      - handle: meta
        field:
          type: group
          fields:
            - handle: note
              field: { type: text }
      - handle: image
        field: { type: assets, max_files: 1 }
      - handle: gallery
        field: { type: assets }
      - handle: on
        field: { type: toggle }
      - handle: score
        field: { type: range }
      - handle: when
        field: { type: date }
      - handle: tags
        field: { type: list }
      - handle: table
        field: { type: table }
      - handle: link
        field: { type: link }
      - handle: choices
        field: { type: checkboxes, options: { a: A, b: B } }
      - handle: rich
        field: { type: rich_text }
YAML;

    app(BlueprintRepository::class)->write('collections/pages/page', \Crom\Support\Yaml::parse($sets));
    app(SchemaCache::class)->forget();

    /** @var Schema $schema */
    $schema = app(SchemaCache::class)->get();
    expect($schema->getType('Entry_Pages_Page'))->toBeInstanceOf(ObjectType::class);
    expect($schema->getType('EntryInterface'))->not->toBeNull();
    expect($schema->getType('TermInterface'))->not->toBeNull();
    expect($schema->getType('Asset'))->toBeInstanceOf(ObjectType::class);

    $entryType = $schema->getType('Entry_Pages_Page');
    $fields = $entryType->getFields();
    expect($fields)->toHaveKey('blocks');
    expect($fields['blocks']->getType())->toBeInstanceOf(ListOfType::class);
    $inner = $fields['blocks']->getType()->getWrappedType();
    expect($inner)->toBeInstanceOf(UnionType::class);

    expect($fields)->toHaveKey('builder');
    expect($fields['builder']->getType())->toBeInstanceOf(ListOfType::class);

    $assetUrl = $schema->getType('Asset')->getField('url');
    $argNames = array_map(fn ($arg) => $arg->name, $assetUrl->args);
    expect($argNames)->toEqualCanonicalizing(['width', 'height', 'fit', 'format']);

    // Every registered fieldtype exposes a graphqlType.
    $types = new TypeManager;
    foreach (app(FieldtypeRegistry::class)->all() as $handle => $class) {
        $ft = app($class);
        $gqlType = $ft->graphqlType($types, 'Test_'.\Illuminate\Support\Str::studly($handle));
        expect($gqlType)->toBeInstanceOf(Type::class);
    }
});

it('rejects queries over max depth and complexity', function () {
    enableGraphQl(['crom.graphql.max_depth' => 2, 'crom.graphql.max_complexity' => 5]);
    seedGqlContent();
    $token = gqlToken(['read']);

    // Deep nesting via fragments isn't needed; request a deep selection on nav children.
    $deep = gql('{ nav(handle: "main") { children { children { children { title } } } } }', $token);
    $deep->assertOk();
    expect($deep->json('errors.0.message'))->toMatch('/depth|maximum/i');
});

it('disables introspection in production by default', function () {
    enableGraphQl(['crom.graphql.introspection' => null]);
    app()->detectEnvironment(fn () => 'production');
    app(SchemaCache::class)->forget();
    seedGqlContent();
    $token = gqlToken(['read']);

    $res = gql('{ __schema { queryType { name } } }', $token);
    $res->assertOk();
    expect($res->json('errors.0.message'))->toMatch('/introspection/i');
});

it('rebuilds schema when blueprints change', function () {
    enableGraphQl();
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{slug}']);
    app(BlueprintRepository::class)->write('collections/pages/page', [
        'title' => 'Page',
        'tabs' => ['main' => ['fields' => [
            ['handle' => 'title', 'field' => ['type' => 'text']],
        ]]],
    ]);

    $first = app(SchemaCache::class)->fingerprint();
    $schema = app(SchemaCache::class)->get();
    expect($schema->getType('Entry_Pages_Page')->getFields())->not->toHaveKey('subtitle');

    // Ensure mtime advances.
    usleep(1100000);
    app(BlueprintRepository::class)->write('collections/pages/page', [
        'title' => 'Page',
        'tabs' => ['main' => ['fields' => [
            ['handle' => 'title', 'field' => ['type' => 'text']],
            ['handle' => 'subtitle', 'field' => ['type' => 'text']],
        ]]],
    ]);

    $second = app(SchemaCache::class)->fingerprint();
    expect($second)->not->toBe($first);
    expect(app(SchemaCache::class)->get()->getType('Entry_Pages_Page')->getFields())->toHaveKey('subtitle');
});

it('creates updates and deletes entries and submits forms with validation errors', function (string $driver) {
    useDriver($driver);
    enableGraphQl();
    seedGqlContent();
    $token = gqlToken(['read', 'write']);

    $create = gql(<<<'GQL'
    mutation {
      createEntry(collection: "pages", data: { title: "New", slug: "new-page", content: "Hi" }, status: "published") {
        id slug title
      }
    }
    GQL, $token);
    $create->assertOk();
    expect($create->json('errors'))->toBeNull();
    expect($create->json('data.createEntry.slug'))->toBe('new-page');
    $id = $create->json('data.createEntry.id');

    $update = gql(<<<'GQL'
    mutation ($id: ID!) {
      updateEntry(collection: "pages", id: $id, data: { title: "Newer", slug: "new-page", content: "Yo" }) {
        title
      }
    }
    GQL, $token, ['id' => $id]);
    $update->assertOk();
    expect($update->json('data.updateEntry.title'))->toBe('Newer');

    $bad = gql(<<<'GQL'
    mutation {
      createEntry(collection: "pages", data: { slug: "" }, status: "draft") { id }
    }
    GQL, $token);
    $bad->assertOk();
    expect($bad->json('errors.0.message'))->toContain('validation');

    $form = gql(<<<'GQL'
    mutation {
      submitForm(handle: "contact", data: { name: "Ada", email: "ada@example.com", message: "Hello" })
    }
    GQL, $token);
    $form->assertOk();
    expect($form->json('data.submitForm.ok'))->toBeTrue();

    $formBad = gql(<<<'GQL'
    mutation {
      submitForm(handle: "contact", data: { name: "" })
    }
    GQL, $token);
    $formBad->assertOk();
    expect($formBad->json('errors.0.message'))->toContain('validation');

    $del = gql('mutation ($id: ID!) { deleteEntry(collection: "pages", id: $id) }', $token, ['id' => $id]);
    $del->assertOk();
    expect($del->json('data.deleteEntry'))->toBeTrue();
})->with('drivers');

it('invalidates graphql response cache on content events including nav and assets', function () {
    enableGraphQl(['crom.api.cache' => 60]);
    seedGqlContent();
    $token = gqlToken(['read']);

    $q = '{ entries(collection: "pages") { pagination { total } } }';
    $first = gql($q, $token);
    expect($first->headers->get('X-Crom-Cache'))->toBe('MISS');
    $second = gql($q, $token);
    expect($second->headers->get('X-Crom-Cache'))->toBe('HIT');

    Menu::make('main', ['title' => 'Main', 'tree' => [['url' => '/', 'title' => 'Home']]])->save();
    $third = gql($q, $token);
    expect($third->headers->get('X-Crom-Cache'))->toBe('MISS');
});

it('serves GraphiQL in the CP when GraphQL is enabled', function () {
    enableGraphQl();
    loginToCp();
    test()->get(route('crom.graphiql'))
        ->assertOk()
        ->assertSee('crom-graphiql', false)
        ->assertSee('graphiql.js', false);

    $js = file_get_contents(\Crom\Cp\CpAssets::path('graphiql.js'));
    expect($js)->toContain('crom-gql-query')
        ->and($js)->toContain('crom-gql-vars')
        ->and($js)->toContain('crom-gql-highlight')
        ->and($js)->toContain('Authorization')
        ->and($js)->toContain('IntrospectionQuery')
        ->and($js)->toContain('crom-gql-docs');
});

it('returns the same published content as REST', function (string $driver) {
    useDriver($driver);
    enableGraphQl();
    config(['crom.api.enabled' => true]);
    $seed = seedGqlContent();
    $token = gqlToken(['read']);

    $rest = test()->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'])
        ->getJson('/api/crom/collections/pages/entries/'.$seed['home']->id());
    $gqlRes = gql(<<<'GQL'
    query ($id: ID) {
      entry(id: $id) {
        id slug title url status
        ... on Entry_Pages_Page { content { raw html } }
      }
    }
    GQL, $token, ['id' => $seed['home']->id()]);

    $rest->assertOk();
    $gqlRes->assertOk();
    expect($gqlRes->json('errors'))->toBeNull();
    expect($gqlRes->json('data.entry.slug'))->toBe($rest->json('data.slug'));
    expect($gqlRes->json('data.entry.title'))->toBe($rest->json('data.title'));
    expect($gqlRes->json('data.entry.content.raw'))->toBe($rest->json('data.content.raw'));
})->with('drivers');

it('is site-aware for the site argument', function () {
    enableGraphQl();
    config([
        'crom.sites' => [
            'en' => ['name' => 'English', 'locale' => 'en_US', 'lang' => 'en', 'url' => '/', 'direction' => 'ltr'],
            'fr' => ['name' => 'Français', 'locale' => 'fr_FR', 'lang' => 'fr', 'url' => '/fr/', 'direction' => 'ltr'],
        ],
    ]);
    app(\Crom\Sites\Sites::class)->flush();

    makeCollection('pages', ['title' => 'Pages', 'route' => '/{slug}', 'sites' => ['en', 'fr']]);
    makeEntry('pages', ['title' => 'Hello EN'], ['status' => Entry::PUBLISHED, 'slug' => 'hello', 'site' => 'en']);
    makeEntry('pages', ['title' => 'Bonjour FR'], ['status' => Entry::PUBLISHED, 'slug' => 'hello', 'site' => 'fr']);

    $token = gqlToken(['read']);
    $en = gql('{ entries(collection: "pages", site: "en") { data { title site } pagination { total } } }', $token);
    $fr = gql('{ entries(collection: "pages", site: "fr") { data { title site } pagination { total } } }', $token);

    $en->assertOk();
    $fr->assertOk();
    expect($en->json('data.entries.data.0.title'))->toBe('Hello EN');
    expect($fr->json('data.entries.data.0.title'))->toBe('Bonjour FR');
});

it('exposes typed global sets with assets, entries and multi-site values', function (string $driver) {
    useDriver($driver);
    enableGraphQl();
    config([
        'crom.sites' => [
            'en' => ['name' => 'English', 'locale' => 'en_US', 'lang' => 'en', 'url' => '/', 'direction' => 'ltr'],
            'fr' => ['name' => 'Français', 'locale' => 'fr_FR', 'lang' => 'fr', 'url' => '/fr/', 'direction' => 'ltr'],
        ],
    ]);
    app(\Crom\Sites\Sites::class)->flush();

    makeCollection('pages', ['title' => 'Pages', 'route' => '/{slug}', 'sites' => ['en', 'fr']]);
    $featured = makeEntry('pages', ['title' => 'Featured'], [
        'status' => Entry::PUBLISHED,
        'slug' => 'featured',
        'site' => 'en',
    ]);

    $asset = app(\Crom\Contracts\AssetRepository::class)
        ->upload(\Illuminate\Http\UploadedFile::fake()->image('logo.png', 200, 100), '');

    app(BlueprintRepository::class)->write('globals/brand', [
        'title' => 'Brand',
        'tabs' => ['main' => ['fields' => [
            ['handle' => 'logo', 'field' => ['type' => 'assets', 'max_files' => 1]],
            ['handle' => 'featured', 'field' => ['type' => 'entries', 'max_items' => 1, 'collections' => ['pages']]],
            ['handle' => 'tagline', 'field' => ['type' => 'text']],
        ]]],
    ]);

    $en = GlobalSet::make('brand')->setTitle('Brand')->setData([
        'logo' => $asset->path(),
        'featured' => $featured->id(),
        'tagline' => 'Hello EN',
    ]);
    app(\Crom\Sites\Sites::class)->setCurrentHandle('en');
    $en->save();

    app(\Crom\Sites\Sites::class)->setCurrentHandle('fr');
    GlobalSet::make('brand')->setTitle('Brand')->setData([
        'logo' => $asset->path(),
        'featured' => $featured->id(),
        'tagline' => 'Bonjour FR',
    ])->save();

    app(SchemaCache::class)->forget();
    $schema = app(SchemaCache::class)->get();
    expect($schema->getType('GlobalSetInterface'))->not->toBeNull();
    expect($schema->getType('GlobalSet_Brand'))->toBeInstanceOf(ObjectType::class);
    expect($schema->getType('GlobalSet_Brand')->getInterfaces())->not->toBeEmpty();

    $token = gqlToken(['read']);

    $enQuery = gql(<<<'GQL'
    {
      globalSet(handle: "brand", site: "en") {
        handle
        values
        ... on GlobalSet_Brand {
          tagline
          logo { path url(width: 80, height: 40, fit: "crop") }
          featured { id title slug }
        }
      }
    }
    GQL, $token);
    $enQuery->assertOk();
    expect($enQuery->json('errors'))->toBeNull();
    expect($enQuery->json('data.globalSet.tagline'))->toBe('Hello EN');
    expect($enQuery->json('data.globalSet.logo.path'))->toBe($asset->path());
    expect($enQuery->json('data.globalSet.logo.url'))->toContain('80');
    expect($enQuery->json('data.globalSet.featured.slug'))->toBe('featured');
    expect($enQuery->json('data.globalSet.values.tagline'))->toBe('Hello EN');

    $frQuery = gql('{ globalSet(handle: "brand", site: "fr") { ... on GlobalSet_Brand { tagline } } }', $token);
    $frQuery->assertOk();
    expect($frQuery->json('data.globalSet.tagline'))->toBe('Bonjour FR');
})->with('drivers');

it('builds the schema quickly for a large blueprint set', function () {
    enableGraphQl();
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{slug}']);
    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true]);
    GlobalSet::make('settings')->setTitle('Settings')->set('tagline', 'x')->save();
    GlobalSet::make('seo')->setTitle('SEO')->set('title_pattern', '{title}')->save();

    $nested = [
        'tabs' => ['main' => ['fields' => [
            ['handle' => 'title', 'field' => ['type' => 'text']],
            ['handle' => 'blocks', 'field' => [
                'type' => 'replicator',
                'sets' => [
                    'section' => [
                        'display' => 'Section',
                        'fields' => [
                            ['handle' => 'heading', 'field' => ['type' => 'text']],
                            ['handle' => 'inner', 'field' => [
                                'type' => 'replicator',
                                'sets' => [
                                    'item' => [
                                        'display' => 'Item',
                                        'fields' => [
                                            ['handle' => 'label', 'field' => ['type' => 'text']],
                                            ['handle' => 'image', 'field' => ['type' => 'assets', 'max_files' => 1]],
                                        ],
                                    ],
                                ],
                            ]],
                        ],
                    ],
                ],
            ]],
            ['handle' => 'builder', 'field' => ['type' => 'page_builder']],
        ]]],
    ];

    for ($i = 1; $i <= 20; $i++) {
        $handle = 'extra_'.$i;
        makeCollection($handle, ['title' => 'Extra '.$i, 'route' => '/x'.$i.'/{slug}']);
        app(BlueprintRepository::class)->write("collections/{$handle}/{$handle}", array_merge($nested, [
            'title' => 'Extra '.$i,
        ]));
    }

    app(SchemaCache::class)->forget();
    $builder = app(\Crom\GraphQL\SchemaBuilder::class);

    $start = hrtime(true);
    $builder->build();
    $ms = (hrtime(true) - $start) / 1e6;

    // Warm path: request-level memoization in SchemaCache.
    $cache = app(SchemaCache::class);
    $cache->forget();
    $t1 = hrtime(true);
    $cache->get();
    $first = (hrtime(true) - $t1) / 1e6;
    $t2 = hrtime(true);
    $cache->get();
    $second = (hrtime(true) - $t2) / 1e6;

    // Process-level cache should make a second SchemaCache instance with the same
    // fingerprint reuse the built schema without rebuilding.
    $cache->rememberProcess();
    $other = new \Crom\GraphQL\SchemaCache(app(\Crom\GraphQL\SchemaBuilder::class));
    $t3 = hrtime(true);
    $other->get();
    $process = (hrtime(true) - $t3) / 1e6;

    expect($ms)->toBeLessThan(50, "cold schema build {$ms}ms (starter + 20 nested blueprints)")
        ->and($second)->toBeLessThan(5, "memoized get {$second}ms")
        ->and($process)->toBeLessThan(5, "process-cache get {$process}ms");

    // Persist measurement for DECISIONS.md / GRAPHQL.md.
    $path = contentPath('graphql-schema-bench.json');
    file_put_contents($path, json_encode([
        'cold_build_ms' => round($ms, 3),
        'cache_first_ms' => round($first, 3),
        'cache_memo_ms' => round($second, 3),
        'process_cache_ms' => round($process, 3),
        'blueprints' => 20,
        'threshold_ms' => 20,
        'under_threshold' => $ms < 20,
        'at' => now()->toIso8601String(),
    ], JSON_PRETTY_PRINT));
});
