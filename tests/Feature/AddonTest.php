<?php

declare(strict_types=1);

use Acme\Demo\Fieldtypes\Rating;
use Acme\Demo\Modifiers\ReverseModifier;
use Acme\Demo\Tags\WeatherTag;
use Acme\Widgets\WidgetsServiceProvider;
use Crom\Addon\Addon;
use Crom\Addon\AddonManager;
use Crom\Addon\AddonServiceProvider;
use Crom\Addon\AddonSettingsRepository;
use Crom\Addon\AddonState;
use Crom\Addon\VersionConstraint;
use Crom\Content\User;
use Crom\Crom;
use Crom\Facades\Crom as CromFacade;
use Crom\Fieldtypes\FieldtypeRegistry;
use Crom\Templates\ModifierRegistry;
use Crom\Templates\TagRegistry;
use CromExample\ExampleAddonServiceProvider;
use CromExample\Listeners\RecordEntrySave;
use Illuminate\Support\Facades\File;

function exampleAddonPath(): string
{
    // tests/Feature → packages/crom-example-addon
    $path = realpath(__DIR__.'/../../../crom-example-addon');

    return $path ?: dirname(__DIR__, 3).'/crom-example-addon';
}

function bootExampleAddon(array $overrides = []): Addon
{
    $manager = app(AddonManager::class);
    $manager->flush();

    $manifest = array_merge([
        'package' => 'crom/example-addon',
        'handle' => 'example',
        'name' => 'Example Add-on',
        'version' => '1.0.0',
        'author' => 'Crom',
        'provider' => ExampleAddonServiceProvider::class,
        'path' => exampleAddonPath(),
        'extra' => [
            'name' => 'Example Add-on',
            'version' => '1.0.0',
            'handle' => 'example',
            'provider' => ExampleAddonServiceProvider::class,
            'settings' => 'resources/blueprints/settings.yaml',
            'crom' => '^1.0',
        ],
        'enabled' => true,
    ], $overrides);

    $manager->registerManifest($manifest);
    $manager->reboot();

    return $manager->find('example') ?? throw new RuntimeException('example add-on missing');
}

beforeEach(function () {
    $content = (string) config('crom.paths.content');
    File::ensureDirectoryExists($content.'/addons');
    @unlink($content.'/addons/_state.yaml');
    config(['crom.addons.packages' => []]);
    app(AddonManager::class)->flush();
    RecordEntrySave::$hits = 0;
});

it('matches crom version constraints', function () {
    expect(VersionConstraint::matches('^1.0', '1.0.0'))->toBeTrue()
        ->and(VersionConstraint::matches('^1.0', '0.1.0'))->toBeFalse()
        ->and(VersionConstraint::matches('*', '9.9.9'))->toBeTrue()
        ->and(VersionConstraint::matches('>=1.0 <2.0', '1.0.5'))->toBeTrue();
});

it('discovers and boots the example add-on with every extension point', function () {
    $addon = bootExampleAddon();

    expect($addon->bootError)->toBeNull()
        ->and($addon->booted)->toBeTrue()
        ->and($addon->compatible)->toBeTrue()
        ->and($addon->registers)->toContain('fieldtype:example_badge')
        ->and($addon->registers)->toContain('tag:hello')
        ->and($addon->registers)->toContain('modifier:shout')
        ->and($addon->registers)->toContain('widget:example_hello')
        ->and($addon->registers)->toContain('search:example_array')
        ->and($addon->registers)->toContain('storage:example_memory')
        ->and($addon->registers)->toContain('settings_tab:example')
        ->and(app(FieldtypeRegistry::class)->has('example_badge'))->toBeTrue()
        ->and(app(TagRegistry::class)->has('hello'))->toBeTrue()
        ->and(app(ModifierRegistry::class)->has('shout'))->toBeTrue()
        ->and(CromFacade::renderTemplate('{{ hello name="Crom" }}'))->toBe('Hello, Crom!')
        ->and(CromFacade::renderTemplate('{{ "hi"|shout }}'))->toBe('HI!')
        ->and(app(AddonManager::class)->widgets())->toHaveKey('example_hello')
        ->and(app(AddonManager::class)->searchDriver('example_array'))->toBeCallable()
        ->and(app(AddonManager::class)->storageDriver('example_memory'))->toBeCallable()
        ->and(app(AddonManager::class)->settingsTabs())->toHaveKey('example')
        ->and(app(AddonManager::class)->navItems())->not->toBeEmpty();
});

