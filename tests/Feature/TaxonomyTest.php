<?php

use Crom\Blueprints\BlueprintRepository;
use Crom\Blueprints\BlueprintSchema;
use Crom\Content\Taxonomy;
use Crom\Content\Term;
use Crom\Contracts\TermRepository;
use Crom\Cp\Livewire\EntryEditor;
use Crom\Cp\Livewire\TermEditor;
use Crom\Facades\Crom;
use Crom\Fieldtypes\Terms;
use Crom\Support\Yaml;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

function setUpBlogWithTags(): void
{
    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true, 'blueprints' => ['post']]);
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{slug}']);
    Taxonomy::make('tags', ['title' => 'Tags', 'route' => '/blog/tags/{slug}', 'collections' => ['blog']])->save();

    $path = config('crom.paths.blueprints').'/collections/blog/post.yaml';
    File::ensureDirectoryExists(dirname($path));
    File::put($path, Yaml::dump(['title' => 'Post', 'tabs' => ['main' => ['fields' => [
        ['handle' => 'title', 'field' => ['type' => 'text']],
        ['handle' => 'content', 'field' => ['type' => 'markdown']],
        ['handle' => 'tags', 'field' => ['type' => 'terms', 'taxonomy' => 'tags']],
    ]]]]));
    Crom::blueprints()->flush();
}

function tagsField(array $config = []): Terms
{
    $blueprint = app(BlueprintRepository::class)->make('x', ['fields' => [['handle' => 'tags', 'field' => ['type' => 'terms'] + $config]]]);

    return $blueprint->field('tags')->fieldtype();
}

it('stores, finds, renames and deletes terms', function (string $driver) {
    useDriver($driver);
    setUpBlogWithTags();

    Term::make('tags', 'php', ['title' => 'PHP', 'content' => 'Server-side *scripting*.'])->save();
    Term::make('tags', 'laravel', ['title' => 'Laravel'])->save();
    Term::make('tags', 'alpine', ['title' => 'Alpine'])->save();

    expect(Crom::terms('tags')->keys()->all())->toBe(['alpine', 'laravel', 'php'])
        ->and(Crom::term('tags', 'php')->title())->toBe('PHP')
        ->and(Crom::term('tags', 'php')->get('content'))->toBe('Server-side *scripting*.')
        ->and(Crom::term('tags', 'php')->updatedAt())->not->toBeNull()
        ->and(app(TermRepository::class)->findMany('tags', ['php', 'nope', 'alpine'])->map->slug()->all())->toBe(['php', 'alpine']);

    $term = Crom::term('tags', 'php')->setSlug('php-8');
    $term->save();

    expect(Crom::term('tags', 'php'))->toBeNull()
        ->and(Crom::term('tags', 'php-8')->title())->toBe('PHP');

    $clash = Crom::term('tags', 'php-8')->setSlug('laravel');
    expect(fn () => $clash->save())->toThrow(InvalidArgumentException::class);

    Crom::term('tags', 'alpine')->delete();
    expect(Crom::terms('tags')->keys()->all())->toBe(['laravel', 'php-8']);

    app(TermRepository::class)->deleteTaxonomy('tags');
    expect(Crom::terms('tags'))->toHaveCount(0);
})->with('drivers');

it('writes file terms as Markdown with front matter', function () {
    setUpBlogWithTags();
    Term::make('tags', 'php', ['title' => 'PHP', 'content' => "Server-side.\n"])->save();

    expect(file_get_contents(contentPath('taxonomies/tags/php.md')))->toBe("---\ntitle: PHP\n---\nServer-side.\n")
        ->and(Yaml::parseFile(contentPath('taxonomies/tags.yaml')))->toBe(['title' => 'Tags', 'route' => '/blog/tags/{slug}', 'collections' => ['blog']]);
});

