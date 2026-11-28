<?php

declare(strict_types=1);

use Crom\Content\Group;
use Crom\Content\User;
use Crom\Contracts\ApiTokenRepository;
use Crom\Facades\Crom;
use Crom\Resources\ResourceWriter;
use Crom\StaticCaching\StaticCache;
use Crom\Tests\Fixtures\Category;
use Crom\Tests\Fixtures\Product;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function () {
    Schema::create('crom_test_categories', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });

    Schema::create('crom_test_products', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('slug')->unique();
        $table->string('sku')->nullable();
        $table->decimal('price', 8, 2)->default(0);
        $table->boolean('in_stock')->default(true);
        $table->string('status')->nullable(); // filterable select
        $table->date('released_at')->nullable(); // filterable date
        $table->json('meta')->nullable();
        $table->unsignedBigInteger('category_id')->nullable();
        $table->text('secret')->nullable(); // must never be mass-assigned via blueprint
        $table->string('password')->nullable(); // must never be exposed
        $table->string('secret_token')->nullable(); // must never be exposed (even if not $hidden)
        $table->timestamps();
    });

    Schema::create('crom_test_product_related', function (Blueprint $table) {
        $table->unsignedBigInteger('product_id');
        $table->unsignedBigInteger('related_id');
        $table->primary(['product_id', 'related_id']);
    });

    $blueprintDir = config('crom.paths.blueprints').'/resources';
    @mkdir($blueprintDir, 0777, true);

    file_put_contents($blueprintDir.'/products.yaml', <<<'YAML'
title: Products
tabs:
  main:
    title: Content
    fields:
      - handle: name
        field: { type: text, display: Name, validate: [required] }
      - handle: slug
        field: { type: slug, display: Slug, from: name }
      - handle: sku
        field: { type: text, display: SKU }
      - handle: price
        field: { type: integer, display: Price }
      - handle: in_stock
        field: { type: toggle, display: In stock }
      - handle: status
        field:
          type: select
          display: Status
          options:
            draft: Draft
            published: Published
      - handle: released_at
        field: { type: date, display: Released }
      - handle: meta.color
        field: { type: text, display: Color }
      - handle: category_id
        field:
          type: resource
          display: Category
          resource: categories
          max_items: 1
      - handle: related
        field:
          type: resource
          display: Related
          resource: products
          relation: related
YAML);

    file_put_contents($blueprintDir.'/categories.yaml', <<<'YAML'
title: Categories
tabs:
  main:
    title: Content
    fields:
      - handle: name
        field: { type: text, display: Name, validate: [required] }
YAML);

    config([
        'crom.resources' => [
            'products' => [
                'model' => Product::class,
                'title' => 'Products',
                'blueprint' => 'products',
                'title_field' => 'name',
                'listing' => ['columns' => ['name', 'price', 'in_stock'], 'sort' => 'name'],
                'search' => ['name', 'sku'],
                'route' => '/products/{slug}',
                'template' => 'products/show',
                'read_only' => false,
                'sitemap' => true,
            ],
            'categories' => [
                'model' => Category::class,
                'title' => 'Categories',
                'blueprint' => 'categories',
                'title_field' => 'name',
                'listing' => ['columns' => ['name'], 'sort' => 'name'],
                'search' => ['name'],
                'read_only' => false,
            ],
        ],
        'crom.api.enabled' => true,
        'crom.api.write' => true,
        'crom.api.resources.resources' => true,
        'crom.graphql.enabled' => true,
        'crom.static_caching.strategy' => 'app',
        'crom.static_caching.invalidation.resources.products' => ['urls' => ['/products', '/products/*']],
        'crom.search.indexes' => [
            'site' => [
                'driver' => 'local',
                'searchables' => ['resource:products'],
                'fields' => ['title' => 10, 'name' => 10, 'sku' => 5],
            ],
        ],
    ]);

    Crom::flushRepositories();
    app(\Crom\Blueprints\BlueprintRepository::class)->flush();

    writeView('layout.crom.html', '{{ template_content }}');
    writeView('products/show.crom.html', '<h1>{{ title }}</h1><p>{{ price }}</p>{{ crom:seo }}');
});

afterEach(function () {
    Schema::dropIfExists('crom_test_product_related');
    Schema::dropIfExists('crom_test_products');
    Schema::dropIfExists('crom_test_categories');
});

function seedCategory(string $name = 'Widgets'): Category
{
    return Category::query()->create(['name' => $name]);
}

