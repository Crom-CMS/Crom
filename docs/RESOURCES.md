# Custom resources

Expose any Eloquent model in the CP, templates, APIs and search via `config/crom.php`:

```php
'resources' => [
    'products' => [
        'model'       => App\Models\Product::class,
        'title'       => 'Products',
        'blueprint'   => 'products', // resources/blueprints/resources/products.yaml
        'title_field' => 'name',
        'listing'     => ['columns' => ['name', 'price', 'in_stock'], 'sort' => 'name'],
        'search'      => ['name', 'sku'],
        'route'       => '/products/{slug}', // optional front-end pages
        'template'    => 'products/show',
        'read_only'   => false,
        'sitemap'     => true, // opt-in
    ],
],
```

Generate a stub:

```bash
php artisan crom:make-resource App\\Models\\Product
```

## Templates

```
{{ resource:products limit="10" where="in_stock:true" sort="name:asc" }}
  {{ name }} — {{ price }}
{{ /resource:products }}
```

Alias: `{{ crom:resource:products }}…{{ /crom:resource:products }}`.

Blade / PHP: `Crom::resource('products')->query()` returns the Eloquent builder.

## Fieldtype

`resource` — pick one or many records from a configured resource. Optional `relation` syncs a `belongsTo` / `belongsToMany` on the parent model instead of storing ids on a column.

## Permissions

`resources`, `resources.{handle}`, `resources.{handle}.view|create|edit|delete`.

## Listing filters

Generated from blueprint fieldtypes (`select`, `radio`, `button_group`, `toggle`, `date`, `resource`). Combinable with search/sort, kept in the URL, and saveable like the entry list (`UserPreferences` key `resource:{handle}`).

## Data exposure

REST, GraphQL, template `| json` / `dump`, and the search index only expose blueprint fields plus `id` and `title_field` (and `url`/`uri` when routed). Other model attributes are never leaked, even if they are not in `$hidden`.

## `read_only`

When `read_only` is true: no Create/Save/Delete in the CP (UI hidden and Livewire/routes reject), bulk delete disabled, REST writes 403, GraphQL `createResource` / `updateResource` / `deleteResource` error with “read-only”.

## APIs

- REST: `GET/POST /api/crom/resources/{handle}`, `GET/PATCH/DELETE …/{id}` (gate: `crom.api.resources.resources`; writes blocked when `read_only`)
- GraphQL: `resources(resource: "products")`, `resource(resource: "products", id: "1")`; mutations `createResource` / `updateResource` / `deleteResource` when `crom.graphql.write` is on
- Search index searchables: `resource:products`