it('filters entries by a value in a list field', function (string $driver) {
    useDriver($driver);
    setUpBlogWithTags();

    makeEntry('blog', ['title' => 'A', 'tags' => ['php', 'laravel']], ['status' => 'published']);
    makeEntry('blog', ['title' => 'B', 'tags' => ['php']], ['status' => 'published']);
    makeEntry('blog', ['title' => 'C', 'tags' => 'laravel'], ['status' => 'published']);
    makeEntry('blog', ['title' => 'D'], ['status' => 'published']);

    $titles = fn (string $slug) => Crom::entries('blog')->whereContains('tags', $slug)->orderBy('title')->get()->map->title()->all();

    expect($titles('php'))->toBe(['A', 'B'])
        ->and($titles('laravel'))->toBe(['A', 'C'])
        ->and($titles('vue'))->toBe([])
        ->and(Crom::entries('blog')->whereContains('tags', 'php')->count())->toBe(2);
})->with('drivers');

it('creates terms from the terms field and augments them', function (string $driver) {
    useDriver($driver);
    setUpBlogWithTags();
    Term::make('tags', 'php', ['title' => 'PHP'])->save();

    expect(tagsField()->process(['php', 'Laravel Tips', 'laravel tips', ' ', 'PHP']))->toBe(['php', 'laravel-tips'])
        ->and(Crom::term('tags', 'laravel-tips')->title())->toBe('Laravel Tips')
        ->and(tagsField(['restrict' => true])->process(['php', 'New one']))->toBe(['php'])
        ->and(Crom::term('tags', 'new-one'))->toBeNull()
        ->and(tagsField(['max_items' => 1])->process(['php', 'laravel-tips']))->toBe('php');

    $augmented = tagsField()->augment(['laravel-tips', 'missing', 'php']);
    expect(array_map(fn (Term $t) => $t->title(), $augmented))->toBe(['Laravel Tips', 'PHP'])
        ->and(tagsField(['max_items' => 1])->augment('php')->slug())->toBe('php')
        ->and(tagsField()->preload(['php'])['selected'])->toBe([['value' => 'php', 'label' => 'PHP']])
        ->and(tagsField()->preload([])['options'])->toHaveCount(2);
})->with('drivers');

it('renders term pages with their published entries', function (string $driver) {
    useDriver($driver);
    setUpBlogWithTags();
    config(['crom.site.name' => 'Moonbase']);
    Term::make('tags', 'php', ['title' => 'PHP', 'content' => 'All about **PHP**.'])->save();
    Term::make('tags', 'empty', ['title' => 'Empty'])->save();

    makeEntry('blog', ['title' => 'Old post', 'tags' => ['php']], ['status' => 'published', 'date' => '2024-01-01']);
    makeEntry('blog', ['title' => 'New post', 'tags' => ['php']], ['status' => 'published', 'date' => '2025-01-01']);
    makeEntry('blog', ['title' => 'Draft post', 'tags' => ['php']]);
    makeEntry('pages', ['title' => 'A page', 'tags' => ['php']], ['status' => 'published']);

    writeView('layout.crom.html', '<head>{{ crom:seo }}</head><body>{{ template_content }}</body>');
    writeView('taxonomy.crom.html', '<h1>{{ title }} ({{ taxonomy.title }})</h1>{{ content }}<ul>{{ entries }}<li>{{ title }}</li>{{ /entries }}</ul>');

    $this->get('/blog/tags/php')
        ->assertOk()
        ->assertSee('<h1>PHP (Tags)</h1>', false)
        ->assertSee('<strong>PHP</strong>', false)
        ->assertSeeInOrder(['<li>New post</li>', '<li>Old post</li>'], false)
        ->assertDontSee('Draft post')
        ->assertDontSee('A page')
        ->assertSee('<title>PHP | Moonbase</title>', false)
        ->assertSee('<link rel="canonical" href="http://localhost/blog/tags/php">', false)
        ->assertSee('<meta name="description" content="All about PHP.">', false);

    $this->get('/blog/tags/empty')->assertOk()->assertSee('<ul></ul>', false);
    $this->get('/blog/tags/nope')->assertNotFound();
    $this->get('/blog/tags/php/extra')->assertNotFound();
})->with('drivers');

