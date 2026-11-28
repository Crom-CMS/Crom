<?php

use Crom\Blueprints\BlueprintRepository;
use Crom\Blueprints\BlueprintSchema;
use Crom\Facades\Crom;
use Crom\Support\Yaml;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true, 'blueprints' => ['post']]);
    loginToCp();
});

function blueprintPath(string $key): string
{
    return config('crom.paths.blueprints').'/'.$key.'.yaml';
}

function writeBlueprint(string $key, array $contents): void
{
    File::ensureDirectoryExists(dirname(blueprintPath($key)));
    File::put(blueprintPath($key), Yaml::dump($contents));
}

function writeFieldset(string $handle, array $contents): void
{
    File::ensureDirectoryExists(config('crom.paths.fieldsets'));
    File::put(config('crom.paths.fieldsets').'/'.$handle.'.yaml', Yaml::dump($contents));
}

function editorState(string $key, bool $tabbed = true): array
{
    $raw = $tabbed
        ? app(BlueprintRepository::class)->raw($key)
        : app(BlueprintRepository::class)->rawFieldset($key);

    return app(BlueprintSchema::class)->toEditor($raw ?? ['title' => 'Post'], $tabbed, $tabbed ? true : null);
}

it('renders the blueprint and fieldset pages', function () {
    writeFieldset('address', ['title' => 'Address', 'fields' => [['handle' => 'street', 'field' => ['type' => 'text']]]]);

    $this->get(route('crom.blueprints.index'))->assertOk()->assertSee('Blog')->assertSee('SEO')->assertSee(__('New blueprint'));
    $this->get(route('crom.blueprints.edit', ['collections', 'blog', 'post']))->assertOk()->assertSee('cromBlueprintEditor', false);
    $this->get(route('crom.blueprints.edit', ['globals', 'seo', 'seo']))->assertOk()->assertSee('cromBlueprintEditor', false);
    $this->get(route('crom.fieldsets.index'))->assertOk()->assertSee('Address');
    $this->get(route('crom.fieldsets.edit', 'address'))->assertOk()->assertSee('cromBlueprintEditor', false);
});

it('groups the sidebar into sections', function () {
    $this->get(route('crom.dashboard'))
        ->assertSeeInOrder([__('Content'), __('Collections'), __('Fields'), __('Blueprints'), __('Fieldsets'), __('Users')]);
});

it('returns 404 for unknown blueprints and fieldsets', function () {
    $this->get(route('crom.blueprints.edit', ['collections', 'blog', 'nope']))->assertNotFound();
    $this->get(route('crom.blueprints.edit', ['collections', 'nope', 'post']))->assertNotFound();
    $this->get(route('crom.blueprints.edit', ['globals', 'seo', 'other']))->assertNotFound();
    $this->get('/crom/blueprints/taxonomies/blog/post')->assertNotFound();
    $this->get(route('crom.fieldsets.edit', 'nope'))->assertNotFound();
});

it('round-trips a blueprint through the editor without losing anything', function () {
    $original = [
        'title' => 'Post',
        'icon' => 'pen',
        'tabs' => [
            'main' => ['title' => 'Main', 'fields' => [
                ['handle' => 'title', 'field' => ['type' => 'text', 'display' => 'Title', 'validate' => ['required', 'max:120'], 'character_limit' => 120]],
                ['handle' => 'kind', 'field' => ['type' => 'select', 'display' => 'Kind', 'options' => ['news' => 'News', 'opinion' => 'Opinion']]],
                ['handle' => 'source', 'field' => ['type' => 'text', 'width' => 50, 'if' => ['kind' => 'news'], 'custom_key' => 'kept']],
                ['import' => 'address', 'prefix' => 'office_'],
            ]],
            'sidebar' => ['title' => 'Sidebar', 'fields' => [
                ['handle' => 'featured', 'field' => ['type' => 'toggle']],
            ]],
        ],
    ];
    writeBlueprint('collections/blog/post', $original);
    writeFieldset('address', ['title' => 'Address', 'fields' => []]);

    $this->putJson(route('crom.blueprints.update', ['collections', 'blog', 'post']), ['blueprint' => editorState('collections/blog/post')])
        ->assertOk()
        ->assertJsonPath('message', __('Blueprint saved.'));

    expect(Yaml::parseFile(blueprintPath('collections/blog/post')))->toBe($original);
});

