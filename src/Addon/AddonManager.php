<?php

declare(strict_types=1);

namespace Crom\Addon;

use Composer\InstalledVersions;
use Crom\Crom;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Discovers Composer packages with extra.crom, boots compatible & enabled ones safely.
 *
 * @api
 */
class AddonManager
{
    /** @var array<string, Addon> */
    private array $addons = [];

    private bool $discovered = false;

    private bool $booted = false;

    /** @var array<string, array<string, array{title: string, view?: string, render?: callable}>> */
    private array $widgets = [];

    /** @var array<string, list<string|array{key: string, label: string, group?: string}>> */
    private array $permissions = [];

    /** @var array<string, list<array{section?: string, route: string, match?: string, icon?: string, label: string, can?: string}>> */
    private array $nav = [];

    /** @var array<string, array{scripts: list<string>, stylesheets: list<string>, dist: string}> */
    private array $assets = [];

    /** @var array<string, callable> */
    private array $searchDrivers = [];

    /** @var array<string, callable> */
    private array $storageDrivers = [];

    /** @var array<string, array{label: string, view: string, permission?: string}> */
    private array $settingsTabs = [];

    /** @var array<string, callable> */
    private array $cpRouteCallbacks = [];

    /** @var array<string, callable> */
    private array $webRouteCallbacks = [];

    /** @var array<string, true> */
    private array $mappedCpOwners = [];

    /** @var array<string, AddonServiceProvider> */
    private array $providers = [];

    public function __construct(
        private readonly Application $app,
        private readonly AddonState $state,
    ) {}

    /**
     * @return array<string, Addon>
     *
     * @api
     */
    public function all(): array
    {
        $this->discover();

        return $this->addons;
    }

    /**
     * @api
     */
    public function find(string $handle): ?Addon
    {
        $this->discover();

        return $this->addons[$handle] ?? null;
    }

    /**
     * Discover packages then boot enabled compatible add-ons (isolated failures).
     *
     * @api
     */
    public function bootAll(): void
    {
        if ($this->booted) {
            return;
        }
        $this->booted = true;
        $this->discover();

        foreach ($this->addons as $addon) {
            if (! $addon->compatible) {
                continue;
            }
            if (! $addon->enabled) {
                continue;
            }

            try {
                $this->bootAddon($addon);
            } catch (\Throwable $e) {
                $addon->booted = false;
                $addon->bootError = $e->getMessage();
                Log::error('Crom add-on boot failed: '.$addon->package, [
                    'exception' => $e,
                ]);
            }
        }

        $this->loadDeferredRoutes();
    }

    /**
     * Force rediscovery (tests).
     *
     * @api
     */
    public function flush(): void
    {
        $this->discovered = false;
        $this->booted = false;
        $this->addons = [];
        $this->widgets = [];
        $this->permissions = [];
        $this->nav = [];
        $this->assets = [];
        $this->searchDrivers = [];
        $this->storageDrivers = [];
        $this->settingsTabs = [];
        $this->cpRouteCallbacks = [];
        $this->webRouteCallbacks = [];
        $this->mappedCpOwners = [];
        $this->providers = [];
    }

    /**
     * Boot (or re-boot) discovered add-ons. Used by tests after registerManifest.
     *
     * @api
     */
    public function reboot(): void
    {
        $this->booted = false;
        $this->widgets = [];
        $this->permissions = [];
        $this->nav = [];
        $this->assets = [];
        $this->searchDrivers = [];
        $this->storageDrivers = [];
        $this->settingsTabs = [];
        $this->cpRouteCallbacks = [];
        $this->webRouteCallbacks = [];
        $this->mappedCpOwners = [];
        $this->providers = [];
        foreach ($this->addons as $addon) {
            $addon->booted = false;
            $addon->bootError = null;
            $addon->registers = [];
        }
        $this->bootAll();
        $this->mapCpRoutes();
    }

    /**
     * Register an add-on manually (tests / path packages not yet in InstalledVersions).
     *
     * @api
     */
    public function registerManifest(array $manifest): Addon
    {
        $addon = $this->addonFromManifest($manifest);
        $this->addons[$addon->handle] = $addon;
        $this->discovered = true;

        return $addon;
    }

    public function enable(string $handle): void
    {
        $this->state->setEnabled($handle, true);
        if ($addon = $this->find($handle)) {
            $addon->enabled = true;
        }
    }

    public function disable(string $handle): void
    {
        $this->state->setEnabled($handle, false);
        if ($addon = $this->find($handle)) {
            $addon->enabled = false;
        }
    }

    /**
     * @param  array<string, array{title: string, view?: string, render?: callable}>  $widgets
     */
    public function registerWidgets(string $owner, array $widgets): void
    {
        $this->widgets[$owner] = $widgets;
    }

