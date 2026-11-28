# Building Crom add-ons

Add-ons are Composer packages that declare `extra.crom` and extend `Crom\Addon\AddonServiceProvider`. They can register fieldtypes, tags, modifiers, CP widgets, permissions, routes, assets, listeners, commands, settings blueprints, search drivers, storage drivers and Settings tabs.

## Versioning policy

Crom follows **semver** once `1.0.0` lands (Phase 3 ends there). Until then the package version is `0.x` (`Crom::VERSION`).

**Breaking** (requires a major bump after 1.0, or a minor bump while still on 0.x if unavoidable):

- Removing or renaming an `@api` method/class
- Changing the meaning of declarative AddonServiceProvider properties
- Changing stored content formats without a converter

**Non-breaking:**

- Adding `@api` methods or new extension points
- New optional config keys
- Internal refactors without `@api` surface changes

Mark every stable surface with `@api` in the docblock. Everything else is internal and may change without notice.

## Discovery

```json
"extra": {
  "crom": {
    "name": "My Add-on",
    "description": "…",
    "version": "1.0.0",
    "author": "You",
    "handle": "my_addon",
    "provider": "Vendor\\MyAddon\\ServiceProvider",
    "settings": "resources/blueprints/settings.yaml",
    "crom": "^0.1"
  }
}
```

`crom` is a version constraint against `Crom::VERSION`. Incompatible packages are **not booted** and show as “Incompatible” under Tools → Add-ons.

Enable/disable from the CP (`addons.edit`) without uninstalling. Disabled add-ons are skipped on boot. Boot exceptions are caught, logged, and reported in the CP — the site keeps running.

## AddonServiceProvider

```php
use Crom\Addon\AddonServiceProvider;

class ServiceProvider extends AddonServiceProvider
{
    protected array $fieldtypes = [Rating::class];
    protected array $tags = ['weather' => WeatherTag::class];
    protected array $modifiers = []; // callables
    protected array $widgets = [
        'stats' => ['title' => 'Stats', 'view' => 'my-addon::widgets.stats'],
    ];
    protected array $permissions = [
        ['key' => 'my_addon.run', 'label' => 'Run', 'group' => 'My Add-on'],
    ];
    protected array $scripts = ['addon.js'];      // resources/dist
    protected array $stylesheets = ['addon.css'];
    protected array $nav = [[
        'section' => 'Tools', 'route' => 'crom.my.index',
        'label' => 'My page', 'icon' => 'puzzle', 'can' => 'my_addon.run',
    ]];
    protected array $listeners = [EntrySaved::class => Listener::class];
    protected array $commands = [MyCommand::class];
    protected ?string $blueprints = 'resources/blueprints/settings.yaml';
    protected array $searchDrivers = ['my_driver' => [MyDriver::class, 'factory']];
    protected array $storageDrivers = ['my_store' => fn () => …];
    protected array $settingsTabs = [
        'my' => ['label' => 'My', 'view' => 'my-addon::settings', 'permission' => 'my_addon.run'],
    ];
}
```

Set `$cpRoutes` / `$routes` callables in `register()` to add CP (auth) and front-end routes. Dist assets are served from `/crom/_addon/{handle}/{file}` — never from a CDN.

Read settings with `$this->setting('key')`. Env fields in the settings blueprint store only the env var name:

```yaml
- handle: api_key
  field:
    type: env
    display: API key
    env: MY_ADDON_API_KEY
```

## Extension points

| Point | How |
|---|---|
| Fieldtypes | `$fieldtypes` or `Crom::fieldtype()` |
| Tags | `$tags` or `Crom::tag()` |
| Modifiers | `$modifiers` or `Crom::modifier()` |
| Widgets | `$widgets` (dashboard) |
| Permissions | `$permissions` (merged into CP catalog) |
| CP / web routes | `$cpRoutes` / `$routes` |
| Scripts / styles | `$scripts` / `$stylesheets` under `resources/dist` |
| Nav | `$nav` |
| Listeners | `$listeners` |
| Commands | `$commands` |
| Settings blueprint | `$blueprints` / `extra.crom.settings` |
| Search drivers | `$searchDrivers` (name → factory) |
| Storage drivers | `$storageDrivers` (name → factory) |
| Settings tabs | `$settingsTabs` |

## Events (listen with `$listeners`)

`EntrySaving`, `EntrySaved`, `EntryDeleted`, `TermSaved`, `TermDeleted`, `GlobalSaved`, `AssetSaved`, `AssetDeleted`, `UserSaved`, `UserDeleted`, `MenuSaved`, `MenuDeleted`, `FormSubmitted`, `RedirectSaved`, `SettingsSaved`, `ResourceSaved`, `ResourceDeleted`.

## Scaffolding

```bash
php artisan crom:make-addon vendor/name
php artisan crom:make-fieldtype Rating --addon=packages/vendor-name
php artisan crom:make-tag Weather --addon=…
php artisan crom:make-modifier reverse --addon=…
php artisan crom:make-widget stats --addon=…
```

Each stub includes a small Pest test. `crom:make-addon` prints path-repository install instructions.

## Build your first add-on

1. `php artisan crom:make-addon acme/hello`
2. Add a Composer path repository and `composer require acme/hello:@dev`
3. Implement a tag in `$tags` (or `crom:make-tag`)
4. Visit Tools → Add-ons — you should see it Active
5. Open Settings on the add-on if you declared a blueprint
6. Ship `resources/dist` assets with the package; never load CDNs on the server

See `packages/crom-example-addon` for a complete reference that registers every extension point.
