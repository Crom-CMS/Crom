<?php

declare(strict_types=1);

use Crom\Contracts\AssetRepository;
use Crom\Imaging\ImageGenerator;
use Crom\Imaging\Params;
use Crom\Templates\Runtime;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    config(['crom.images.cache_path' => storage_path('framework/testing/crom-img')]);
    File::deleteDirectory(storage_path('framework/testing/crom-img'));
});

it('encodes and decodes transform params', function () {
    $params = Params::fromArray(['w' => 800, 'h' => 600, 'fit' => 'crop', 'fm' => 'webp', 'q' => 70, 'fx' => 30, 'fy' => 70]);

    expect($params->toString())->toBe('w800-h600-fitcrop-fmwebp-q70-fx30-fy70')
        ->and(Params::fromString($params->toString())->width)->toBe(800)
        ->and(Params::fromString($params->toString())->fit)->toBe('crop');
});

it('transforms an image on the fly and caches the result', function () {
    $asset = app(AssetRepository::class)->upload(UploadedFile::fake()->image('hero.jpg', 400, 300));

    $url = $asset->manipulate(['w' => 200, 'h' => 150, 'fit' => 'crop', 'fm' => 'jpg']);
    expect($url)->toContain('/!/crom/img/w200-h150-fitcrop-fmjpg/')
        ->and($url)->toContain('hero.jpg');

    $response = $this->get($url)->assertOk();
    expect($response->headers->get('Content-Type'))->toStartWith('image/');

    $cache = app(ImageGenerator::class);
    $files = File::allFiles(config('crom.images.cache_path'));
    expect($files)->not->toBeEmpty();

    $this->get($url)->assertOk();
    expect(File::allFiles(config('crom.images.cache_path')))->toHaveCount(count($files));

    expect($cache->clearCache())->toBeGreaterThan(0)
        ->and(File::allFiles(config('crom.images.cache_path')))->toBeEmpty();
});

it('builds a srcset and respects the focal point', function () {
    $asset = app(AssetRepository::class)->upload(UploadedFile::fake()->image('focus.png', 400, 200));
    $asset->set('focus_x', 10)->set('focus_y', 90)->save();

    $srcset = $asset->srcset([100, 200], ['fit' => 'crop', 'fm' => 'png']);
    expect($srcset)->toContain('100w')->and($srcset)->toContain('200w');

    $url = $asset->manipulate(['w' => 100, 'h' => 100, 'fit' => 'crop', 'fm' => 'png']);
    expect($url)->toContain('fx10')->and($url)->toContain('fy90');
    $this->get($url)->assertOk();
});

it('renders the image tag and blade component', function () {
    $asset = app(AssetRepository::class)->upload(UploadedFile::fake()->image('tag.jpg', 120, 80));

    $html = app(Runtime::class)->renderString(
        '{{ crom:image :src="photo" w="60" fit="contain" tag="true" }}',
        ['photo' => $asset],
    );
    expect($html)->toContain('<img ')->and($html)->toContain('/!/crom/img/')->and($html)->toContain('loading="lazy"');

    $blade = view('crom::components.image', ['src' => $asset, 'width' => 60, 'fit' => 'contain'])->render();
    expect($blade)->toContain('<img ')->and($blade)->toContain('width="60"');
});

it('saves a focal point from the assets control panel', function () {
    loginToCp();
    $asset = app(AssetRepository::class)->upload(UploadedFile::fake()->image('point.jpg', 50, 50));

    $this->patchJson(route('crom.assets.meta'), [
        'path' => $asset->path(),
        'alt' => 'Point',
        'focus_x' => 25.5,
        'focus_y' => 75,
    ])->assertOk()
        ->assertJsonPath('asset.focus_x', 25.5)
        ->assertJsonPath('asset.focus_y', 75);

    expect(app(AssetRepository::class)->find($asset->path())->get('focus_x'))->toBe(25.5);
});