    /**
     * @return array<string, array{title: string, view?: string, render?: callable, handle: string}>
     */
    public function widgets(): array
    {
        $out = [];
        foreach ($this->widgets as $widgets) {
            foreach ($widgets as $handle => $meta) {
                $out[$handle] = array_merge($meta, ['handle' => $handle]);
            }
        }

        return $out;
    }

    /**
     * @param  list<string|array{key: string, label: string, group?: string}>  $permissions
     */
    public function registerPermissions(string $owner, array $permissions): void
    {
        $this->permissions[$owner] = $permissions;
    }

    /**
     * @return list<string|array{key: string, label: string, group?: string}>
     */
    public function permissions(): array
    {
        $out = [];
        foreach ($this->permissions as $perms) {
            foreach ($perms as $perm) {
                $out[] = $perm;
            }
        }

        return $out;
    }

    /**
     * @param  list<array{section?: string, route: string, match?: string, icon?: string, label: string, can?: string}>  $items
     */
    public function registerNav(string $owner, array $items): void
    {
        $this->nav[$owner] = $items;
    }

    /**
     * @return list<array{section?: string, route: string, match?: string, icon?: string, label: string, can?: string}>
     */
    public function navItems(): array
    {
        $out = [];
        foreach ($this->nav as $items) {
            foreach ($items as $item) {
                $out[] = $item;
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $scripts
     * @param  list<string>  $stylesheets
     */
    public function registerAssets(string $handle, array $scripts, array $stylesheets, string $dist): void
    {
        $this->assets[$handle] = compact('scripts', 'stylesheets', 'dist');
    }

    /**
     * @return array<string, array{scripts: list<string>, stylesheets: list<string>, dist: string}>
     */
    public function assets(): array
    {
        return $this->assets;
    }

    public function registerSearchDriver(string $name, callable $factory): void
    {
        $this->searchDrivers[$name] = $factory;
    }

    public function searchDriver(string $name): ?callable
    {
        return $this->searchDrivers[$name] ?? null;
    }

    /**
     * @return array<string, callable>
     */
    public function searchDrivers(): array
    {
        return $this->searchDrivers;
    }

    public function registerStorageDriver(string $name, callable $factory): void
    {
        $this->storageDrivers[$name] = $factory;
    }

    public function storageDriver(string $name): ?callable
    {
        return $this->storageDrivers[$name] ?? null;
    }

    /**
     * @param  array{label: string, view: string, permission?: string}  $tab
     */
    public function registerSettingsTab(string $handle, array $tab): void
    {
        $this->settingsTabs[$handle] = $tab;
    }

    /**
     * @return array<string, array{label: string, view: string, permission?: string}>
     */
    public function settingsTabs(): array
    {
        return $this->settingsTabs;
    }

    public function registerCpRoutes(string $owner, callable $callback): void
    {
        $this->cpRouteCallbacks[$owner] = $callback;
    }

    public function registerWebRoutes(string $owner, callable $callback): void
    {
        $this->webRouteCallbacks[$owner] = $callback;
    }

    public function provider(string $handle): ?AddonServiceProvider
    {
        return $this->providers[$handle] ?? null;
    }

    private function discover(): void
    {
        if ($this->discovered) {
            return;
        }
        $this->discovered = true;

        $seen = [];

        // Installed Composer packages.
        if (class_exists(InstalledVersions::class)) {
            foreach (InstalledVersions::getInstalledPackages() as $package) {
                if (isset($seen[$package])) {
                    continue;
                }
                $seen[$package] = true;
                $this->tryLoadPackage($package);
            }
        }

        // Path packages under packages/* (dev / example add-ons before dump-autoload).
        $packagesRoot = base_path('packages');
        if (is_dir($packagesRoot)) {
            foreach (glob($packagesRoot.'/*/composer.json') ?: [] as $composerFile) {
                $json = json_decode((string) file_get_contents($composerFile), true);
                if (! is_array($json) || empty($json['extra']['crom'])) {
                    continue;
                }
                $name = (string) ($json['name'] ?? basename(dirname($composerFile)));
                if (isset($this->addons[$this->handleFromPackage($name, $json['extra']['crom'])])) {
                    continue;
                }
                $this->ingest($name, $json, dirname($composerFile));
            }
        }

        // Config-forced manifests (tests).
        foreach ((array) config('crom.addons.packages', []) as $manifest) {
            if (is_array($manifest)) {
                $this->registerManifest($manifest);
            }
        }
    }

    private function tryLoadPackage(string $package): void
    {
        try {
            $path = InstalledVersions::getInstallPath($package);
        } catch (\Throwable) {
            return;
        }
        if (! $path || ! is_file($path.'/composer.json')) {
            return;
        }
        $json = json_decode((string) file_get_contents($path.'/composer.json'), true);
        if (! is_array($json) || empty($json['extra']['crom'])) {
            return;
        }
        $this->ingest($package, $json, $path);
    }

    /**
     * @param  array<string, mixed>  $json
     */
    private function ingest(string $package, array $json, string $path): void
    {
        $extra = (array) $json['extra']['crom'];
        $handle = $this->handleFromPackage($package, $extra);
        if (isset($this->addons[$handle])) {
            return;
        }

        $version = (string) ($extra['version'] ?? $json['version'] ?? '0.0.0');
        try {
            if (class_exists(InstalledVersions::class) && InstalledVersions::isInstalled($package)) {
                $version = InstalledVersions::getPrettyVersion($package) ?: $version;
            }
        } catch (\Throwable) {
            // keep extra/version
        }
        $version = ltrim($version, 'vV');
        if (str_starts_with($version, 'dev-')) {
            $version = (string) ($extra['version'] ?? '0.1.0');
        }

        $constraint = isset($extra['crom']) ? (string) $extra['crom'] : (isset($extra['crom_version']) ? (string) $extra['crom_version'] : null);
        $compatible = VersionConstraint::matches($constraint, Crom::VERSION);
        $enabled = $this->state->enabled($handle, true);

        $provider = (string) ($extra['provider'] ?? '');
        if ($provider === '' && ! empty($json['extra']['laravel']['providers'][0])) {
            $provider = (string) $json['extra']['laravel']['providers'][0];
        }

        $this->addons[$handle] = new Addon(
            package: $package,
            handle: $handle,
            name: (string) ($extra['name'] ?? Str::headline(str_replace(['/', '-'], ' ', $package))),
            description: (string) ($extra['description'] ?? $json['description'] ?? ''),
            version: $version,
            author: isset($extra['author']) ? (string) $extra['author'] : (isset($json['authors'][0]['name']) ? (string) $json['authors'][0]['name'] : null),
            provider: $provider,
            path: $path,
            extra: $extra,
            cromConstraint: $constraint,
            compatible: $compatible,
            enabled: $enabled,
        );
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    private function addonFromManifest(array $manifest): Addon
    {
        $package = (string) ($manifest['package'] ?? 'crom/test-addon');
        $extra = (array) ($manifest['extra'] ?? $manifest);
        $handle = (string) ($manifest['handle'] ?? $this->handleFromPackage($package, $extra));
        $constraint = isset($extra['crom']) ? (string) $extra['crom'] : null;
        $version = (string) ($manifest['version'] ?? $extra['version'] ?? '0.1.0');

        return new Addon(
            package: $package,
            handle: $handle,
            name: (string) ($manifest['name'] ?? $extra['name'] ?? $handle),
            description: (string) ($manifest['description'] ?? $extra['description'] ?? ''),
            version: $version,
            author: isset($manifest['author']) ? (string) $manifest['author'] : null,
            provider: (string) ($manifest['provider'] ?? $extra['provider'] ?? ''),
            path: (string) ($manifest['path'] ?? base_path()),
            extra: $extra,
            cromConstraint: $constraint,
            compatible: VersionConstraint::matches($constraint, Crom::VERSION),
            enabled: $this->state->enabled($handle, (bool) ($manifest['enabled'] ?? true)),
        );
    }

    private function bootAddon(Addon $addon): void
    {
        if ($addon->provider === '' || ! class_exists($addon->provider)) {
            throw new \RuntimeException("Add-on [{$addon->package}] provider [{$addon->provider}] not found.");
        }

        $class = $addon->provider;
        $provider = new $class($this->app);
        if (! $provider instanceof AddonServiceProvider) {
            throw new \RuntimeException("Add-on [{$addon->package}] provider must extend AddonServiceProvider.");
        }

        $provider->setAddon($addon);
        $provider->register();
        if (method_exists($provider, 'boot')) {
            $this->app->call([$provider, 'boot']);
        }

        $addon->booted = true;
        $addon->registers = $provider->registeredSummary();
        $this->providers[$addon->handle] = $provider;
    }

    private function loadDeferredRoutes(): void
    {
        foreach ($this->webRouteCallbacks as $callback) {
            try {
                $callback(Route::getFacadeRoot());
            } catch (\Throwable $e) {
                Log::error('Crom add-on web routes failed', ['exception' => $e]);
            }
        }
        // CP routes are merged from CromServiceProvider when loading cp.php.
    }

    /**
     * Invoke registered CP route callbacks (called from routes/cp.php group).
     */
    public function mapCpRoutes(): void
    {
        foreach ($this->cpRouteCallbacks as $owner => $callback) {
            if (isset($this->mappedCpOwners[$owner])) {
                continue;
            }
            $this->mappedCpOwners[$owner] = true;
            try {
                $callback(Route::getFacadeRoot());
            } catch (\Throwable $e) {
                unset($this->mappedCpOwners[$owner]);
                Log::error('Crom add-on CP routes failed', ['exception' => $e]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function handleFromPackage(string $package, array $extra): string
    {
        if (! empty($extra['handle']) && is_string($extra['handle'])) {
            return Str::slug($extra['handle'], '_');
        }

        $base = str_contains($package, '/') ? substr($package, strrpos($package, '/') + 1) : $package;

        return Str::slug($base, '_');
    }
}