function seedProduct(array $attrs = []): Product
{
    return Product::query()->create(array_merge([
        'name' => 'Gadget',
        'slug' => 'gadget',
        'sku' => 'GAD-1',
        'price' => 19,
        'in_stock' => true,
        'status' => 'published',
        'released_at' => '2024-06-01',
        'meta' => ['color' => 'blue'],
        'secret' => 'should-stay',
        'password' => 'hunter2',
        'secret_token' => 'tok_secret_abc',
    ], $attrs));
}

function makeApiToken(array $abilities = ['read', 'write']): string
{
    [, $plain] = app(ApiTokenRepository::class)->create('Test', null, $abilities);

    return $plain;
}

it('exposes resources via Crom::resource()->query()', function () {
    seedProduct(['name' => 'Alpha', 'slug' => 'alpha']);
    seedProduct(['name' => 'Beta', 'slug' => 'beta', 'sku' => 'B-2']);

    $builder = Crom::resource('products')->query()->where('in_stock', true)->orderBy('name');
    expect($builder->pluck('name')->all())->toBe(['Alpha', 'Beta'])
        ->and(Crom::resources())->toHaveCount(2);
});

it('supports CP CRUD with validation and mass assignment protection', function () {
    loginToCp();
    $category = seedCategory();

    Livewire::test('crom-resource-editor', ['resource' => 'products'])
        ->set('values.name', '')
        ->call('save')
        ->assertHasErrors(['values.name']);

    Livewire::test('crom-resource-editor', ['resource' => 'products'])
        ->set('values.name', 'Lamp')
        ->set('values.slug', 'lamp')
        ->set('values.sku', 'LAMP-1')
        ->set('values.price', 42)
        ->set('values.in_stock', true)
        ->set('values.meta.color', 'red')
        ->set('values.category_id', $category->id)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('crom.resources.edit', ['products', 1]));

    $product = Product::query()->first();
    expect($product->name)->toBe('Lamp')
        ->and($product->slug)->toBe('lamp')
        ->and($product->price)->toBe(42.0)
        ->and($product->meta['color'])->toBe('red')
        ->and($product->category_id)->toBe($category->id)
        ->and($product->secret)->toBeNull();

    // secret is not a blueprint field — writer must not touch it when updating
    $product->update(['secret' => 'keep-me']);
    Livewire::test('crom-resource-editor', ['resource' => 'products', 'id' => $product->id])
        ->set('values.name', 'Lamp XL')
        ->set('values.secret', 'hacked')
        ->call('save')
        ->assertHasNoErrors();

    expect($product->fresh()->name)->toBe('Lamp XL')
        ->and($product->fresh()->secret)->toBe('keep-me');

    Livewire::test('crom-resource-list', ['resource' => 'products'])
        ->assertSee('Lamp XL')
        ->set('search', 'LAMP')
        ->assertSee('Lamp XL')
        ->set('selected', [(string) $product->id])
        ->call('bulk', 'delete');

    expect(Product::query()->count())->toBe(0);
});

it('enforces resource permissions', function () {
    Group::make('editors', 'Editors', ['cp', 'resources.products.view'])->save();
    $user = User::make()->setEmail('ed@example.com')->setName('Ed')->setPassword('secret-password')
        ->setSuper(false)->setGroups(['editors'])->save();
    loginToCp($user);

    $this->get(route('crom.resources.show', 'products'))->assertOk();
    $this->get(route('crom.resources.create', 'products'))->assertForbidden();

    seedProduct();
    Livewire::test('crom-resource-editor', ['resource' => 'products', 'id' => 1])
        ->call('save')
        ->assertForbidden();
});

it('syncs belongsToMany via the resource fieldtype relation', function () {
    loginToCp();
    $a = seedProduct(['name' => 'A', 'slug' => 'a', 'sku' => 'A1']);
    $b = seedProduct(['name' => 'B', 'slug' => 'b', 'sku' => 'B1']);
    $c = seedProduct(['name' => 'C', 'slug' => 'c', 'sku' => 'C1']);

    $resource = Crom::resource('products');
    $writer = app(ResourceWriter::class);
    $values = $resource->blueprint()->process([
        'name' => 'A',
        'slug' => 'a',
        'sku' => 'A1',
        'price' => 1,
        'in_stock' => true,
        'meta' => ['color' => 'x'],
        'related' => [$b->id, $c->id],
    ]);
    $writer->save($resource, $a, $values);

    expect($a->fresh()->related()->pluck('crom_test_products.id')->all())->toEqualCanonicalizing([$b->id, $c->id]);
});

