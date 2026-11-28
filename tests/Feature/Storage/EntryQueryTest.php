<?php

declare(strict_types=1);

use Crom\Contracts\EntryRepository;
use Crom\Facades\Crom;

beforeEach(function () {
    makeCollection('blog', ['route' => '/blog/{slug}', 'dated' => true, 'sort' => 'date:desc']);
    makeCollection('pages', ['route' => '/{parent_uri}/{slug}', 'structured' => true]);
});

function seedPosts(): void
{
    makeEntry('blog', ['title' => 'Alpha', 'featured' => true, 'views' => 10, 'seo' => ['noindex' => false]], ['date' => '2026-01-01', 'status' => 'published']);
    makeEntry('blog', ['title' => 'Bravo', 'featured' => false, 'views' => 5], ['date' => '2026-02-01', 'status' => 'published']);
    makeEntry('blog', ['title' => 'Charlie', 'featured' => true, 'views' => 20, 'seo' => ['noindex' => true]], ['date' => '2026-03-01', 'status' => 'draft']);
    makeEntry('blog', ['title' => 'Delta', 'views' => 15], ['date' => '2026-04-01', 'status' => 'published']);
}

function titles($entries): array
{
    return $entries->map->get('title')->values()->all();
}

it('applies the collection default sort', function (string $driver) {
    useDriver($driver);
    seedPosts();

    expect(titles(Crom::entries('blog')->get()))->toBe(['Delta', 'Charlie', 'Bravo', 'Alpha']);
})->with('drivers');

it('filters on system fields', function (string $driver) {
    useDriver($driver);
    seedPosts();

    expect(titles(Crom::entries('blog')->where('status', 'published')->orderBy('title')->get()))
        ->toBe(['Alpha', 'Bravo', 'Delta'])
        ->and(Crom::entries('blog')->where('date', '>=', '2026-02-01')->count())->toBe(3)
        ->and(Crom::entries('blog')->where('date', '<', now()->setDate(2026, 2, 1)->startOfDay())->count())->toBe(1)
        ->and(Crom::entries('blog')->where('slug', 'bravo')->first()->get('title'))->toBe('Bravo');
})->with('drivers');

it('filters on data fields', function (string $driver) {
    useDriver($driver);
    seedPosts();

    expect(titles(Crom::entries('blog')->where('featured', true)->orderBy('title')->get()))->toBe(['Alpha', 'Charlie'])
        ->and(titles(Crom::entries('blog')->where('featured', false)->get()))->toBe(['Bravo'])
        ->and(titles(Crom::entries('blog')->where('views', '>', 10)->orderBy('views')->get()))->toBe(['Delta', 'Charlie'])
        ->and(titles(Crom::entries('blog')->where('views', '<=', 10)->orderBy('views', 'desc')->get()))->toBe(['Alpha', 'Bravo'])
        ->and(titles(Crom::entries('blog')->where('seo.noindex', true)->get()))->toBe(['Charlie'])
        ->and(titles(Crom::entries('blog')->where('title', '!=', 'Alpha')->orderBy('title')->get()))->toBe(['Bravo', 'Charlie', 'Delta']);
})->with('drivers');

it('supports like, in, null and not null', function (string $driver) {
    useDriver($driver);
    seedPosts();

    expect(titles(Crom::entries('blog')->where('title', 'like', '%a%')->orderBy('title')->get()))->toBe(['Alpha', 'Bravo', 'Charlie', 'Delta'])
        ->and(titles(Crom::entries('blog')->where('title', 'like', 'b%')->get()))->toBe(['Bravo'])
        ->and(titles(Crom::entries('blog')->whereIn('title', ['Alpha', 'Delta'])->orderBy('title')->get()))->toBe(['Alpha', 'Delta'])
        ->and(titles(Crom::entries('blog')->where('title', 'in', ['Bravo'])->get()))->toBe(['Bravo'])
        ->and(titles(Crom::entries('blog')->whereNotIn('title', ['Alpha', 'Delta'])->orderBy('title')->get()))->toBe(['Bravo', 'Charlie'])
        ->and(titles(Crom::entries('blog')->whereNull('featured')->get()))->toBe(['Delta'])
        ->and(titles(Crom::entries('blog')->whereNotNull('featured')->orderBy('title')->get()))->toBe(['Alpha', 'Bravo', 'Charlie'])
        ->and(titles(Crom::entries('blog')->where('featured', null)->get()))->toBe(['Delta']);
})->with('drivers');

