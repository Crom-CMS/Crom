<?php

declare(strict_types=1);

namespace Crom\Addon;

use Crom\Facades\Crom;
use Crom\Fieldtypes\Fieldtype;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Base class for Crom add-ons. Declare extension points as properties; boot()
 * registers them. Mark your own public API with @api in docblocks.
 *
 * @api
 */
abstract class AddonServiceProvider extends ServiceProvider
{
    /** @var Addon|null Set by AddonManager before register/boot. */
    protected ?Addon $addon = null;

    /**
     * Fieldtype classes.
     *
     * @var list<class-string<Fieldtype>>
     */
    protected array $fieldtypes = [];

    /**
     * Tag name => invokable class or callable.
     *
     * @var array<string, callable|class-string>
     */
    protected array $tags = [];

    /**
     * Modifier name => callable.
     *
     * @var array<string, callable>
     */
    protected array $modifiers = [];

    /**
     * Dashboard widgets: handle => [title, view|callable].
     *
     * @var array<string, array{title: string, view?: string, render?: callable}>
     */
    protected array $widgets = [];

    /**
     * Extra CP permission keys (or catalog entries).
     *
     * @var list<string|array{key: string, label: string, group?: string}>
     */
    protected array $permissions = [];

    /**
     * CP routes closure receiving the Route registrar (already under crom. auth).
     *
     * @var (callable)|null
     */
    protected $cpRoutes = null;

    /**
     * Front-end / web routes closure.
     *
     * @var (callable)|null
     */
    protected $routes = null;

    /**
     * Dist JS filenames relative to the add-on's resources/dist.
     *
     * @var list<string>
     */
    protected array $scripts = [];

    /**
     * Dist CSS filenames relative to the add-on's resources/dist.
     *
     * @var list<string>
     */
    protected array $stylesheets = [];

    /**
     * CP nav items.
     *
     * @var list<array{section?: string, route: string, match?: string, icon?: string, label: string, can?: string}>
     */
    protected array $nav = [];

    /**
     * Event class => listener class|callable.
     *
     * @var array<class-string, class-string|callable|array{0: class-string, 1: string}>
     */
    protected array $listeners = [];

    /**
     * Artisan command classes.
     *
     * @var list<class-string>
     */
    protected array $commands = [];

    /**
     * Settings blueprint YAML path relative to the add-on root, or absolute.
     * Alternatively set extra.crom.settings in composer.json.
     */
    protected ?string $blueprints = null;

    /**
     * Search driver name => factory callable returning SearchDriver.
     *
     * @var array<string, callable>
     */
    protected array $searchDrivers = [];

    /**
     * Storage driver name => factory (repository handle, app) => repository instance.
     *
     * @var array<string, callable>
     */
    protected array $storageDrivers = [];

    /**
     * Extra Settings tabs: handle => [label, view, permission?].
     *
     * @var array<string, array{label: string, view: string, permission?: string}>
     */
    protected array $settingsTabs = [];

    /**
     * @api
     */
    public function setAddon(Addon $addon): void
    {
        $this->addon = $addon;
    }

    /**
     * @api
     */
    public function addon(): ?Addon
    {
        return $this->addon;
    }

    /**
     * @api
     */
    public function register(): void
    {
        // Subclasses may bind services here.
    }

    /**
     * @api
     */
    public function boot(): void
    {
        // Only run when AddonManager called setAddon(). Ignore Laravel package auto-discovery.
        if ($this->addon === null) {
            return;
        }

        $this->bootFieldtypes();
        $this->bootTags();
        $this->bootModifiers();
        $this->bootWidgets();
        $this->bootPermissions();
        $this->bootNav();
        $this->bootListeners();
        $this->bootCommands();
        $this->bootAssets();
        $this->bootSearchDrivers();
        $this->bootStorageDrivers();
        $this->bootSettingsTabs();
        $this->bootRoutes();
    }

    /**
     * Absolute path to the add-on package root.
     *
     * @api
     */
    public function addonPath(string $path = ''): string
    {
        $base = $this->addon?->path ?? dirname((new \ReflectionClass(static::class))->getFileName(), 2);

        return $path === '' ? $base : $base.'/'.ltrim($path, '/');
    }

    /**
     * Read an add-on setting (resolves env-backed fields).
     *
     * @api
     */
    public function setting(string $key, mixed $default = null): mixed
    {
        $handle = $this->addon?->handle ?? '';

        return app(AddonSettingsRepository::class)->value($handle, $key, $default);
    }