it('renders front-end routes with SEO tags and sitemap entries', function () {
    seedProduct(['name' => 'Helmet', 'slug' => 'helmet', 'price' => 99]);

    $response = $this->get('/products/helmet');
    $response->assertOk()
        ->assertSee('Helmet', false)
        ->assertSee('99', false)
        ->assertSee('<title>', false)
        ->assertSee('Helmet', false);

    $sitemap = $this->get('/sitemap.xml');
    $sitemap->assertOk()->assertSee('/products/helmet', false);
});

it('supports resource tags and crom:resource alias', function () {
    seedProduct(['name' => 'One', 'slug' => 'one', 'in_stock' => true]);
    seedProduct(['name' => 'Two', 'slug' => 'two', 'in_stock' => false]);

    $html = tpl('{{ resource:products where="in_stock:true" sort="name:asc" }}{{ name }};{{ /resource:products }}');
    expect($html)->toBe('One;');

    $alias = tpl('{{ crom:resource:products limit="1" sort="name:desc" }}{{ name }}{{ /crom:resource:products }}');
    expect($alias)->toBe('Two');
});

it('exposes resources over REST with filters and write protection', function () {
    seedProduct(['name' => 'Rest A', 'slug' => 'rest-a', 'price' => 10, 'sku' => 'RA']);
    seedProduct(['name' => 'Rest B', 'slug' => 'rest-b', 'price' => 20, 'sku' => 'RB']);
    $token = makeApiToken();

    $list = $this->getJson('/api/crom/resources/products?filter[price:gt]=15&sort=-price', [
        'Authorization' => 'Bearer '.$token,
    ]);
    $list->assertOk();
    expect($list->json('data'))->toHaveCount(1)
        ->and($list->json('data.0.name'))->toBe('Rest B');

    $create = $this->postJson('/api/crom/resources/products', [
        'name' => 'Rest C',
        'slug' => 'rest-c',
        'price' => 5,
        'secret' => 'nope',
    ], ['Authorization' => 'Bearer '.$token]);
    $create->assertCreated();
    expect(Product::query()->where('slug', 'rest-c')->first()->secret)->toBeNull();

    $id = $create->json('data.id');
    $this->patchJson('/api/crom/resources/products/'.$id, [
        'name' => 'Rest C2',
        'slug' => 'rest-c',
        'price' => 6,
    ], ['Authorization' => 'Bearer '.$token])->assertOk();

    $this->deleteJson('/api/crom/resources/products/'.$id, [], [
        'Authorization' => 'Bearer '.$token,
    ])->assertOk();
    expect(Product::query()->where('slug', 'rest-c')->exists())->toBeFalse();
});

it('exposes resources over GraphQL', function () {
    seedProduct(['name' => 'Gql', 'slug' => 'gql', 'price' => 7]);
    $token = makeApiToken(['read']);

    $response = $this->postJson('/graphql', [
        'query' => '{ resources(resource: "products", limit: 10) { data { id title ... on Resource_Products { name price } } pagination { total } } }',
    ], ['Authorization' => 'Bearer '.$token]);

    $response->assertOk();
    expect($response->json('data.resources.pagination.total'))->toBe(1)
        ->and($response->json('data.resources.data.0.name'))->toBe('Gql');
});

it('indexes resources for search and updates on save/delete', function () {
    $product = seedProduct(['name' => 'Searchable Widget', 'slug' => 'sw', 'sku' => 'SW-9']);
    app(\Crom\Search\SearchManager::class)->rebuild('site');

    $hits = Crom::search('site')->query('Searchable')->get();
    expect($hits)->not->toBeEmpty()
        ->and($hits->first()->title)->toContain('Searchable');

    $product->update(['name' => 'Renamed Widget']);
    event(new \Crom\Events\ResourceSaved('products', $product->fresh()));
    $hits = Crom::search('site')->query('Renamed')->get();
    expect($hits->first()?->title)->toContain('Renamed');

    event(new \Crom\Events\ResourceDeleted('products', $product));
    $product->delete();
    expect(Crom::search('site')->query('Renamed')->get())->toBeEmpty();
});

it('invalidates static cache when a resource is saved or deleted', function () {
    seedProduct(['name' => 'Cached', 'slug' => 'cached']);
    $cache = app(StaticCache::class);
    $cache->flushCacherInstance();

    $this->get('/products/cached')->assertOk()->assertHeader('X-Crom-Static', 'miss');
    $this->get('/products/cached')->assertHeader('X-Crom-Static', 'hit');

    $product = Product::query()->where('slug', 'cached')->first();
    event(new \Crom\Events\ResourceSaved('products', $product));

    $this->get('/products/cached')->assertHeader('X-Crom-Static', 'miss');
});