it('saves edits made in the editor', function () {
    writeBlueprint('collections/blog/post', ['title' => 'Post', 'tabs' => ['main' => ['title' => 'Main', 'fields' => [
        ['handle' => 'title', 'field' => ['type' => 'text', 'display' => 'Title']],
    ]]]]);

    $state = editorState('collections/blog/post');
    $state['title'] = 'Article';
    $state['seo'] = false;
    $state['tabs'][0]['items'][] = [
        'kind' => 'field', 'handle' => 'mood', 'type' => 'radio',
        'config' => [
            'display' => 'Mood', 'required' => true, 'rules' => 'string', 'width' => 50,
            'options' => [['value' => 'happy', 'label' => ''], ['value' => 'sad', 'label' => '']],
            'inline' => true,
            'conditions' => [['field' => 'title', 'value' => 'true']],
        ],
        'extra' => [],
    ];
    $state['tabs'][] = ['handle' => 'extras', 'title' => 'Extras', 'items' => []];

    $this->putJson(route('crom.blueprints.update', ['collections', 'blog', 'post']), ['blueprint' => $state])
        ->assertOk()
        ->assertJsonPath('blueprint.title', 'Article')
        ->assertJsonPath('blueprint.seo', false);

    expect(Yaml::parseFile(blueprintPath('collections/blog/post')))->toBe([
        'title' => 'Article',
        'seo' => false,
        'tabs' => [
            'main' => ['title' => 'Main', 'fields' => [
                ['handle' => 'title', 'field' => ['type' => 'text', 'display' => 'Title']],
                ['handle' => 'mood', 'field' => [
                    'type' => 'radio', 'display' => 'Mood', 'width' => 50,
                    'validate' => ['required', 'string'], 'if' => ['title' => true],
                    'options' => ['happy', 'sad'], 'inline' => true,
                ]],
            ]],
            'extras' => ['title' => 'Extras', 'fields' => []],
        ],
    ]);

    $blueprint = app(BlueprintRepository::class)->forCollection(Crom::collection('blog'), 'post');
    expect($blueprint->title())->toBe('Article')
        ->and($blueprint->field('mood')->get('options'))->toBe(['happy', 'sad'])
        ->and($blueprint->seoEnabled())->toBeFalse();
});

it('reports validation errors by path', function () {
    $state = editorState('collections/blog/post');
    $state['tabs'][0]['items'] = [
        ['kind' => 'field', 'handle' => 'Bad Handle', 'type' => 'text', 'config' => [], 'extra' => []],
        ['kind' => 'field', 'handle' => 'status', 'type' => 'text', 'config' => [], 'extra' => []],
        ['kind' => 'field', 'handle' => 'body', 'type' => 'wysiwyg', 'config' => [], 'extra' => []],
        ['kind' => 'field', 'handle' => 'dup', 'type' => 'text', 'config' => [], 'extra' => []],
        ['kind' => 'field', 'handle' => 'dup', 'type' => 'text', 'config' => [], 'extra' => []],
        ['kind' => 'import', 'fieldset' => 'missing', 'prefix' => ''],
    ];

    $this->putJson(route('crom.blueprints.update', ['collections', 'blog', 'post']), ['blueprint' => $state])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'tabs.0.items.0.handle', 'tabs.0.items.1.handle', 'tabs.0.items.2.type',
            'tabs.0.items.4.handle', 'tabs.0.items.5.fieldset',
        ]);

    expect(File::exists(blueprintPath('collections/blog/post')))->toBeFalse();
});

it('creates and deletes collection blueprints', function () {
    $this->post(route('crom.blueprints.store'), ['collection' => 'blog', 'title' => 'Video post'])
        ->assertRedirect(route('crom.blueprints.edit', ['collections', 'blog', 'video_post']));

    expect(Crom::collection('blog')->blueprintHandles())->toBe(['post', 'video_post'])
        ->and(Yaml::parseFile(blueprintPath('collections/blog/video_post'))['title'])->toBe('Video post');

    $this->post(route('crom.blueprints.store'), ['collection' => 'blog', 'title' => 'Again', 'handle' => 'video_post'])
        ->assertSessionHasErrors('handle');

    $this->delete(route('crom.blueprints.destroy', ['collections', 'blog', 'video_post']))
        ->assertRedirect(route('crom.blueprints.index'));

    expect(Crom::collection('blog')->blueprintHandles())->toBe(['post'])
        ->and(File::exists(blueprintPath('collections/blog/video_post')))->toBeFalse();

    $this->delete(route('crom.blueprints.destroy', ['collections', 'blog', 'post']))->assertSessionHasErrors('user');
    $this->delete(route('crom.blueprints.destroy', ['globals', 'seo', 'seo']))->assertNotFound();
});

