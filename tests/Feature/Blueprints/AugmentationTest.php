<?php

declare(strict_types=1);

use Crom\Content\Asset;
use Crom\Content\Entry;
use Crom\Contracts\AssetRepository;
use Crom\Facades\Crom;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\HtmlString;

beforeEach(function () {
    File::ensureDirectoryExists(config('crom.paths.blueprints').'/collections/blog');
    file_put_contents(config('crom.paths.blueprints').'/collections/blog/post.yaml', <<<'YAML'
fields:
  - handle: content
    field: { type: markdown }
  - handle: image
    field: { type: assets, max_files: 1 }
  - handle: author
    field: { type: entries, max_items: 1, collections: [authors] }
  - handle: category
    field: { type: select, options: { news: News } }
YAML);
});

it('augments entry values for templates', function (string $driver) {
    useDriver($driver);
    makeCollection('blog', ['route' => '/blog/{slug}', 'dated' => true, 'blueprints' => ['post']]);
    makeCollection('authors');
    app(AssetRepository::class)->upload(UploadedFile::fake()->image('hero.jpg'));
    $ada = makeEntry('authors', ['title' => 'Ada'], ['status' => 'published']);

    $post = makeEntry('blog', [
        'title' => 'Hello',
        'content' => '*hi*',
        'image' => 'hero.jpg',
        'author' => $ada->id(),
        'category' => 'news',
        'seo' => ['image' => 'hero.jpg', 'title' => 'Meta'],
        'extra' => 'raw',
    ], ['date' => '2026-11-24', 'status' => 'published']);

    $post = Crom::entry($post->id());

    expect($post->content)->toBeInstanceOf(HtmlString::class)
        ->and((string) $post->content)->toBe('<p><em>hi</em></p>')
        ->and($post->image)->toBeInstanceOf(Asset::class)
        ->and($post->author)->toBeInstanceOf(Entry::class)
        ->and($post->author->title)->toBe('Ada')
        ->and($post->category->label)->toBe('News')
        ->and($post->seo['image'])->toBeInstanceOf(Asset::class)
        ->and($post->seo['title'])->toBe('Meta')
        ->and($post->augmentedValue('seo.noindex'))->toBeFalse()
        ->and($post->extra)->toBe('raw')
        ->and($post->url)->toBe('/blog/hello')
        ->and($post->date)->toBeInstanceOf(Carbon::class)
        ->and($post->get('content'))->toBe('*hi*')
        ->and((string) $post)->toBe('/blog/hello')
        ->and($post->toAugmentedArray())->toHaveKeys(['title', 'content', 'url', 'permalink', 'entry']);
})->with('drivers');

it('avoids n+1 queries when eager loading entries fields', function () {
    useDriver('database');
    makeCollection('blog', ['route' => '/blog/{slug}', 'dated' => true, 'blueprints' => ['post']]);
    makeCollection('authors');
    $authors = collect(range(1, 3))->map(fn ($i) => makeEntry('authors', ['title' => "Author {$i}"], ['status' => 'published']));

    foreach (range(1, 10) as $i) {
        makeEntry('blog', ['title' => "Post {$i}", 'author' => $authors[$i % 3]->id()], ['status' => 'published']);
    }

    Crom::flushRepositories();
    DB::enableQueryLog();

    $titles = Crom::entries('blog')->with(['author'])->get()->map(fn ($post) => $post->author->title);

    expect($titles)->toHaveCount(10)
        ->and(count(DB::getQueryLog()))->toBe(2);
});