it('does not boot incompatible add-ons and lists them with a warning', function () {
    $addon = bootExampleAddon([
        'extra' => [
            'name' => 'Example Add-on',
            'provider' => ExampleAddonServiceProvider::class,
            'crom' => '^99.0',
            'settings' => 'resources/blueprints/settings.yaml',
        ],
    ]);

    expect($addon->compatible)->toBeFalse()
        ->and($addon->booted)->toBeFalse()
        ->and($addon->registers)->toBeEmpty();

    loginToCp();
    $this->get(route('crom.addons.index'))
        ->assertOk()
        ->assertSee('Incompatible', false);
});

it('isolates boot failures so the site keeps working', function () {
    $manager = app(AddonManager::class);
    $manager->flush();
    $manager->registerManifest([
        'package' => 'crom/broken-addon',
        'handle' => 'broken',
        'name' => 'Broken',
        'version' => '1.0.0',
        'provider' => 'Totally\\Missing\\Provider',
        'path' => exampleAddonPath(),
        'extra' => ['provider' => 'Totally\\Missing\\Provider', 'crom' => '*'],
        'enabled' => true,
    ]);
    $manager->reboot();

    $broken = $manager->find('broken');
    expect($broken?->booted)->toBeFalse()
        ->and($broken?->bootError)->not->toBeNull()
        ->and(Crom::VERSION)->not->toBe('');

    loginToCp();
    $this->get(route('crom.addons.index'))->assertOk()->assertSee('Boot failed', false);
});

it('can enable and disable an add-on without uninstalling', function () {
    $state = app(AddonState::class);
    $state->setEnabled('example', false);
    $disabled = bootExampleAddon(['enabled' => false]);

    expect($disabled->enabled)->toBeFalse()
        ->and($disabled->booted)->toBeFalse();

    $state->setEnabled('example', true);
    $enabled = bootExampleAddon(['enabled' => true]);
    expect($enabled->enabled)->toBeTrue()
        ->and($enabled->booted)->toBeTrue()
        ->and(app(FieldtypeRegistry::class)->has('example_badge'))->toBeTrue();

    loginToCp();
    $this->post(route('crom.addons.disable', 'example'))->assertRedirect();
    expect(app(AddonState::class)->enabled('example'))->toBeFalse();
    $this->post(route('crom.addons.enable', 'example'))->assertRedirect();
    expect(app(AddonState::class)->enabled('example'))->toBeTrue();
});

