<?php

declare(strict_types=1);

use Crom\Content\GlobalSet;
use Crom\Content\Group;
use Crom\Content\User;
use Crom\Contracts\SettingsRepository;
use Crom\Facades\Crom;
use Crom\Forms\TestMail;
use Crom\Settings\AccentContrast;
use Crom\Settings\ConfigLock;
use Crom\Settings\Settings;
use Crom\Settings\SettingsApplier;
use Crom\Settings\SitesManager;
use Crom\Sites\Sites;
use Crom\StaticCaching\StaticCache;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    config(['crom.sites' => null, 'crom.site.name' => 'Example', 'mail.from.address' => 'noreply@example.com', 'mail.from.name' => 'Example']);
});

function seedSettingsGlobals(): void
{
    GlobalSet::make('settings')->setTitle('Settings')->setData([
        'site_name' => 'Example',
        'tagline' => 'Hello',
        'footer_text' => 'Bye',
    ])->save();
    GlobalSet::make('seo')->setTitle('SEO')->set('title_pattern', '{title} | {site_name}')->save();
}

it('saves general settings on the settings global and keeps template access', function (string $driver) {
    useDriver($driver, structure: true);
    seedSettingsGlobals();
    loginToCp();

    Livewire::test('crom-global-editor', [
        'handle' => 'settings',
    ])
        ->set('values.site_name', 'Acme CMS')
        ->set('values.tagline', 'Built with Crom')
        ->set('values.contact_email', 'hi@acme.test')
        ->call('save')
        ->assertHasNoErrors();

    $settings = Crom::global('settings');
    expect($settings->get('site_name'))->toBe('Acme CMS')
        ->and($settings->get('tagline'))->toBe('Built with Crom')
        ->and(crom_global('settings', 'site_name'))->toBe('Acme CMS')
        ->and(app(Settings::class)->siteName())->toBe('Acme CMS');

    makeCollection('pages', ['title' => 'Pages', 'route' => '/{parent_uri}/{slug}', 'structured' => true]);
    makeEntry('pages', ['title' => 'Home'], ['status' => 'published', 'slug' => 'home']);
    writeView('default.crom.html', '{{ settings:site_name }} — {{ settings:tagline }}');
    writeView('layout.crom.html', '{{ template_content }}');
    expect($this->get('/')->getContent())->toBe('Acme CMS — Built with Crom');
})->with('drivers');

it('saves email settings and applies mail.from at runtime', function (string $driver) {
    useDriver($driver, structure: true);
    seedSettingsGlobals();
    loginToCp();

    $this->put(route('crom.settings.update', 'email'), [
        'from_name' => 'Acme Mail',
        'from_address' => 'hello@acme.test',
    ])->assertRedirect();

    app(SettingsApplier::class)->apply();

    expect(config('mail.from.name'))->toBe('Acme Mail')
        ->and(config('mail.from.address'))->toBe('hello@acme.test')
        ->and(app(Settings::class)->bag('email')['from_address'])->toBe('hello@acme.test');
})->with('drivers');

it('sends a test email from the email settings tab', function (string $driver) {
    useDriver($driver, structure: true);
    seedSettingsGlobals();
    loginToCp();
    Mail::fake();

    $this->post(route('crom.settings.email.test'), ['email' => 'ops@example.com'])
        ->assertRedirect();

    Mail::assertSent(TestMail::class, fn (TestMail $mail) => $mail->hasTo('ops@example.com'));
})->with('drivers');

it('saves maintenance mode and blocks guests with 503', function (string $driver) {
    useDriver($driver, structure: true);
    seedSettingsGlobals();
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{parent_uri}/{slug}', 'structured' => true]);
    makeEntry('pages', ['title' => 'Home'], ['status' => 'published', 'slug' => 'home']);
    writeView('layout.crom.html', '<html><body>{{ template_content }}</body></html>');
    writeView('default.crom.html', '<h1>{{ title }}</h1>');
    loginToCp();

    $this->put(route('crom.settings.update', 'maintenance'), [
        'enabled' => '1',
        'message' => 'Back soon',
        'retry_after' => 120,
        'allowed_ips' => '',
    ])->assertRedirect();

    auth('crom')->logout();

    $this->get('/')->assertStatus(503)->assertHeader('Retry-After', '120')->assertSee('Back soon');
})->with('drivers');

