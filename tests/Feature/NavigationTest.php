<?php

declare(strict_types=1);

use Crom\Content\Taxonomy;
use Crom\Content\Term;
use Crom\Facades\Crom;
use Crom\Navigation\Menu;
use Crom\Navigation\NavItem;
use Crom\Support\Yaml;

beforeEach(function () {
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{parent_uri}/{slug}', 'structured' => true]);
});

/**
 * A main menu: About (with Team below it), a draft page with a child, a term, a URL and a heading.
 *
 * @return array<string, string> entry ids
 */
function setUpMainMenu(): array
{
    Taxonomy::make('tags', ['title' => 'Tags', 'route' => '/tags/{slug}'])->save();
    Term::make('tags', 'php', ['title' => 'PHP'])->save();

    $about = makeEntry('pages', ['title' => 'About'], ['status' => 'published', 'slug' => 'about']);
    $team = makeEntry('pages', ['title' => 'Team'], ['status' => 'published', 'slug' => 'team', 'parent' => $about->id()]);
    $draft = makeEntry('pages', ['title' => 'Secret'], ['slug' => 'secret']);

    Menu::make('main', ['title' => 'Main', 'tree' => [
        ['entry' => $about->id(), 'children' => [
            ['entry' => $team->id(), 'title' => 'Our team'],
        ]],
        ['entry' => $draft->id(), 'children' => [['url' => '/hidden-with-parent', 'title' => 'Hidden']]],
        ['entry' => 'missing-id'],
        ['term' => 'tags::php'],
        ['term' => 'tags::nope'],
        ['url' => 'https://example.com/docs', 'title' => 'Docs', 'new_window' => true, 'class' => 'docs-link'],
        ['title' => 'Elsewhere', 'children' => [['url' => '/contact', 'title' => 'Contact']]],
    ]])->save();

    return ['about' => $about->id(), 'team' => $team->id(), 'draft' => $draft->id()];
}

it('stores menus as YAML in content/navigation', function () {
    Menu::make('footer', ['title' => 'Footer', 'max_depth' => 2, 'tree' => [
        ['url' => '/a', 'title' => 'A', 'children' => [['url' => '/b', 'title' => '']]],
        ['title' => ''],
        'junk',
    ]])->save();

    $stored = Yaml::parseFile(contentPath('navigation/footer.yaml'));

    expect($stored)->toBe(['title' => 'Footer', 'max_depth' => 2, 'tree' => [
        ['url' => '/a', 'title' => 'A', 'children' => [['url' => '/b']]],
    ]])
        ->and(Crom::menu('footer')->itemCount())->toBe(2)
        ->and(Crom::menu('footer')->maxDepth())->toBe(2)
        ->and(Crom::menus()->keys()->all())->toBe(['footer']);

    Crom::menu('footer')->delete();
    expect(Crom::menu('footer'))->toBeNull();
});

it('renders menus with the nav tag', function (string $driver) {
    useDriver($driver);
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{parent_uri}/{slug}', 'structured' => true]);
    setUpMainMenu();

    $source = '{{ nav:main }}[{{ title }}|{{ url }}|{{ type }}{{ if is_current }}|current{{ /if }}{{ if is_active }}|active{{ /if }}{{ if new_window }}|blank{{ /if }}{{ if class }}|{{ class }}{{ /if }}{{ if children }}({{ *recursive children* }}){{ /if }}]{{ /nav:main }}';

    expect(tpl($source, ['current_uri' => '/about/team']))->toBe(
        '[About|/about|entry|active([Our team|/about/team|entry|current|active])]'
        .'[PHP|/tags/php|term]'
        .'[Docs|https://example.com/docs|url|blank|docs-link]'
        .'[Elsewhere||text([Contact|/contact|url])]'
    )
        ->and(tpl('{{ nav:main depth="1" }}{{ title }}{{ if children }}!{{ /if }} {{ /nav:main }}'))->toBe('About PHP Docs Elsewhere ')
        ->and(tpl('{{ nav from="main" }}{{ title }} {{ /nav }}'))->toBe('About PHP Docs Elsewhere ');

    Crom::menu('main')->set('max_depth', 1)->save();
    expect(tpl('{{ nav:main }}{{ if children }}!{{ /if }}{{ /nav:main }}'))->toBe('');
})->with('drivers');

it('marks links to the current host as current and keeps external links inactive', function () {
    Menu::make('main', ['tree' => [
        ['url' => 'http://localhost/contact/', 'title' => 'Contact'],
        ['url' => 'https://elsewhere.test/contact', 'title' => 'Other'],
        ['url' => '#top', 'title' => 'Top'],
    ]])->save();

    expect(tpl('{{ nav:main }}{{ title }}{{ if is_current }}*{{ /if }}{{ if is_external }}^{{ /if }} {{ /nav:main }}', ['current_uri' => '/contact']))
        ->toBe('Contact*^ Other^ Top ');
});

it('falls back to the collection when there is no menu with that handle', function () {
    makeEntry('pages', ['title' => 'About'], ['status' => 'published', 'slug' => 'about']);

    expect(tpl('{{ nav:pages }}{{ title }}{{ /nav:pages }}'))->toBe('About')
        ->and(tpl('{{ nav:nothing }}{{ title }}{{ /nav:nothing }}'))->toBe('');

    Menu::make('pages', ['tree' => [['url' => '/x', 'title' => 'Menu wins']]])->save();
    expect(tpl('{{ nav:pages }}{{ title }}{{ /nav:pages }}'))->toBe('Menu wins');
});

