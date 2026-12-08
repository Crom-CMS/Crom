<?php

declare(strict_types=1);

use Crom\Content\Entry;
use Crom\Content\Taxonomy;
use Crom\Content\Term;
use Crom\Cp\Livewire\EntryEditor;
use Crom\Facades\Crom;
use Crom\Navigation\Menu;
use Crom\Sites\Sites;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

function configureSites(): void
{
    config([
        'crom.sites' => [
            'en' => ['name' => 'English', 'locale' => 'en_US', 'lang' => 'en', 'url' => '/', 'direction' => 'ltr'],
            'fr' => ['name' => 'Français', 'locale' => 'fr_FR', 'lang' => 'fr', 'url' => '/fr/', 'direction' => 'ltr'],
        ],
        'crom.site.url' => 'https://example.com',
    ]);
    app(Sites::class)->flush();
}

it('exposes sites API and cascade site fields', function () {
    configureSites();

    expect(Crom::sites())->toHaveCount(2)
        ->and(Crom::defaultSite()->handle())->toBe('en')
        ->and(Crom::site('fr')->lang())->toBe('fr')
        ->and(Crom::site('fr')->pathPrefix())->toBe('/fr');

    Crom::setSite('fr');
    $cascade = app(\Crom\View\Cascade::class)->site();

    expect($cascade->handle)->toBe('fr')
        ->and($cascade->lang)->toBe('fr')
        ->and($cascade->direction)->toBe('ltr');
});

it('resolves prefix routing and per-site URIs on both drivers', function (string $driver) {
    useDriver($driver);
    configureSites();
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{slug}', 'sites' => ['en', 'fr']]);

    $en = makeEntry('pages', ['title' => 'About'], ['status' => 'published', 'slug' => 'about', 'site' => 'en']);
    $fr = makeEntry('pages', ['title' => 'À propos'], [
        'status' => 'published',
        'slug' => 'about',
        'site' => 'fr',
        'origin' => $en->id(),
    ]);

    writeView('layout.crom.html', '<html lang="{{ site:lang }}"><body>{{ template_content }}</body></html>');
    writeView('default.crom.html', '{{ title }}');

    $this->get('/about')->assertOk()->assertSee('About', false)->assertSee('lang="en"', false);
    $this->get('/fr/about')->assertOk()->assertSee('À propos', false)->assertSee('lang="fr"', false);

    expect($en->url())->toBe('/about')
        ->and($fr->url())->toBe('/fr/about')
        ->and($en->localization('fr')?->id())->toBe($fr->id());
})->with('drivers');

it('inherits origin values into localizations', function (string $driver) {
    useDriver($driver);
    configureSites();
    makeCollection('pages', ['route' => '/{slug}', 'sites' => ['en', 'fr'], 'propagate' => false]);

    File::ensureDirectoryExists(config('crom.paths.blueprints').'/collections/pages');
    File::put(config('crom.paths.blueprints').'/collections/pages/page.yaml', <<<'YAML'
title: Page
tabs:
  main:
    fields:
      - handle: title
        field: { type: text, localizable: true }
      - handle: blurb
        field: { type: text, localizable: true }
      - handle: code
        field: { type: text, localizable: false }
YAML);

    Crom::flushRepositories();

    $en = makeEntry('pages', ['title' => 'Home', 'blurb' => 'Hello', 'code' => 'SHARED'], [
        'status' => 'published', 'slug' => 'home', 'site' => 'en',
    ]);
    $fr = makeEntry('pages', ['title' => 'Accueil'], [
        'status' => 'published', 'slug' => 'home', 'site' => 'fr', 'origin' => $en->id(),
    ]);

    $loaded = Crom::entry($fr->id());

    expect($loaded->get('title'))->toBe('Accueil')
        ->and($loaded->get('blurb'))->toBe('Hello')
        ->and($loaded->get('code'))->toBe('SHARED');
})->with('drivers');