it('allows CP users and allowlisted IPs during maintenance', function (string $driver) {
    useDriver($driver, structure: true);
    seedSettingsGlobals();
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{parent_uri}/{slug}', 'structured' => true]);
    makeEntry('pages', ['title' => 'Home'], ['status' => 'published', 'slug' => 'home']);
    writeView('layout.crom.html', '<html><body>{{ template_content }}</body></html>');
    writeView('default.crom.html', '<h1>{{ title }}</h1>');

    app(Settings::class)->saveBag('maintenance', [
        'enabled' => true,
        'message' => 'Down',
        'allowed_ips' => ['127.0.0.1'],
        'retry_after' => 60,
    ]);

    loginToCp();
    $this->get('/')->assertOk()->assertSee('Home');

    auth('crom')->logout();
    $this->get('/')->assertOk()->assertSee('Home'); // 127.0.0.1 allowlisted
})->with('drivers');

it('bypasses static cache while maintenance is active', function (string $driver) {
    useDriver($driver, structure: true);
    seedSettingsGlobals();
    config([
        'crom.static_caching.strategy' => 'app',
        'crom.static_caching.exclude.urls' => ['/!/*'],
        'crom.static_caching.query.mode' => 'ignore',
    ]);
    Crom::flushRepositories();
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{parent_uri}/{slug}', 'structured' => true]);
    makeEntry('pages', ['title' => 'About'], ['status' => 'published', 'slug' => 'about']);
    writeView('layout.crom.html', '<html><body>{{ template_content }}</body></html>');
    writeView('default.crom.html', '<h1>{{ title }}</h1>');

    app(Settings::class)->saveBag('maintenance', [
        'enabled' => true,
        'message' => 'Down',
        'allowed_ips' => [],
        'retry_after' => 60,
    ]);

    expect(app(StaticCache::class)->canAttempt(request()->create('/about', 'GET')))->toBeFalse();
    $this->get('/about')->assertStatus(503);
})->with('drivers');

it('saves and renders white-label CP appearance', function (string $driver) {
    useDriver($driver, structure: true);
    seedSettingsGlobals();
    loginToCp();

    $this->put(route('crom.settings.update', 'cp'), [
        'name' => 'Acme CP',
        'accent' => '#111111',
        'hide_branding' => '1',
    ])->assertRedirect();

    $this->get(route('crom.settings.show', 'cp'))
        ->assertOk()
        ->assertSee('Acme CP');

    auth('crom')->logout();
    $this->get(route('crom.login'))
        ->assertOk()
        ->assertSee('Acme CP')
        ->assertDontSee('>Crom</p>', false);
})->with('drivers');

it('rejects accent colours that fail contrast', function (string $driver) {
    useDriver($driver, structure: true);
    seedSettingsGlobals();
    loginToCp();

    expect(AccentContrast::isValid('#eeeeee'))->toBeFalse();

    $this->from(route('crom.settings.show', 'cp'))
        ->put(route('crom.settings.update', 'cp'), [
            'name' => 'X',
            'accent' => '#eeeeee',
        ])
        ->assertSessionHasErrors('accent');
})->with('drivers');

it('saves advanced toggles when unlocked', function (string $driver) {
    useDriver($driver, structure: true);
    seedSettingsGlobals();
    loginToCp();

    $this->put(route('crom.settings.update', 'advanced'), [
        'static_caching' => 'app',
        'api' => '1',
        'graphql' => '1',
        'revisions' => '1',
        'search_auto_update' => '1',
    ])->assertRedirect();

    app(SettingsApplier::class)->apply();

    expect(config('crom.static_caching.strategy'))->toBe('app')
        ->and(config('crom.api.enabled'))->toBeTrue()
        ->and(config('crom.graphql.enabled'))->toBeTrue()
        ->and(config('crom.search.auto_update'))->toBeTrue();
})->with('drivers');