    /**
     * @return list<string>
     */
    public function registeredSummary(): array
    {
        $items = [];
        foreach ($this->fieldtypes as $class) {
            $items[] = 'fieldtype:'.(is_subclass_of($class, Fieldtype::class) ? $class::typeHandle() : class_basename($class));
        }
        foreach (array_keys($this->tags) as $name) {
            $items[] = 'tag:'.$name;
        }
        foreach (array_keys($this->modifiers) as $name) {
            $items[] = 'modifier:'.$name;
        }
        foreach (array_keys($this->widgets) as $name) {
            $items[] = 'widget:'.$name;
        }
        foreach ($this->permissions as $perm) {
            $items[] = 'permission:'.(is_array($perm) ? ($perm['key'] ?? '') : $perm);
        }
        foreach ($this->nav as $item) {
            $items[] = 'nav:'.($item['label'] ?? $item['route'] ?? '');
        }
        foreach (array_keys($this->listeners) as $event) {
            $items[] = 'listener:'.class_basename($event);
        }
        foreach ($this->commands as $command) {
            $items[] = 'command:'.class_basename($command);
        }
        foreach ($this->scripts as $script) {
            $items[] = 'script:'.$script;
        }
        foreach ($this->stylesheets as $style) {
            $items[] = 'stylesheet:'.$style;
        }
        foreach (array_keys($this->searchDrivers) as $name) {
            $items[] = 'search:'.$name;
        }
        foreach (array_keys($this->storageDrivers) as $name) {
            $items[] = 'storage:'.$name;
        }
        foreach (array_keys($this->settingsTabs) as $name) {
            $items[] = 'settings_tab:'.$name;
        }
        if ($this->cpRoutes) {
            $items[] = 'cp_routes';
        }
        if ($this->routes) {
            $items[] = 'routes';
        }
        if ($this->blueprints || $this->addon?->settingsBlueprint()) {
            $items[] = 'settings_blueprint';
        }

        return array_values(array_filter($items));
    }

    protected function bootFieldtypes(): void
    {
        foreach ($this->fieldtypes as $class) {
            Crom::fieldtype($class);
        }
    }

    protected function bootTags(): void
    {
        foreach ($this->tags as $name => $handler) {
            Crom::tag($name, $handler);
        }
    }

    protected function bootModifiers(): void
    {
        foreach ($this->modifiers as $name => $callable) {
            Crom::modifier($name, $callable);
        }
    }

    protected function bootWidgets(): void
    {
        if ($this->widgets === []) {
            return;
        }
        app(AddonManager::class)->registerWidgets($this->addon?->handle ?? static::class, $this->widgets);
    }

    protected function bootPermissions(): void
    {
        if ($this->permissions === []) {
            return;
        }
        app(AddonManager::class)->registerPermissions($this->addon?->handle ?? static::class, $this->permissions);
    }

    protected function bootNav(): void
    {
        if ($this->nav === []) {
            return;
        }
        app(AddonManager::class)->registerNav($this->addon?->handle ?? static::class, $this->nav);
    }

    protected function bootListeners(): void
    {
        foreach ($this->listeners as $event => $listener) {
            Event::listen($event, $listener);
        }
    }

    protected function bootCommands(): void
    {
        if ($this->commands !== [] && $this->app->runningInConsole()) {
            $this->commands($this->commands);
        }
    }

    protected function bootAssets(): void
    {
        if ($this->scripts === [] && $this->stylesheets === []) {
            return;
        }
        app(AddonManager::class)->registerAssets(
            $this->addon?->handle ?? 'addon',
            $this->scripts,
            $this->stylesheets,
            $this->addonPath('resources/dist'),
        );
    }

    protected function bootSearchDrivers(): void
    {
        foreach ($this->searchDrivers as $name => $factory) {
            app(AddonManager::class)->registerSearchDriver($name, $factory);
        }
    }

    protected function bootStorageDrivers(): void
    {
        foreach ($this->storageDrivers as $name => $factory) {
            app(AddonManager::class)->registerStorageDriver($name, $factory);
        }
    }

    protected function bootSettingsTabs(): void
    {
        foreach ($this->settingsTabs as $handle => $tab) {
            app(AddonManager::class)->registerSettingsTab($handle, $tab);
        }
    }

    protected function bootRoutes(): void
    {
        if ($this->cpRoutes) {
            app(AddonManager::class)->registerCpRoutes($this->addon?->handle ?? static::class, $this->cpRoutes);
        }
        if ($this->routes) {
            app(AddonManager::class)->registerWebRoutes($this->addon?->handle ?? static::class, $this->routes);
        }
    }

    /**
     * Resolve the settings blueprint definition (array) for the CP form.
     *
     * @return array<string, mixed>|null
     */
    public function settingsBlueprintArray(): ?array
    {
        $relative = $this->blueprints ?: $this->addon?->settingsBlueprint();
        if (! $relative) {
            return null;
        }

        $path = str_starts_with($relative, '/') || preg_match('#^[A-Za-z]:\\\\#', $relative)
            ? $relative
            : $this->addonPath($relative);

        if (! is_file($path)) {
            return null;
        }

        $parsed = \Crom\Support\Yaml::parseFile($path);

        return is_array($parsed) ? $parsed : null;
    }
}