it('uses per-site route patterns', function (string $driver) {
    useDriver($driver);
    configureSites();
    makeCollection('teams', ['route' => ['en' => '/team/{slug}', 'fr' => '/equipe/{slug}'], 'sites' => ['en', 'fr']]);

    $en = makeEntry('teams', ['title' => 'Alex'], ['status' => 'published', 'slug' => 'alex', 'site' => 'en']);
    $fr = makeEntry('teams', ['title' => 'Alex'], ['status' => 'published', 'slug' => 'alex', 'site' => 'fr', 'origin' => $en->id()]);

    writeView('layout.crom.html', '<html lang="{{ site:lang }}"><body>{{ template_content }}</body></html>');
    writeView('default.crom.html', '{{ title }}');

    expect($en->url())->toBe('/team/alex')
        ->and($fr->url())->toBe('/fr/equipe/alex')
        ->and(Crom::entry($fr->id())->url())->toBe('/fr/equipe/alex');

    $this->get('/fr/equipe/alex')->assertOk()->assertSee('lang="fr"', false);
    $this->get('/fr/team/alex')->assertNotFound();
})->with('drivers');

it('queries localizations with inherited values', function () {
    configureSites();
    makeCollection('projects', ['route' => '/projects/{slug}', 'sites' => ['en', 'fr']]);

    $en = makeEntry('projects', ['title' => 'Rebrand', 'featured' => true], ['status' => 'published', 'slug' => 'rebrand', 'site' => 'en']);
    makeEntry('projects', ['title' => 'Refonte'], ['status' => 'published', 'slug' => 'refonte', 'site' => 'fr', 'origin' => $en->id()]);

    $featured = Crom::entries('projects')->whereSite('fr')->where('featured', true)->get();

    expect($featured)->toHaveCount(1)
        ->and($featured->first()->get('title'))->toBe('Refonte');
});

it('propagates localizations when the collection asks for it', function (string $driver) {
    useDriver($driver);
    configureSites();
    makeCollection('pages', ['route' => '/{slug}', 'sites' => ['en', 'fr'], 'propagate' => true]);

    $en = makeEntry('pages', ['title' => 'Team'], ['status' => 'published', 'slug' => 'team', 'site' => 'en']);

    $fr = Crom::entries('pages')->whereSite('fr')->where('origin', $en->id())->first()
        ?? Crom::entries('pages')->whereSite('*')->get()->first(fn (Entry $e) => $e->originId() === $en->id() && $e->site() === 'fr');

    expect($fr)->not->toBeNull()
        ->and($fr->status())->toBe(Entry::DRAFT)
        ->and($fr->slug())->toBe('team');
})->with('drivers');

it('emits hreflang alternates when multi-site is on', function () {
    configureSites();
    makeCollection('pages', ['route' => '/{slug}', 'sites' => ['en', 'fr']]);
    $en = makeEntry('pages', ['title' => 'About'], ['status' => 'published', 'slug' => 'about', 'site' => 'en']);
    makeEntry('pages', ['title' => 'À propos'], ['status' => 'published', 'slug' => 'about', 'site' => 'fr', 'origin' => $en->id()]);

    Crom::setSite('en');
    $html = (string) app(\Crom\Seo\SeoTags::class)->render($en);

    expect($html)->toContain('hreflang="en"')
        ->and($html)->toContain('hreflang="fr"')
        ->and($html)->toContain('hreflang="x-default"');
});

it('converts flat files with crom:multisite', function () {
    configureSites();
    makeCollection('pages', ['route' => '/{slug}']);
    // Force single-site folder layout for the conversion test.
    config(['crom.sites' => []]);
    app(Sites::class)->flush();

    $entry = makeEntry('pages', ['title' => 'About'], ['status' => 'published', 'slug' => 'about']);
    $flat = config('crom.paths.content').'/collections/pages/about.md';
    expect(is_file($flat))->toBeTrue();

    config([
        'crom.sites' => [
            'en' => ['name' => 'English', 'locale' => 'en_US', 'lang' => 'en', 'url' => '/', 'direction' => 'ltr'],
            'fr' => ['name' => 'Français', 'locale' => 'fr_FR', 'lang' => 'fr', 'url' => '/fr/', 'direction' => 'ltr'],
        ],
    ]);
    app(Sites::class)->flush();

    $this->artisan('crom:multisite', ['--site' => 'en'])->assertSuccessful();

    expect(is_file($flat))->toBeFalse()
        ->and(is_file(config('crom.paths.content').'/collections/pages/en/about.md'))->toBeTrue();

    Crom::flushRepositories();
    expect(Crom::entry($entry->id())?->site())->toBe('en');
});