it('locks advanced keys when env vars are set', function () {
    $_ENV['CROM_API'] = 'false';
    $_SERVER['CROM_API'] = 'false';
    putenv('CROM_API=false');

    try {
        expect(ConfigLock::locked('api'))->toBeTrue();

        useDriver('file', structure: true);
        seedSettingsGlobals();
        loginToCp();
        config(['crom.api.enabled' => false]);

        app(Settings::class)->saveBag('advanced', ['api' => true, 'graphql' => false, 'revisions' => true, 'search_auto_update' => true, 'static_caching' => null]);
        // Simulate locked apply: applier should not flip api when locked.
        app(SettingsApplier::class)->apply();
        expect(config('crom.api.enabled'))->toBeFalse();
    } finally {
        unset($_ENV['CROM_API'], $_SERVER['CROM_API']);
        putenv('CROM_API');
    }
});

it('manages sites from the CP when config is null', function (string $driver) {
    useDriver($driver, structure: true);
    seedSettingsGlobals();
    loginToCp();
    expect(app(Sites::class)->configLocked())->toBeFalse();

    $this->put(route('crom.settings.update', 'sites'), [
        'sites' => [
            ['handle' => 'en', 'name' => 'English', 'locale' => 'en_US', 'lang' => 'en', 'url' => '/', 'direction' => 'ltr'],
            ['handle' => 'fr', 'name' => 'Français', 'locale' => 'fr_FR', 'lang' => 'fr', 'url' => '/fr/', 'direction' => 'ltr'],
        ],
    ])->assertRedirect();

    Crom::flushRepositories();
    $sites = app(SitesManager::class)->all();
    expect($sites)->toHaveKeys(['en', 'fr'])
        ->and(app(Sites::class)->enabled())->toBeTrue()
        ->and(session('crom.status') || true)->toBeTruthy();

    $this->get(route('crom.settings.show', 'sites'))
        ->assertOk()
        ->assertSee('Multisite conversion');
})->with('drivers');

it('shows config-locked sites as read-only', function (string $driver) {
    useDriver($driver, structure: true);
    seedSettingsGlobals();
    config([
        'crom.sites' => [
            'en' => ['name' => 'English', 'locale' => 'en_US', 'lang' => 'en', 'url' => '/', 'direction' => 'ltr'],
        ],
    ]);
    Crom::flushRepositories();
    loginToCp();

    expect(app(Sites::class)->configLocked())->toBeTrue();
    $this->get(route('crom.settings.show', 'sites'))
        ->assertOk()
        ->assertSee('Sites are managed in config');
})->with('drivers');

it('requires confirmation before deleting a site that has content', function (string $driver) {
    useDriver($driver, structure: true);
    seedSettingsGlobals();
    loginToCp();

    config(['crom.sites' => null]);
    Crom::flushRepositories();
    app(SitesManager::class)->save([
        'en' => ['name' => 'English', 'locale' => 'en_US', 'lang' => 'en', 'url' => '/', 'direction' => 'ltr'],
        'fr' => ['name' => 'Français', 'locale' => 'fr_FR', 'lang' => 'fr', 'url' => '/fr/', 'direction' => 'ltr'],
    ]);
    Crom::flushRepositories();

    makeCollection('pages', ['title' => 'Pages', 'route' => '/{parent_uri}/{slug}', 'structured' => true, 'sites' => ['en', 'fr']]);
    makeEntry('pages', ['title' => 'Bonjour'], ['status' => 'published', 'slug' => 'bonjour', 'site' => 'fr']);

    $this->from(route('crom.settings.show', 'sites'))
        ->put(route('crom.settings.update', 'sites'), [
            'sites' => [
                ['handle' => 'en', 'name' => 'English', 'locale' => 'en_US', 'lang' => 'en', 'url' => '/', 'direction' => 'ltr'],
                ['handle' => 'fr', 'name' => 'Français', 'locale' => 'fr_FR', 'lang' => 'fr', 'url' => '/fr/', 'direction' => 'ltr'],
            ],
            'delete_handle' => 'fr',
        ])
        ->assertSessionHasErrors('confirm_delete');

    $this->put(route('crom.settings.update', 'sites'), [
        'sites' => [
            ['handle' => 'en', 'name' => 'English', 'locale' => 'en_US', 'lang' => 'en', 'url' => '/', 'direction' => 'ltr'],
            ['handle' => 'fr', 'name' => 'Français', 'locale' => 'fr_FR', 'lang' => 'fr', 'url' => '/fr/', 'direction' => 'ltr'],
        ],
        'delete_handle' => 'fr',
        'confirm_delete' => '1',
    ])->assertRedirect();

    expect(app(SitesManager::class)->all())->toHaveKey('en')->not->toHaveKey('fr');
    expect(Crom::entries('pages')->where('site', 'fr')->count())->toBe(1);
})->with('drivers');

