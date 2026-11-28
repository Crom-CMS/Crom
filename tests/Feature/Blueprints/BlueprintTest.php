<?php

declare(strict_types=1);

use Crom\Content\GlobalSet;
use Crom\Facades\Crom;
use Illuminate\Support\Facades\File;

function writeYaml(string $path, string $yaml): void
{
    File::ensureDirectoryExists(dirname($path));
    file_put_contents($path, $yaml);
}

beforeEach(function () {
    makeCollection('blog', ['route' => '/blog/{slug}', 'dated' => true, 'blueprints' => ['post']]);

    writeYaml(config('crom.paths.fieldsets').'/seo_extras.yaml', <<<'YAML'
title: SEO extras
fields:
  - handle: keywords
    field: { type: text }
  - import: nested
YAML);
    writeYaml(config('crom.paths.fieldsets').'/nested.yaml', <<<'YAML'
fields:
  - handle: summary
    field: { type: textarea }
YAML);

    writeYaml(config('crom.paths.blueprints').'/collections/blog/post.yaml', <<<'YAML'
title: Post
tabs:
  main:
    title: Content
    fields:
      - handle: title
        field: { type: text, display: Title, validate: [required, 'max:150'] }
      - handle: content
        field: { type: markdown }
      - import: seo_extras
      - import: seo_extras
        prefix: og_
  sidebar:
    title: Sidebar
    fields:
      - handle: featured
        field: { type: toggle, display: Featured, width: 50 }
      - handle: category
        field: { type: select, options: { news: News, tips: Tips }, if: { featured: true } }
YAML);
});

it('loads tabs, fields and imports', function () {
    $blueprint = Crom::blueprints()->forCollection(Crom::collection('blog'));

    expect($blueprint->title())->toBe('Post')
        ->and($blueprint->tabs()->keys()->all())->toBe(['main', 'seo', 'sidebar'])
        ->and($blueprint->tabs()['main']->fields()->map->handle()->all())
        ->toBe(['title', 'content', 'keywords', 'summary', 'og_keywords', 'og_summary'])
        ->and($blueprint->field('featured')->width())->toBe(50)
        ->and($blueprint->field('title')->rules())->toBe(['required', 'max:150', 'string']);
});

it('injects slug, date and seo fields', function () {
    $blueprint = Crom::blueprints()->forCollection(Crom::collection('blog'));

    expect($blueprint->sidebar()->fields()->map->handle()->all())->toBe(['slug', 'featured', 'category', 'date', 'publish_at', 'unpublish_at'])
        ->and($blueprint->tabs()['seo']->fields()->map->handle()->all())->toContain('seo.title', 'seo.description', 'seo.noindex', 'seo.image');
});

it('can disable the seo tab', function () {
    writeYaml(config('crom.paths.blueprints').'/collections/blog/post.yaml', "seo: false\nfields:\n  - handle: title\n    field: { type: text }\n");

    expect(Crom::blueprints()->forCollection(Crom::collection('blog'))->tabs()->has('seo'))->toBeFalse();
});

it('falls back to a default blueprint', function () {
    makeCollection('pages', ['structured' => true]);

    $blueprint = Crom::blueprints()->forCollection(Crom::collection('pages'));

    expect($blueprint->fields()->keys()->all())->toContain('title', 'content', 'slug');
});

it('builds validation rules for visible fields only', function () {
    $blueprint = Crom::blueprints()->forCollection(Crom::collection('blog'));

    expect($blueprint->rules(['featured' => false]))->not->toHaveKey('values.category')
        ->and($blueprint->rules(['featured' => true]))->toHaveKey('values.category')
        ->and($blueprint->rules(['featured' => true])['values.category'])->toBe(['nullable', 'in:news,tips']);
});

it('pre-processes and processes nested values', function () {
    $blueprint = Crom::blueprints()->forCollection(Crom::collection('blog'));

    $values = $blueprint->preProcess(['title' => 'Hi', 'seo' => ['title' => 'Meta']]);

    expect($values['featured'])->toBeFalse()
        ->and($values['seo']['title'])->toBe('Meta')
        ->and($values['seo']['noindex'])->toBeFalse()
        ->and($values['seo']['image'])->toBe([]);

    $values['seo']['noindex'] = '1';
    $values['keywords'] = '  ';
    $stored = $blueprint->process($values);

    expect($stored['seo']['noindex'])->toBeTrue()
        ->and($stored['keywords'])->toBeNull()
        ->and($stored['seo']['image'])->toBeNull();
});

it('detects import cycles', function () {
    writeYaml(config('crom.paths.fieldsets').'/nested.yaml', "fields:\n  - import: seo_extras\n");

    Crom::blueprints()->forCollection(Crom::collection('blog'));
})->throws(InvalidArgumentException::class);

it('uses the built-in seo global blueprint', function () {
    $blueprint = Crom::global('seo')->blueprint();

    expect($blueprint->fields()->keys()->all())->toContain('title_pattern', 'description', 'twitter_handle', 'robots');
});

it('augments global values through their blueprint', function () {
    writeYaml(config('crom.paths.blueprints').'/globals/settings.yaml', "fields:\n  - handle: intro\n    field: { type: markdown }\n");
    GlobalSet::make('settings')->set('intro', '**Hi**')->set('plain', 'x')->save();

    $global = Crom::global('settings');

    expect((string) $global->augmentedValue('intro'))->toBe('<p><strong>Hi</strong></p>')
        ->and($global->augmentedValue('plain'))->toBe('x');
});