it('limits, offsets and paginates', function (string $driver) {
    useDriver($driver);
    seedPosts();

    expect(titles(Crom::entries('blog')->orderBy('title')->limit(2)->get()))->toBe(['Alpha', 'Bravo'])
        ->and(titles(Crom::entries('blog')->orderBy('title')->offset(1)->limit(2)->get()))->toBe(['Bravo', 'Charlie'])
        ->and(titles(Crom::entries('blog')->orderBy('title')->offset(3)->get()))->toBe(['Delta']);

    $page = Crom::entries('blog')->orderBy('title')->paginate(3, 2);

    expect($page->total())->toBe(4)
        ->and($page->lastPage())->toBe(2)
        ->and(titles($page->getCollection()))->toBe(['Delta']);
})->with('drivers');

it('queries across collections', function (string $driver) {
    useDriver($driver);
    seedPosts();
    makeEntry('pages', ['title' => 'About'], ['status' => 'published']);

    expect(Crom::entries()->count())->toBe(5)
        ->and(Crom::entries(['blog', 'pages'])->where('status', 'published')->count())->toBe(4)
        ->and(Crom::entries('pages')->first()->get('title'))->toBe('About');
})->with('drivers');

it('finds entries by id and uri', function (string $driver) {
    useDriver($driver);
    $entry = makeEntry('blog', ['title' => 'Hello World'], ['status' => 'published']);

    $repo = app(EntryRepository::class);

    expect($entry->id())->toHaveLength(26)
        ->and($entry->slug())->toBe('hello-world')
        ->and($entry->uri())->toBe('/blog/hello-world')
        ->and($repo->find($entry->id())->get('title'))->toBe('Hello World')
        ->and($repo->findByUri('/blog/hello-world')->id())->toBe($entry->id())
        ->and($repo->findMany([$entry->id(), 'missing'])->keys()->all())->toBe([$entry->id()]);
})->with('drivers');

it('computes structured uris and updates descendants', function (string $driver) {
    useDriver($driver);
    $home = makeEntry('pages', ['title' => 'Home'], ['slug' => 'home']);
    $about = makeEntry('pages', ['title' => 'About']);
    $team = makeEntry('pages', ['title' => 'Team'], ['parent' => $about->id()]);
    $people = makeEntry('pages', ['title' => 'People'], ['parent' => $team->id()]);

    $repo = app(EntryRepository::class);

    expect($home->uri())->toBe('/')
        ->and($people->uri())->toBe('/about/team/people')
        ->and($about->order())->toBe(2)
        ->and($team->order())->toBe(1);

    $about->setSlug('company')->save();

    expect($repo->find($team->id())->uri())->toBe('/company/team')
        ->and($repo->find($people->id())->uri())->toBe('/company/team/people')
        ->and($repo->findByUri('/company/team/people')?->id())->toBe($people->id());
})->with('drivers');

it('re-parents children when a parent is deleted', function (string $driver) {
    useDriver($driver);
    $about = makeEntry('pages', ['title' => 'About']);
    $team = makeEntry('pages', ['title' => 'Team'], ['parent' => $about->id()]);

    $about->delete();

    $team = app(EntryRepository::class)->find($team->id());

    expect($team->parent())->toBeNull()
        ->and($team->uri())->toBe('/team')
        ->and(Crom::entries('pages')->count())->toBe(1);
})->with('drivers');

it('prevents cycles in the tree', function (string $driver) {
    useDriver($driver);
    $a = makeEntry('pages', ['title' => 'A']);
    $b = makeEntry('pages', ['title' => 'B'], ['parent' => $a->id()]);

    $a->setParent($b->id())->save();
})->with('drivers')->throws(InvalidArgumentException::class);

it('eager loads related entries in one batch', function (string $driver) {
    useDriver($driver);
    makeCollection('authors');
    $author = makeEntry('authors', ['title' => 'Ada']);
    makeEntry('blog', ['title' => 'One', 'author' => $author->id()]);
    makeEntry('blog', ['title' => 'Two', 'author' => $author->id()]);

    $entries = Crom::entries('blog')->with(['author'])->get();

    expect($entries)->toHaveCount(2);
})->with('drivers');