it('falls back to a built-in term page when the theme has no taxonomy template', function () {
    setUpBlogWithTags();
    Term::make('tags', 'php', ['title' => 'PHP', 'content' => 'All about **PHP**.'])->save();
    makeEntry('blog', ['title' => 'Tagged post', 'tags' => ['php']], ['status' => 'published']);
    writeView('layout.crom.html', '<main>{{ template_content }}</main>');

    $this->get('/blog/tags/php')
        ->assertOk()
        ->assertSee('<main>', false)
        ->assertSee('#PHP')
        ->assertSee('<strong>PHP</strong>', false)
        ->assertSee('href="/blog/tagged-post"', false);

    Taxonomy::make('tags', ['route' => '/blog/tags/{slug}', 'template' => 'missing'])->save();
    $this->withoutExceptionHandling()->get('/blog/tags/php');
})->throws(InvalidArgumentException::class, 'View [missing] not found');

it('gives terms no pages when the taxonomy has no route', function () {
    makeCollection('blog', ['route' => '/blog/{slug}']);
    Taxonomy::make('topics', ['title' => 'Topics'])->save();
    Term::make('topics', 'space', ['title' => 'Space'])->save();

    expect(Crom::term('topics', 'space')->url())->toBeNull();
    $this->get('/topics/space')->assertNotFound();
});

it('uses a custom template and the field configured on the blueprint', function () {
    makeCollection('blog', ['route' => '/blog/{slug}', 'blueprints' => ['post']]);
    Taxonomy::make('topics', ['route' => '/topics/{slug}', 'template' => 'topics/show'])->save();
    $path = config('crom.paths.blueprints').'/collections/blog/post.yaml';
    File::ensureDirectoryExists(dirname($path));
    File::put($path, Yaml::dump(['fields' => [['handle' => 'subjects', 'field' => ['type' => 'terms', 'taxonomy' => 'topics']]]]));
    Crom::blueprints()->flush();

    Term::make('topics', 'space')->save();
    makeEntry('blog', ['title' => 'Moon landing', 'subjects' => ['space']], ['status' => 'published']);
    writeView('topics/show.crom.html', '{{ title }}: {{ entries }}{{ title }}{{ /entries }}');

    expect(Crom::taxonomy('topics')->fieldHandle())->toBe('subjects');
    $this->get('/topics/space')->assertOk()->assertSee('Space: Moon landing');
});

it('lists terms with the taxonomy tag and filters the collection tag by term', function (string $driver) {
    useDriver($driver);
    setUpBlogWithTags();
    Term::make('tags', 'php', ['title' => 'PHP'])->save();
    Term::make('tags', 'laravel', ['title' => 'Laravel'])->save();
    Term::make('tags', 'unused', ['title' => 'Unused'])->save();

    makeEntry('blog', ['title' => 'A', 'tags' => ['php', 'laravel']], ['status' => 'published']);
    makeEntry('blog', ['title' => 'B', 'tags' => ['php']], ['status' => 'published']);
    makeEntry('blog', ['title' => 'C', 'tags' => ['laravel']]);

    expect(tpl('{{ taxonomy:tags }}[{{ title }}:{{ entries_count }}:{{ url }}]{{ /taxonomy:tags }}'))->toBe('[Laravel:1:/blog/tags/laravel][PHP:2:/blog/tags/php]')
        ->and(tpl('{{ taxonomy:tags sort="count:desc" limit="1" }}{{ slug }}{{ /taxonomy:tags }}'))->toBe('php')
        ->and(tpl('{{ taxonomy:tags show_empty="true" }}{{ slug }},{{ /taxonomy:tags }}'))->toBe('laravel,php,unused,')
        ->and(tpl('{{ collection:blog term="tags:php" sort="title" }}{{ title }}{{ /collection:blog }}'))->toBe('AB')
        ->and(tpl('{{ collection:blog term="tags:laravel" }}{{ title }}{{ /collection:blog }}'))->toBe('A');
})->with('drivers');