it('filters CP permissions by site access keys', function () {
    configureSites();

    $groupPath = config('crom.paths.content').'/groups/editors.yaml';
    File::ensureDirectoryExists(dirname($groupPath));
    File::put($groupPath, "title: Editors\npermissions:\n  - cp\n  - sites.en.access\n  - collections\n");

    $user = makeUser('editor@example.com', 'secret-password', false);
    $user->setGroups(['editors'])->save();

    Crom::flushRepositories();
    $user = Crom::users()->findByEmail('editor@example.com');

    expect($user->can('sites.en.access'))->toBeTrue()
        ->and($user->can('sites.fr.access'))->toBeFalse()
        ->and($user->can('sites'))->toBeFalse();
});

it('keeps status per site independently', function (string $driver) {
    useDriver($driver);
    configureSites();
    makeCollection('pages', ['route' => '/{slug}', 'sites' => ['en', 'fr']]);

    $en = makeEntry('pages', ['title' => 'News'], ['status' => 'published', 'slug' => 'news', 'site' => 'en']);
    $fr = makeEntry('pages', ['title' => 'Actu'], [
        'status' => 'draft', 'slug' => 'news', 'site' => 'fr', 'origin' => $en->id(),
    ]);

    expect(Crom::entry($en->id())->status())->toBe('published')
        ->and(Crom::entry($fr->id())->status())->toBe('draft')
        ->and(Crom::entries('pages')->whereSite('en')->where('status', 'published')->count())->toBe(1)
        ->and(Crom::entries('pages')->whereSite('fr')->where('status', 'published')->count())->toBe(0);
})->with('drivers');

it('falls back globals, menus and terms to the default site', function () {
    configureSites();
    File::ensureDirectoryExists(config('crom.paths.content').'/globals/en');
    File::ensureDirectoryExists(config('crom.paths.content').'/globals/fr');
    File::put(config('crom.paths.content').'/globals/en/settings.yaml', "title: Settings\ndata:\n  brand: Acme\n  tagline: Hello\n");
    File::put(config('crom.paths.content').'/globals/fr/settings.yaml', "title: Settings\ndata:\n  tagline: Bonjour\n");

    File::ensureDirectoryExists(config('crom.paths.content').'/navigation/en');
    File::ensureDirectoryExists(config('crom.paths.content').'/navigation/fr');
    File::put(config('crom.paths.content').'/navigation/en/main.yaml', "title: Main\ntree:\n  - { type: url, url: /en, title: EN Nav }\n");
    File::put(config('crom.paths.content').'/navigation/fr/main.yaml', "title: Main\ntree:\n  - { type: url, url: /fr, title: FR Nav }\n");

    Taxonomy::make('tags', ['title' => 'Tags'])->save();
    Term::make('tags', 'news', ['title' => 'News'])->setSite('en')->save();
    Term::make('tags', 'news', ['title' => 'Actualités'])->setSite('fr')->save();

    Crom::flushRepositories();
    Crom::setSite('fr');

    $settings = Crom::global('settings');
    expect($settings?->get('brand'))->toBe('Acme')
        ->and($settings?->get('tagline'))->toBe('Bonjour')
        ->and(Crom::menu('main')?->tree()[0]['title'] ?? null)->toBe('FR Nav')
        ->and(Crom::term('tags', 'news')?->title())->toBe('Actualités');

    // FR-only override absent → fall back to EN menu when we delete the FR tree.
    File::delete(config('crom.paths.content').'/navigation/fr/main.yaml');
    Crom::flushRepositories();
    Crom::setSite('fr');
    expect(Crom::menu('main')?->tree()[0]['title'] ?? null)->toBe('EN Nav');
});

