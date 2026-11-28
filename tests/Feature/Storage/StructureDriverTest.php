<?php

use Crom\Content\Asset;
use Crom\Content\GlobalSet;
use Crom\Content\Taxonomy;
use Crom\Contracts\AssetRepository;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\GlobalRepository;
use Crom\Contracts\MenuRepository;
use Crom\Contracts\TaxonomyRepository;
use Crom\Facades\Crom;
use Crom\Navigation\Menu;
use Crom\Stores\ContentConverter;
use Crom\Support\Yaml;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

it('stores collections, globals, taxonomies and menus in the database', function () {
    useDriver('database', structure: true);

    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}']);
    expect(app(CollectionRepository::class)->find('blog')?->title())->toBe('Blog')
        ->and(DB::table('crom_collections')->where('handle', 'blog')->exists())->toBeTrue();

    GlobalSet::make('settings')->setTitle('Settings')->set('tagline', 'Hi')->save();
    expect(app(GlobalRepository::class)->find('settings')?->get('tagline'))->toBe('Hi');

    Taxonomy::make('topics', ['title' => 'Topics'])->save();
    expect(app(TaxonomyRepository::class)->find('topics')?->title())->toBe('Topics');

    Menu::make('main', ['title' => 'Main', 'tree' => [['type' => 'url', 'url' => '/', 'title' => 'Home']]])->save();
    expect(app(MenuRepository::class)->find('main')?->title())->toBe('Main')
        ->and(app(MenuRepository::class)->find('main')?->tree()[0]['url'] ?? null)->toBe('/');
});

it('stores asset metadata in the database while files stay on disk', function () {
    useDriver('database', structure: true);
    Storage::fake('public');

    $file = UploadedFile::fake()->image('photo.jpg', 40, 30);
    $asset = app(AssetRepository::class)->upload($file);
    $asset->set('alt', 'A photo')->save();

    expect($asset)->toBeInstanceOf(Asset::class)
        ->and(Storage::disk('public')->exists('assets/'.$asset->path()))->toBeTrue()
        ->and(DB::table('crom_assets')->where('path', $asset->path())->exists())->toBeTrue()
        ->and(app(AssetRepository::class)->find($asset->path())?->alt())->toBe('A photo');
});

it('round-trips content between files and the database', function () {
    useDriver('file');
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{slug}']);
    makeEntry('pages', ['title' => 'About'], ['status' => 'published', 'slug' => 'about']);
    GlobalSet::make('brand')->setTitle('Brand')->set('name', 'Crom')->save();
    Taxonomy::make('tags', ['title' => 'Tags'])->save();
    Menu::make('footer', ['title' => 'Footer', 'tree' => []])->save();

    $this->artisan('migrate')->run();

    $toDb = app(ContentConverter::class)->toDatabase(['collections', 'globals', 'taxonomies', 'navigation', 'entries']);
    expect($toDb['collections'])->toBe(1)
        ->and($toDb['globals'])->toBe(1)
        ->and($toDb['taxonomies'])->toBe(1)
        ->and($toDb['navigation'])->toBe(1)
        ->and($toDb['entries'])->toBe(1);

    unlink(contentPath('collections/pages.yaml'));
    unlink(contentPath('globals/brand.yaml'));
    unlink(contentPath('taxonomies/tags.yaml'));
    unlink(contentPath('navigation/footer.yaml'));
    foreach (glob(contentPath('collections/pages/*.md')) ?: [] as $file) {
        unlink($file);
    }
    Crom::flushRepositories();

    $toFiles = app(ContentConverter::class)->toFiles(['collections', 'globals', 'taxonomies', 'navigation', 'entries']);
    expect($toFiles['collections'])->toBe(1)
        ->and(is_file(contentPath('collections/pages.yaml')))->toBeTrue()
        ->and(is_file(contentPath('globals/brand.yaml')))->toBeTrue()
        ->and(Yaml::parseFile(contentPath('globals/brand.yaml'))['data']['name'] ?? null)->toBe('Crom');
});