it('gives Blade the same items through crom_nav and Crom::nav', function () {
    setUpMainMenu();

    $items = crom_nav('main');

    expect($items->map->title()->all())->toBe(['About', 'PHP', 'Docs', 'Elsewhere'])
        ->and($items[0])->toBeInstanceOf(NavItem::class)
        ->and($items[0]->children[0]->title())->toBe('Our team')
        ->and($items[1]->term->slug())->toBe('php')
        ->and($items[2]->new_window)->toBeTrue()
        ->and($items[3]->url())->toBeNull()
        ->and(Crom::nav('main', 1)[0]->children)->toBeEmpty();
});

it('lists, creates and deletes menus in the control panel', function () {
    loginToCp();

    $this->get(route('crom.dashboard'))->assertSee(route('crom.navigation.index'));
    $this->get(route('crom.navigation.index'))->assertOk()->assertSee('No menus yet');

    $this->post(route('crom.navigation.store'), ['title' => 'Main menu'])->assertRedirect(route('crom.navigation.show', 'main_menu'));
    $this->post(route('crom.navigation.store'), ['title' => 'Again', 'handle' => 'main_menu'])->assertSessionHasErrors('handle');
    $this->post(route('crom.navigation.store'), ['title' => 'Bad', 'handle' => 'Bad Handle'])->assertSessionHasErrors('handle');

    $this->get(route('crom.navigation.index'))->assertSee('Main menu')->assertSee('main_menu');
    $this->get(route('crom.navigation.show', 'main_menu'))->assertOk()->assertSee('cromMenuEditor', false)->assertSee('{{ nav:main_menu }}');
    $this->get(route('crom.navigation.show', 'nope'))->assertNotFound();

    $this->delete(route('crom.navigation.destroy', 'main_menu'))->assertRedirect(route('crom.navigation.index'));
    expect(Crom::menu('main_menu'))->toBeNull();
});

it('saves the menu tree from the editor', function () {
    $ids = setUpMainMenu();
    loginToCp();

    $page = $this->get(route('crom.navigation.show', 'main'))->assertOk();
    expect($page->viewData('state')['tree'][0])->toMatchArray(['type' => 'entry', 'entry' => $ids['about'], 'title' => ''])
        ->and($page->viewData('state')['tree'][0]['target'])->toBe(['label' => 'About', 'hint' => '/about', 'status' => 'published'])
        ->and($page->viewData('state')['tree'][1]['target']['status'])->toBe('draft')
        ->and($page->viewData('state')['tree'][2]['target'])->toBeNull()
        ->and($page->viewData('state')['tree'][5]['extra'])->toEqual((object) ['class' => 'docs-link'])
        ->and($page->viewData('terms'))->toBe([['value' => 'tags::php', 'label' => 'PHP', 'group' => 'Tags']]);

    $this->putJson(route('crom.navigation.update', 'main'), [
        'title' => 'Primary',
        'max_depth' => 2,
        'tree' => [
            ['type' => 'entry', 'entry' => $ids['about'], 'title' => '', 'new_window' => false, 'extra' => ['class' => 'x'], 'children' => [
                ['type' => 'term', 'term' => 'tags::php', 'title' => 'Tagged PHP', 'children' => []],
            ]],
            ['type' => 'url', 'url' => 'mailto:hi@example.com', 'title' => 'Mail', 'new_window' => true, 'children' => []],
            ['type' => 'text', 'title' => 'Heading', 'url' => '/ignored', 'children' => []],
        ],
    ])->assertOk()->assertJsonPath('menu.title', 'Primary')->assertJsonPath('menu.tree.0.children.0.target.label', 'PHP');

    expect(Yaml::parseFile(contentPath('navigation/main.yaml')))->toBe([
        'title' => 'Primary',
        'tree' => [
            ['entry' => $ids['about'], 'class' => 'x', 'children' => [['term' => 'tags::php', 'title' => 'Tagged PHP']]],
            ['url' => 'mailto:hi@example.com', 'title' => 'Mail', 'new_window' => true],
            ['title' => 'Heading'],
        ],
        'max_depth' => 2,
    ]);

    $this->putJson(route('crom.navigation.update', 'main'), ['title' => 'Primary', 'max_depth' => null, 'tree' => []])->assertOk();
    expect(Crom::menu('main')->maxDepth())->toBeNull()->and(Crom::menu('main')->tree())->toBe([]);
});

it('rejects invalid menu items with the path of the item', function (array $item, string $message) {
    setUpMainMenu();
    loginToCp();

    $this->putJson(route('crom.navigation.update', 'main'), [
        'title' => 'Main',
        'tree' => [['type' => 'text', 'title' => 'Group', 'children' => [$item]]],
    ])->assertUnprocessable()->assertJsonPath('errors', ['tree.0.children.0' => [$message]]);
})->with([
    'javascript url' => [['type' => 'url', 'url' => 'javascript:alert(1)'], 'Enter a URL starting with /, #, http://, https://, mailto: or tel:.'],
    'relative url' => [['type' => 'url', 'url' => 'contact'], 'Enter a URL starting with /, #, http://, https://, mailto: or tel:.'],
    'unknown entry' => [['type' => 'entry', 'entry' => 'nope'], 'Choose an entry.'],
    'unknown term' => [['type' => 'term', 'term' => 'tags::nope'], 'Choose a term.'],
    'text without title' => [['type' => 'text', 'title' => ' '], 'A text item needs a title.'],
    'no type' => [['title' => 'What'], 'Choose what this item links to.'],
]);

it('keeps the navigation section for logged-in users only', function () {
    Menu::make('main')->save();

    $this->get(route('crom.navigation.index'))->assertRedirect(route('crom.login'));
    $this->putJson(route('crom.navigation.update', 'main'), ['title' => 'X', 'tree' => []])->assertUnauthorized();
});