it('supports crom:multisite --dry-run without moving files and is idempotent', function () {
    config(['crom.sites' => []]);
    app(Sites::class)->flush();
    makeCollection('pages', ['route' => '/{slug}']);
    makeEntry('pages', ['title' => 'About'], ['status' => 'published', 'slug' => 'about']);
    $flat = config('crom.paths.content').'/collections/pages/about.md';

    configureSites();
    $this->artisan('crom:multisite', ['--site' => 'en', '--dry-run' => true])->assertSuccessful();
    expect(is_file($flat))->toBeTrue()
        ->and(is_dir(config('crom.paths.content').'/collections/pages/en'))->toBeFalse();

    $this->artisan('crom:multisite', ['--site' => 'en'])->assertSuccessful();
    expect(is_file($flat))->toBeFalse()
        ->and(is_file(config('crom.paths.content').'/collections/pages/en/about.md'))->toBeTrue();

    $this->artisan('crom:multisite', ['--site' => 'en'])->assertSuccessful();
    expect(is_file(config('crom.paths.content').'/collections/pages/en/about.md'))->toBeTrue();
});

it('marks translation matrix cells as outdated when the origin is newer', function (string $driver) {
    useDriver($driver);
    configureSites();
    makeCollection('pages', ['route' => '/{slug}', 'sites' => ['en', 'fr']]);
    $en = makeEntry('pages', ['title' => 'About'], ['status' => 'published', 'slug' => 'about', 'site' => 'en']);
    $fr = makeEntry('pages', ['title' => 'À propos'], [
        'status' => 'published', 'slug' => 'about', 'site' => 'fr', 'origin' => $en->id(),
    ]);

    if ($driver === 'file') {
        touch((string) Crom::entry($fr->id())->path(), time() - 7200);
        touch((string) Crom::entry($en->id())->path(), time() - 60);
    } else {
        DB::table('crom_entries')->where('id', $fr->id())->update(['updated_at' => now()->subHours(2)]);
        DB::table('crom_entries')->where('id', $en->id())->update(['updated_at' => now()->subMinute()]);
    }

    Crom::flushRepositories();

    loginToCp();
    $html = $this->get(route('crom.collections.translations', 'pages'))->assertOk()->getContent();
    expect($html)->toContain('outdated');
})->with('drivers');

it('renders og:locale:alternate for other sites and starter layout uses lang/dir', function () {
    configureSites();
    makeCollection('pages', ['route' => '/{slug}', 'sites' => ['en', 'fr']]);
    $en = makeEntry('pages', ['title' => 'Home'], ['status' => 'published', 'slug' => 'home', 'site' => 'en']);
    makeEntry('pages', ['title' => 'Accueil'], ['status' => 'published', 'slug' => 'home', 'site' => 'fr', 'origin' => $en->id()]);

    Crom::setSite('en');
    $html = (string) app(\Crom\Seo\SeoTags::class)->render($en);
    expect($html)->toContain('property="og:locale"')
        ->and($html)->toContain('og:locale:alternate')
        ->and($html)->toContain('fr_FR');

    $layout = file_get_contents(dirname(__DIR__, 2).'/stubs/install/views/layout.crom.html');
    expect($layout)->toContain('lang="{{ site:lang }}"')
        ->and($layout)->toContain('dir="{{ site:direction }}"');
});

it('scopes the collection tag to the current site and honors site overrides', function () {
    configureSites();
    makeCollection('pages', ['route' => '/{slug}', 'sites' => ['en', 'fr']]);
    makeEntry('pages', ['title' => 'EN'], ['status' => 'published', 'slug' => 'a', 'site' => 'en']);
    makeEntry('pages', ['title' => 'FR'], ['status' => 'published', 'slug' => 'a', 'site' => 'fr']);

    Crom::setSite('en');
    expect(tpl('{{ collection:pages }}{{ title }}{{ /collection:pages }}'))->toBe('EN')
        ->and(tpl('{{ collection:pages site="fr" }}{{ title }}{{ /collection:pages }}'))->toBe('FR')
        ->and(tpl('{{ collection:pages site="*" sort="title" }}{{ title }},{{ /collection:pages }}'))->toContain('EN')->toContain('FR');
});

