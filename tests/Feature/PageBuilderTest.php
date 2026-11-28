<?php

declare(strict_types=1);

use Crom\Blueprints\Field;
use Crom\Facades\Crom;
use Crom\Templates\Runtime;
use Crom\View\PageBuilderRenderer;
use Illuminate\Support\Facades\File;

it('registers page_builder with the starter sets', function () {
    $field = new Field('blocks', ['type' => 'page_builder']);
    $sets = $field->fieldtype()->sets();

    expect($field->fieldtype()->handle())->toBe('page_builder')
        ->and($sets)->toHaveKeys(['hero', 'text', 'image', 'image_text', 'columns', 'cta', 'cards', 'faq', 'testimonials', 'gallery', 'video', 'form', 'spacer'])
        ->and($sets['hero']['fields']->map->handle()->all())->toContain('heading', 'button_url');
});

it('processes and augments page_builder blocks like a replicator', function () {
    $field = new Field('blocks', ['type' => 'page_builder']);

    $stored = $field->process([
        ['type' => 'hero', 'heading' => ' Welcome ', 'text' => 'Hi', 'button_label' => '', 'button_url' => ''],
        ['type' => 'spacer', 'size' => 'lg'],
        ['type' => 'unknown', 'heading' => 'skip'],
    ]);

    expect($stored)->toBe([
        ['type' => 'hero', 'heading' => 'Welcome', 'text' => 'Hi', 'button_label' => null, 'button_url' => null, 'image' => null],
        ['type' => 'spacer', 'size' => 'lg'],
    ]);

    $aug = $field->augment($stored);
    expect($aug)->toHaveCount(2)
        ->and($aug[0]['heading'])->toBe('Welcome')
        ->and($aug[1]['size']->value)->toBe('lg');
});

it('renders blocks through the package fallbacks and the helper', function () {
    $html = (string) crom_blocks([
        ['type' => 'hero', 'heading' => 'Moonbase', 'text' => 'Lift off', 'button_label' => 'Go', 'button_url' => '/about'],
        ['type' => 'text', 'content' => new \Illuminate\Support\HtmlString('<p>Body</p>')],
        ['type' => 'spacer', 'size' => 'sm'],
        ['type' => 'cta', 'heading' => 'Join', 'button_label' => 'Start', 'button_url' => '/contact'],
    ]);

    expect($html)->toContain('Moonbase')
        ->and($html)->toContain('Lift off')
        ->and($html)->toContain('href="/about"')
        ->and($html)->toContain('<p>Body</p>')
        ->and($html)->toContain('h-8')
        ->and($html)->toContain('Join');
});

it('renders the page_builder tag in Crom templates', function () {
    $html = app(Runtime::class)->renderString(
        '{{ page_builder:blocks }}',
        [
            'blocks' => [
                ['type' => 'hero', 'heading' => 'From tag', 'text' => null, 'button_label' => null, 'button_url' => null],
                ['type' => 'faq', 'heading' => 'FAQ', 'items' => [['question' => 'Why?', 'answer' => 'Because.']]],
            ],
        ],
    );

    expect($html)->toContain('From tag')
        ->and($html)->toContain('Why?')
        ->and($html)->toContain('Because.');
});

it('ships block partials in the install stubs for both engines', function () {
    $root = dirname(__DIR__, 2).'/stubs/install/views';
    $types = ['hero', 'text', 'image', 'image_text', 'columns', 'cta', 'cards', 'faq', 'testimonials', 'gallery', 'video', 'form', 'spacer'];

    foreach ($types as $type) {
        expect(File::exists("{$root}/partials/blocks/{$type}.crom.html"))->toBeTrue()
            ->and(File::exists("{$root}/blade-examples/partials/blocks/{$type}.blade.php"))->toBeTrue();
    }

    expect(File::get($root.'/../blueprints/collections/pages/page.yaml'))->toContain('type: page_builder');
});

it('renders a page with blocks on the front end', function () {
    makeCollection('pages', ['route' => '/{slug}', 'template' => 'default']);
    writeView('layout.crom.html', '<body>{{ template_content }}</body>');
    writeView('default.crom.html', "{{ page_builder:blocks }}\n");
    File::copyDirectory(
        dirname(__DIR__, 2).'/stubs/install/views/partials/blocks',
        config('view.paths')[0].'/partials/blocks',
    );

    makeEntry('pages', [
        'title' => 'About',
        'blocks' => [
            ['type' => 'hero', 'heading' => 'About Moonbase', 'text' => 'Built with blocks'],
            ['type' => 'text', 'content' => '<p>Block body</p>'],
        ],
    ], ['slug' => 'about', 'status' => 'published']);

    $this->get('/about')->assertOk()
        ->assertSee('About Moonbase')
        ->assertSee('Built with blocks')
        ->assertSee('Block body', false);
});