it('adds term pages with published entries to the sitemap', function (string $driver) {
    useDriver($driver);
    setUpBlogWithTags();
    Term::make('tags', 'php', ['title' => 'PHP'])->save();
    Term::make('tags', 'unused', ['title' => 'Unused'])->save();
    makeEntry('blog', ['title' => 'A', 'tags' => ['php']], ['status' => 'published']);

    $this->get('/sitemap.xml')
        ->assertOk()
        ->assertSee('<loc>http://localhost/blog/tags/php</loc>', false)
        ->assertDontSee('/blog/tags/unused');

    config(['crom.seo.sitemap_per_file' => 1]);
    makeEntry('blog', ['title' => 'B', 'tags' => ['php']], ['status' => 'published']);

    $this->get('/sitemap.xml')->assertSee('/sitemaps/taxonomy-tags/1.xml');
    $this->get('/sitemaps/taxonomy-tags/1.xml')->assertOk()->assertSee('/blog/tags/php');
})->with('drivers');

it('manages taxonomies in the control panel', function () {
    setUpBlogWithTags();
    loginToCp();

    $this->get(route('crom.taxonomies.index'))->assertOk()->assertSee('Tags')->assertSee('/blog/tags/{slug}');
    $this->get(route('crom.dashboard'))->assertSee(__('Taxonomies'));

    $this->post(route('crom.taxonomies.store'), ['title' => 'Categories', 'route' => 'blog/category/{slug}', 'collections' => ['blog']])
        ->assertRedirect(route('crom.taxonomies.show', 'categories'));

    expect(Crom::taxonomy('categories')->route())->toBe('/blog/category/{slug}')
        ->and(Crom::taxonomy('categories')->collections())->toBe(['blog']);

    $this->post(route('crom.taxonomies.store'), ['title' => 'Again', 'handle' => 'categories'])->assertSessionHasErrors('handle');
    $this->post(route('crom.taxonomies.store'), ['title' => 'Bad', 'route' => '/no-slug'])->assertSessionHasErrors('route');
    $this->post(route('crom.taxonomies.store'), ['title' => 'Bad', 'collections' => ['nope']])->assertSessionHasErrors('collections.0');

    $this->put(route('crom.taxonomies.update', 'categories'), ['title' => 'Sections', 'route' => ''])
        ->assertRedirect(route('crom.taxonomies.show', 'categories'));
    expect(Crom::taxonomy('categories')->title())->toBe('Sections')
        ->and(Crom::taxonomy('categories')->route())->toBeNull()
        ->and(Crom::taxonomy('categories')->collections())->toBe([]);

    Term::make('categories', 'news')->save();
    $this->delete(route('crom.taxonomies.destroy', 'categories'))->assertRedirect(route('crom.taxonomies.index'));
    expect(Crom::taxonomy('categories'))->toBeNull()
        ->and(Crom::terms('categories'))->toHaveCount(0);

    $this->get(route('crom.taxonomies.show', 'nope'))->assertNotFound();
});