it('generates config and blueprint via crom:make-resource', function () {
    $path = config('crom.paths.blueprints').'/resources/products.yaml';
    @unlink($path);

    $exit = Artisan::call('crom:make-resource', [
        'model' => Product::class,
        '--handle' => 'products',
        '--force' => true,
    ]);

    expect($exit)->toBe(0)
        ->and(file_exists($path))->toBeTrue()
        ->and(file_get_contents($path))->toContain('name')
        ->and(Artisan::output())->toContain("'model'");
});

it('includes resources in the command palette', function () {
    loginToCp();
    seedProduct(['name' => 'Palette Item', 'slug' => 'palette']);

    $results = app(\Crom\Cp\GlobalSearch::class)->search(auth('crom')->user(), 'Palette');
    expect(collect($results)->pluck('title')->all())->toContain('Palette Item');
});

it('filters the resource listing from blueprint fields, URL state and saved filters', function () {
    loginToCp();
    seedProduct(['name' => 'In Stock Pub', 'slug' => 'isp', 'in_stock' => true, 'status' => 'published']);
    seedProduct(['name' => 'Out Draft', 'slug' => 'od', 'in_stock' => false, 'status' => 'draft', 'sku' => 'OD-1']);
    seedProduct(['name' => 'In Draft', 'slug' => 'id', 'in_stock' => true, 'status' => 'draft', 'sku' => 'ID-1']);

    $list = Livewire::test('crom-resource-list', ['resource' => 'products'])
        ->assertSee('In Stock Pub')
        ->assertSee('Out Draft')
        ->set('filters', ['in_stock' => '1', 'status' => 'draft'])
        ->assertSet('filters', ['in_stock' => '1', 'status' => 'draft']);

    $names = $list->viewData('items')->getCollection()->pluck('name')->all();
    expect($names)->toBe(['In Draft']);

    $list->set('filterName', 'In-stock drafts')
        ->call('saveFilter')
        ->assertHasNoErrors();

    $prefs = app(\Crom\Cp\UserPreferences::class)->get(auth('crom')->user()->id());
    $key = \Crom\Cp\UserPreferences::resourceFilterKey('products');
    expect($prefs['filters'][$key][0]['name'])->toBe('In-stock drafts')
        ->and($prefs['filters'][$key][0]['filters']['status'])->toBe('draft')
        ->and($prefs['filters'][$key][0]['filters']['in_stock'])->toBe('1');

    $list->set('filters', [])
        ->set('search', '')
        ->call('applyFilter', 'In-stock drafts')
        ->assertSet('filters.status', 'draft')
        ->assertSet('filters.in_stock', '1');

    expect($list->viewData('items')->getCollection()->pluck('name')->all())->toBe(['In Draft']);
});