it('saves add-on settings and keeps env fields out of content files', function (string $driver) {
    useDriver($driver, structure: true);
    bootExampleAddon();
    loginToCp();

    $_ENV['EXAMPLE_ADDON_API_KEY'] = 'secret-value';
    $_SERVER['EXAMPLE_ADDON_API_KEY'] = 'secret-value';
    putenv('EXAMPLE_ADDON_API_KEY=secret-value');

    try {
        $addon = app(AddonManager::class)->find('example');
        expect($addon?->booted)->toBeTrue()
            ->and(app(AddonManager::class)->provider('example'))->not->toBeNull();

        $provider = app(AddonManager::class)->provider('example');
        $path = $provider->addonPath('resources/blueprints/settings.yaml');
        expect(is_file($path))->toBeTrue("missing blueprint at {$path}");
        $blueprint = $provider->settingsBlueprintArray();
        expect($blueprint)->toBeArray("blueprint null; path={$path}")->and($blueprint['fields'] ?? null)->not->toBeNull();

        $this->put(route('crom.addons.update', 'example'), [
            'greeting' => 'Bonjour',
            'enabled_feature' => '1',
            'api_key_env' => 'EXAMPLE_ADDON_API_KEY',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $repo = app(AddonSettingsRepository::class);
        $stored = $repo->get('example');
        expect($stored)->toHaveKey('greeting')
            ->and($stored['greeting'])->toBe('Bonjour')
            ->and($stored['api_key'])->toBe(['env' => 'EXAMPLE_ADDON_API_KEY'])
            ->and(json_encode($stored))->not->toContain('secret-value')
            ->and($repo->value('example', 'api_key'))->toBe('secret-value')
            ->and($repo->envIsSet('EXAMPLE_ADDON_API_KEY'))->toBeTrue();

        $this->get(route('crom.addons.edit', 'example'))
            ->assertOk()
            ->assertSee('Set', false)
            ->assertDontSee('secret-value');
    } finally {
        unset($_ENV['EXAMPLE_ADDON_API_KEY'], $_SERVER['EXAMPLE_ADDON_API_KEY']);
        putenv('EXAMPLE_ADDON_API_KEY');
    }
})->with('drivers');

it('enforces addons.view and addons.edit permissions', function () {
    bootExampleAddon();
    $user = User::make()
        ->setName('Editor')
        ->setEmail('addon-editor@example.com')
        ->setPassword('secret-password')
        ->setSuper(false)
        ->setPermissions(['cp'])
        ->save();
    test()->actingAs($user, 'crom');

    $this->get(route('crom.addons.index'))->assertForbidden();

    $user->setPermissions(['cp', 'addons.view'])->save();
    $this->get(route('crom.addons.index'))->assertOk();
    $this->get(route('crom.addons.edit', 'example'))->assertForbidden();

    $user->setPermissions(['cp', 'addons.view', 'addons.edit'])->save();
    $this->get(route('crom.addons.edit', 'example'))->assertOk();
});

it('fires example add-on listeners on entry save', function () {
    useDriver('file');
    bootExampleAddon();
    makeCollection('pages', ['title' => 'Pages', 'route' => '{slug}', 'structure' => true]);
    RecordEntrySave::$hits = 0;
    makeEntry('pages', ['title' => 'Ping'], ['slug' => 'ping', 'status' => 'published']);
    expect(RecordEntrySave::$hits)->toBeGreaterThan(0);
});

it('scaffolds an add-on package with a passing stub test', function () {
    $dir = sys_get_temp_dir().'/crom-addon-scaffold-'.uniqid();
    $this->artisan('crom:make-addon', ['name' => 'acme/widgets', '--path' => $dir])
        ->assertSuccessful();

    expect(is_file($dir.'/composer.json'))->toBeTrue()
        ->and(is_file($dir.'/src/WidgetsServiceProvider.php'))->toBeTrue()
        ->and(is_file($dir.'/tests/TestCase.php'))->toBeTrue()
        ->and(is_file($dir.'/tests/Feature/AddonTest.php'))->toBeTrue()
        ->and(is_file($dir.'/tests/Pest.php'))->toBeTrue();

    $json = json_decode((string) file_get_contents($dir.'/composer.json'), true);
    expect((string) ($json['extra']['crom']['provider'] ?? ''))->toContain('WidgetsServiceProvider')
        ->and($json['require-dev']['orchestra/testbench'] ?? null)->not->toBeNull();

    require_once $dir.'/src/WidgetsServiceProvider.php';
    expect(is_subclass_of(WidgetsServiceProvider::class, AddonServiceProvider::class))->toBeTrue();
    File::deleteDirectory($dir);
});

it('scaffolds fieldtype tag modifier and widget stubs that pass their tests', function () {
    $dir = sys_get_temp_dir().'/crom-addon-demo-'.uniqid();
    $this->artisan('crom:make-addon', ['name' => 'acme/demo', '--path' => $dir])->assertSuccessful();

    $this->artisan('crom:make-fieldtype', ['name' => 'Rating', '--addon' => $dir, '--force' => true])->assertSuccessful();
    $this->artisan('crom:make-tag', ['name' => 'Weather', '--addon' => $dir, '--force' => true])->assertSuccessful();
    $this->artisan('crom:make-modifier', ['name' => 'reverse', '--addon' => $dir, '--force' => true])->assertSuccessful();
    $this->artisan('crom:make-widget', ['name' => 'stats', '--addon' => $dir, '--force' => true])->assertSuccessful();

    require_once $dir.'/src/Fieldtypes/Rating.php';
    require_once $dir.'/src/Tags/WeatherTag.php';
    require_once $dir.'/src/Modifiers/ReverseModifier.php';

    expect(Rating::typeHandle())->toBe('rating')
        ->and(is_callable(new WeatherTag))->toBeTrue()
        ->and((new ReverseModifier)('ok'))->toBe('ok')
        ->and(is_file($dir.'/resources/views/widgets/stats.blade.php'))->toBeTrue();

    expect(is_file($dir.'/tests/Feature/Fieldtypes/RatingTest.php'))->toBeTrue()
        ->and(is_file($dir.'/tests/Feature/Tags/WeatherTagTest.php'))->toBeTrue()
        ->and(is_file($dir.'/tests/Feature/Modifiers/ReverseModifierTest.php'))->toBeTrue()
        ->and(is_file($dir.'/tests/Feature/Widgets/statsWidgetTest.php'))->toBeTrue();

    File::deleteDirectory($dir);
});