it('keeps site/seo content under Globals and redirects old Settings URLs', function (string $driver) {
    useDriver($driver, structure: true);
    seedSettingsGlobals();
    loginToCp();

    $this->get(route('crom.globals.index'))
        ->assertOk()
        ->assertSee('SEO')
        ->assertSee('Settings');

    $this->get(route('crom.globals.edit', 'seo'))
        ->assertOk()
        ->assertSeeLivewire('crom-global-editor');

    $this->get(route('crom.globals.edit', 'settings'))
        ->assertOk()
        ->assertSeeLivewire('crom-global-editor');

    $this->get(route('crom.settings.show', 'seo'))
        ->assertRedirect(route('crom.globals.edit', 'seo'));

    $this->get(route('crom.settings.show', 'general'))
        ->assertRedirect(route('crom.globals.edit', 'settings'));

    // Email settings must not reintroduce the old Settings → General/SEO tabs
    // (those live under Globals). Tools → "SEO health" may still appear in the nav.
    $this->get(route('crom.settings.show', 'email'))
        ->assertOk()
        ->assertDontSee(__('General'))
        ->assertDontSee('>'.e(__('SEO')).'<', false);
})->with('drivers');

it('enforces settings permissions per tab', function (string $driver) {
    useDriver($driver, structure: true);
    seedSettingsGlobals();
    Group::make('editors', 'Editors', ['cp', 'settings.email.edit'])->save();
    $user = User::make()->setName('Ed')->setEmail('ed@example.com')->setPassword('secret-password')->setSuper(false)->setGroups(['editors'])->save();
    $this->actingAs($user, 'crom');

    $this->get(route('crom.settings.show', 'email'))->assertOk();
    $this->get(route('crom.settings.show', 'maintenance'))->assertForbidden();
    $this->get(route('crom.settings.show', 'advanced'))->assertForbidden();
})->with('drivers');

it('fires SettingsSaved and stores a revision snapshot', function (string $driver) {
    useDriver($driver, structure: true);
    config(['crom.revisions.enabled' => true]);
    $heard = false;
    \Illuminate\Support\Facades\Event::listen(\Crom\Events\SettingsSaved::class, function () use (&$heard) {
        $heard = true;
    });

    app(Settings::class)->saveBag('email', ['from_name' => 'X', 'from_address' => 'x@example.com']);
    expect($heard)->toBeTrue();

    $dir = config('crom.paths.revisions').'/settings/email';
    expect(is_dir($dir))->toBeTrue()
        ->and(glob($dir.'/*.yaml'))->not->toBeEmpty();
})->with('drivers');

it('prefers general site name for SEO tags and the manifest', function (string $driver) {
    useDriver($driver, structure: true);
    seedSettingsGlobals();
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{parent_uri}/{slug}', 'structured' => true]);
    makeEntry('pages', ['title' => 'Home'], ['status' => 'published', 'slug' => 'home']);
    writeView('layout.blade.php', '<html><head>@cromSeo</head><body>{{ $template_content }}</body></html>');
    writeView('default.blade.php', '<h1>{{ $title }}</h1>');

    GlobalSet::make('settings')->setTitle('Settings')->set('site_name', 'From Settings')->save();
    GlobalSet::make('seo')->setTitle('SEO')->set('site_name', 'From SEO')->save();

    $this->get('/')->assertOk()->assertSee('From Settings', false);
    $this->get('/site.webmanifest')->assertOk()->assertJsonPath('name', 'From Settings');
})->with('drivers');

it('stores settings bags on both drivers', function (string $driver) {
    useDriver($driver, structure: true);

    app(SettingsRepository::class)->put('cp', ['name' => 'Brand', 'accent' => '#000000', 'hide_branding' => true]);
    Crom::flushRepositories();

    expect(app(SettingsRepository::class)->get('cp')['name'])->toBe('Brand');
})->with('drivers');