it('never exposes password or secret_token outside blueprint fields', function () {
    $product = seedProduct(['name' => 'Secretive', 'slug' => 'secretive']);
    $token = makeApiToken(['read', 'write']);

    $rest = $this->getJson('/api/crom/resources/products/'.$product->id, [
        'Authorization' => 'Bearer '.$token,
    ]);
    $rest->assertOk();
    $payload = $rest->json('data');
    expect($payload)->toHaveKey('name')
        ->and($payload)->toHaveKey('id')
        ->and($payload)->toHaveKey('title')
        ->and($payload)->not->toHaveKey('password')
        ->and($payload)->not->toHaveKey('secret_token')
        ->and($payload)->not->toHaveKey('secret')
        ->and(json_encode($payload))->not->toContain('hunter2')
        ->and(json_encode($payload))->not->toContain('tok_secret_abc');

    config(['crom.graphql.enabled' => true, 'crom.graphql.write' => true]);
    app(\Crom\GraphQL\SchemaCache::class)->forget();

    $gql = $this->postJson('/graphql', [
        'query' => '{ resource(resource: "products", id: "'.$product->id.'") { id title ... on Resource_Products { name values } } }',
    ], ['Authorization' => 'Bearer '.$token]);
    $gql->assertOk();
    $gqlData = $gql->json('data.resource');
    expect($gqlData['name'])->toBe('Secretive')
        ->and($gqlData['values'] ?? [])->not->toHaveKey('password')
        ->and($gqlData['values'] ?? [])->not->toHaveKey('secret_token')
        ->and(json_encode($gqlData))->not->toContain('hunter2')
        ->and(json_encode($gqlData))->not->toContain('tok_secret_abc');

    writeView('products/show.crom.html', '{{ record | json }}{{ dump :var="record" }}');
    config(['app.debug' => true]);
    $html = $this->get('/products/secretive')->assertOk()->getContent();
    expect($html)->toContain('Secretive')
        ->and($html)->not->toContain('hunter2')
        ->and($html)->not->toContain('tok_secret_abc');

    config([
        'crom.search.indexes.site.fields' => [
            'title' => 10,
            'name' => 10,
            'password' => 99,
            'secret_token' => 99,
        ],
    ]);
    app(\Crom\Search\SearchManager::class)->rebuild('site');
    expect(Crom::search('site')->query('Secretive')->get())->not->toBeEmpty()
        ->and(Crom::search('site')->query('hunter2')->get())->toBeEmpty()
        ->and(Crom::search('site')->query('tok_secret_abc')->get())->toBeEmpty();

    $resource = Crom::resource('products');
    $doc = app(\Crom\Search\DocumentFactory::class)->fromResource(
        $resource,
        $product,
        ['title' => 10, 'name' => 10, 'password' => 99, 'secret_token' => 99],
    );
    expect($doc->fields)->toHaveKey('name')
        ->and($doc->fields)->not->toHaveKey('password')
        ->and($doc->fields)->not->toHaveKey('secret_token');
});

it('enforces read_only: no CP create/edit/delete, bulk delete, REST or GraphQL writes', function () {
    config([
        'crom.resources.products.read_only' => true,
        'crom.graphql.write' => true,
    ]);
    Crom::flushRepositories();
    app(\Crom\GraphQL\SchemaCache::class)->forget();

    $product = seedProduct(['name' => 'Locked', 'slug' => 'locked']);
    loginToCp();

    $this->get(route('crom.resources.show', 'products'))
        ->assertOk()
        ->assertDontSee(__('Create'), false);

    $this->get(route('crom.resources.create', 'products'))->assertForbidden();

    Livewire::test('crom-resource-list', ['resource' => 'products'])
        ->assertDontSeeHtml('wire:click="bulk(\'delete\')"')
        ->set('selected', [(string) $product->id])
        ->call('bulk', 'delete')
        ->assertForbidden();

    expect(Product::query()->where('slug', 'locked')->exists())->toBeTrue();

    Livewire::test('crom-resource-editor', ['resource' => 'products', 'id' => $product->id])
        ->assertDontSee(__('Save'), false)
        ->assertDontSee(__('Delete'), false)
        ->call('save')
        ->assertForbidden();

    Livewire::test('crom-resource-editor', ['resource' => 'products'])
        ->assertForbidden();

    $token = makeApiToken(['read', 'write']);

    $this->postJson('/api/crom/resources/products', [
        'name' => 'Nope',
        'slug' => 'nope',
    ], ['Authorization' => 'Bearer '.$token])->assertForbidden();

    $this->patchJson('/api/crom/resources/products/'.$product->id, [
        'name' => 'Changed',
        'slug' => 'locked',
    ], ['Authorization' => 'Bearer '.$token])->assertForbidden();

    $this->deleteJson('/api/crom/resources/products/'.$product->id, [], [
        'Authorization' => 'Bearer '.$token,
    ])->assertForbidden();

    expect(Product::query()->find($product->id)->name)->toBe('Locked');

    $create = $this->postJson('/graphql', [
        'query' => 'mutation { createResource(resource: "products", data: { name: "Gql Nope", slug: "gql-nope", price: 1, in_stock: true }) { id } }',
    ], ['Authorization' => 'Bearer '.$token]);
    expect($create->json('errors.0.message'))->toContain('read-only');

    $update = $this->postJson('/graphql', [
        'query' => 'mutation { updateResource(resource: "products", id: "'.$product->id.'", data: { name: "Hacked" }) { id } }',
    ], ['Authorization' => 'Bearer '.$token]);
    expect($update->json('errors.0.message'))->toContain('read-only');

    $delete = $this->postJson('/graphql', [
        'query' => 'mutation { deleteResource(resource: "products", id: "'.$product->id.'") }',
    ], ['Authorization' => 'Bearer '.$token]);
    expect($delete->json('errors.0.message'))->toContain('read-only')
        ->and(Product::query()->where('slug', 'locked')->exists())->toBeTrue();
});