it('writes a copy of a built-in global blueprint into the application', function () {
    $state = editorState('globals/seo');
    $state['tabs'][0]['items'][] = ['kind' => 'field', 'handle' => 'twitter', 'type' => 'text', 'config' => ['display' => 'Twitter'], 'extra' => []];

    $this->putJson(route('crom.blueprints.update', ['globals', 'seo', 'seo']), ['blueprint' => $state])
        ->assertOk()
        ->assertJsonPath('blueprint.seo', null);

    $contents = Yaml::parseFile(blueprintPath('globals/seo'));
    $handles = collect($contents['tabs'] ?? ['main' => $contents])->flatMap(fn ($tab) => array_column($tab['fields'], 'handle'));

    expect($handles)->toContain('twitter')->toContain('site_name')
        ->and(app(BlueprintRepository::class)->forGlobal(Crom::global('seo'))->field('twitter'))->not->toBeNull();
});

it('manages fieldsets and blocks deleting the ones in use', function () {
    $this->post(route('crom.fieldsets.store'), ['title' => 'Call to action'])
        ->assertRedirect(route('crom.fieldsets.edit', 'call_to_action'));

    $state = editorState('call_to_action', false);
    $state['tabs'][0]['items'][] = ['kind' => 'field', 'handle' => 'label', 'type' => 'text', 'config' => ['display' => 'Label'], 'extra' => []];
    $state['tabs'][0]['items'][] = ['kind' => 'import', 'fieldset' => 'call_to_action', 'prefix' => ''];

    $this->putJson(route('crom.fieldsets.update', 'call_to_action'), ['blueprint' => $state])
        ->assertJsonValidationErrors('tabs.0.items.1.fieldset');

    array_pop($state['tabs'][0]['items']);
    $this->putJson(route('crom.fieldsets.update', 'call_to_action'), ['blueprint' => $state])->assertOk();

    expect(app(BlueprintRepository::class)->rawFieldset('call_to_action'))
        ->toBe(['title' => 'Call to action', 'fields' => [['handle' => 'label', 'field' => ['type' => 'text', 'display' => 'Label']]]]);

    writeBlueprint('collections/blog/post', ['title' => 'Post', 'tabs' => ['main' => ['fields' => [
        ['handle' => 'title', 'field' => ['type' => 'text']],
        ['import' => 'call_to_action', 'prefix' => 'cta_'],
    ]]]]);

    $blueprint = app(BlueprintRepository::class)->forCollection(Crom::collection('blog'), 'post');
    expect($blueprint->field('cta_label'))->not->toBeNull();

    $this->get(route('crom.fieldsets.index'))->assertSee('1 blueprint');
    $this->delete(route('crom.fieldsets.destroy', 'call_to_action'))->assertSessionHasErrors('user');

    File::delete(blueprintPath('collections/blog/post'));
    $this->delete(route('crom.fieldsets.destroy', 'call_to_action'))->assertRedirect(route('crom.fieldsets.index'));
    expect(app(BlueprintRepository::class)->rawFieldset('call_to_action'))->toBeNull();
});

it('lists fieldtypes with their typed options for the picker', function () {
    $types = collect(app(BlueprintSchema::class)->fieldtypes())->keyBy('handle');

    expect($types)->toHaveCount(36)
        ->and($types->has(['replicator', 'grid', 'group', 'rich_text', 'users', 'page_builder', 'resource']))->toBeTrue()
        ->and(collect($types['select']['options'])->pluck('type', 'key')->all())->toMatchArray(['options' => 'options', 'multiple' => 'toggle'])
        ->and(collect($types['entries']['options'])->firstWhere('key', 'collections')['choices'])->toBe([['value' => 'blog', 'label' => 'Blog']]);
});

it('keeps the editors behind authentication', function () {
    auth('crom')->logout();

    $this->get(route('crom.blueprints.index'))->assertRedirect(route('crom.login'));
    $this->putJson(route('crom.fieldsets.update', 'x'), [])->assertUnauthorized();
});