it('locks non-localizable fields and resets inherited overrides in the editor', function () {
    configureSites();
    makeCollection('pages', ['route' => '/{slug}', 'sites' => ['en', 'fr']]);
    File::ensureDirectoryExists(config('crom.paths.blueprints').'/collections/pages');
    File::put(config('crom.paths.blueprints').'/collections/pages/page.yaml', <<<'YAML'
title: Page
tabs:
  main:
    fields:
      - handle: title
        field: { type: text, localizable: true }
      - handle: blurb
        field: { type: text, localizable: true }
      - handle: code
        field: { type: text, localizable: false }
YAML);
    Crom::flushRepositories();

    $en = makeEntry('pages', ['title' => 'Home', 'blurb' => 'Hello', 'code' => 'SHARED'], [
        'status' => 'published', 'slug' => 'home', 'site' => 'en',
    ]);
    $fr = makeEntry('pages', ['title' => 'Accueil'], [
        'status' => 'draft', 'slug' => 'home', 'site' => 'fr', 'origin' => $en->id(),
    ]);

    loginToCp();
    $component = Livewire::test(EntryEditor::class, ['collection' => 'pages', 'entryId' => $fr->id()])
        ->assertSee('Inherited')
        ->assertSee('From origin')
        ->assertSee('This field is not localizable')
        ->assertSee('Reset to origin')
        ->assertSet('values.blurb', 'Hello')
        ->assertSet('values.code', 'SHARED')
        ->set('values.blurb', 'Bonjour')
        ->call('saveDraft')
        ->assertHasNoErrors();

    expect(Crom::entry($fr->id())->hasOverride('blurb'))->toBeTrue();

    $component->call('resetField', 'blurb')
        ->assertSet('values.blurb', 'Hello')
        ->call('saveDraft')
        ->assertHasNoErrors();

    $loaded = Crom::entry($fr->id());
    expect($loaded->get('blurb'))->toBe('Hello')
        ->and($loaded->get('code'))->toBe('SHARED')
        ->and($loaded->hasOverride('blurb'))->toBeFalse();
});

it('serves per-site home pages and 404s with the active site cascade', function () {
    configureSites();
    makeCollection('pages', ['route' => '/{slug}', 'sites' => ['en', 'fr'], 'structured' => true]);
    makeEntry('pages', ['title' => 'EN Home'], ['status' => 'published', 'slug' => 'home', 'site' => 'en']);
    makeEntry('pages', ['title' => 'FR Home'], ['status' => 'published', 'slug' => 'home', 'site' => 'fr']);

    writeView('layout.crom.html', '<html lang="{{ site:lang }}"><body>{{ template_content }}</body></html>');
    writeView('default.crom.html', '{{ title }}');
    writeView('errors/404.crom.html', 'Missing {{ site:lang }}');

    $this->get('/')->assertOk()->assertSee('EN Home', false)->assertSee('lang="en"', false);
    $this->get('/fr')->assertOk()->assertSee('FR Home', false)->assertSee('lang="fr"', false);
    $this->get('/nope')->assertNotFound()->assertSee('Missing en', false);
    $this->get('/fr/nope')->assertNotFound()->assertSee('Missing fr', false);
});

it('exposes sites in the cascade and keeps single-site flat installs unchanged', function () {
    configureSites();
    Crom::setSite('fr');
    $cascade = app(\Crom\View\Cascade::class)->make(null, request());
    expect($cascade['sites'])->toHaveCount(2)
        ->and($cascade['site']->handle)->toBe('fr')
        ->and($cascade['site']->locale)->toBe('fr_FR');

    config(['crom.sites' => []]);
    app(Sites::class)->flush();
    Crom::flushRepositories();
    makeCollection('pages', ['route' => '/{slug}']);
    $entry = makeEntry('pages', ['title' => 'About'], ['status' => 'published', 'slug' => 'about']);

    expect(is_file(contentPath('collections/pages/about.md')))->toBeTrue()
        ->and($entry->site())->toBe('default')
        ->and($entry->url())->toBe('/about')
        ->and(Crom::sites())->toHaveCount(1)
        ->and(Crom::defaultSite()->handle())->toBe('default');
});

it('adds nullable origin_id on entries and terms for the database driver', function () {
    useDriver('database');
    expect(Schema::hasColumn('crom_entries', 'origin_id'))->toBeTrue()
        ->and(Schema::getColumnType('crom_entries', 'origin_id'))->not->toBeNull()
        ->and(Schema::hasColumn('crom_terms', 'origin_id'))->toBeTrue();
});