it('creates, edits, renames and deletes terms in the control panel', function (string $driver) {
    useDriver($driver);
    setUpBlogWithTags();
    loginToCp();
    $post = makeEntry('blog', ['title' => 'A', 'tags' => ['php', 'laravel']], ['status' => 'published']);
    Term::make('tags', 'php', ['title' => 'PHP'])->save();
    Term::make('tags', 'laravel', ['title' => 'Laravel'])->save();

    $this->get(route('crom.taxonomies.show', 'tags'))->assertOk()->assertSee('PHP')->assertSee('Laravel');
    $this->get(route('crom.taxonomies.show', ['tags', 'q' => 'lara']))->assertSee('Laravel')->assertDontSee('>PHP<', false);
    $this->get(route('crom.terms.create', 'tags'))->assertOk()->assertSeeLivewire('crom-term-editor');
    $this->get(route('crom.terms.edit', ['tags', 'php']))->assertOk()->assertSee('PHP');
    $this->get(route('crom.terms.edit', ['tags', 'nope']))->assertNotFound();

    Livewire::test(TermEditor::class, ['taxonomy' => 'tags'])
        ->set('values.title', 'Vue JS')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('crom.terms.edit', ['tags', 'vue-js']));
    expect(Crom::term('tags', 'vue-js')->title())->toBe('Vue JS');

    Livewire::test(TermEditor::class, ['taxonomy' => 'tags'])
        ->set('values.title', 'PHP')
        ->call('save')
        ->assertHasErrors('values.slug');

    Livewire::test(TermEditor::class, ['taxonomy' => 'tags', 'slug' => 'php'])
        ->assertSet('values.slug', 'php')
        ->set('values.content', 'About PHP.')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('crom-saved');
    expect(Crom::term('tags', 'php')->get('content'))->toBe('About PHP.');

    Livewire::test(TermEditor::class, ['taxonomy' => 'tags', 'slug' => 'php'])
        ->set('values.slug', 'php-lang')
        ->call('save')
        ->assertRedirect(route('crom.terms.edit', ['tags', 'php-lang']));

    expect(Crom::term('tags', 'php'))->toBeNull()
        ->and(Crom::term('tags', 'php-lang')->get('content'))->toBe('About PHP.')
        ->and(Crom::entry($post->id())->get('tags'))->toBe(['php-lang', 'laravel']);

    $this->delete(route('crom.terms.destroy', ['tags', 'laravel']))->assertRedirect(route('crom.taxonomies.show', 'tags'));
    expect(Crom::term('tags', 'laravel'))->toBeNull();
})->with('drivers');

it('tags entries from the entry editor, creating new terms', function () {
    setUpBlogWithTags();
    loginToCp();
    Term::make('tags', 'php', ['title' => 'PHP'])->save();

    $this->get(route('crom.entries.create', 'blog'))->assertOk()->assertSee('cromTermsField', false)->assertSee('PHP');

    Livewire::test(EntryEditor::class, ['collection' => 'blog'])
        ->set('values.title', 'Tagged')
        ->set('values.tags', ['php', 'Brand New'])
        ->call('publish')
        ->assertHasNoErrors();

    $entry = Crom::entries('blog')->first();
    expect($entry->get('tags'))->toBe(['php', 'brand-new'])
        ->and(Crom::term('tags', 'brand-new')->title())->toBe('Brand New')
        ->and(collect($entry->augmentedValue('tags'))->map->title()->all())->toBe(['PHP', 'Brand New']);
});

it('edits a taxonomy blueprint in the blueprint editor', function () {
    setUpBlogWithTags();
    loginToCp();

    $this->get(route('crom.blueprints.index'))->assertSee('Tags');
    $this->get(route('crom.blueprints.edit', ['taxonomies', 'tags', 'tags']))->assertOk()->assertSee('cromBlueprintEditor', false);
    $this->get(route('crom.blueprints.edit', ['taxonomies', 'tags', 'other']))->assertNotFound();

    $state = app(BlueprintSchema::class)->toEditor(BlueprintRepository::defaultTermBlueprint('Tags'));
    $state['tabs'][0]['items'][] = ['kind' => 'field', 'handle' => 'colour', 'type' => 'text', 'config' => [], 'extra' => []];

    $this->putJson(route('crom.blueprints.update', ['taxonomies', 'tags', 'tags']), ['blueprint' => $state])->assertOk();

    $blueprint = Crom::taxonomy('tags')->blueprint();
    expect($blueprint->field('colour'))->not->toBeNull()
        ->and($blueprint->field('slug'))->not->toBeNull()
        ->and($blueprint->field('content'))->not->toBeNull();
});
