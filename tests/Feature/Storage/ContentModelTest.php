<?php

declare(strict_types=1);

use Crom\Content\GlobalSet;
use Crom\Content\User;
use Crom\Contracts\AssetRepository;
use Crom\Contracts\UserRepository;
use Crom\Events\EntryDeleted;
use Crom\Events\EntrySaved;
use Crom\Facades\Crom;
use Crom\Support\InvalidPathException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;

it('reads collection config', function () {
    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true, 'sort' => 'date:desc', 'blueprints' => ['post']]);

    $blog = Crom::collection('blog');

    expect($blog->title())->toBe('Blog')
        ->and($blog->dated())->toBeTrue()
        ->and($blog->sort())->toBe(['date', 'desc'])
        ->and($blog->defaultBlueprint())->toBe('post')
        ->and($blog->layout())->toBe('layout')
        ->and(Crom::collections()->keys()->all())->toBe(['blog']);
});

it('saves and loads global sets, with a built-in seo set', function () {
    GlobalSet::make('settings')->setTitle('Site Settings')->set('site_name', 'Beyond')->save();

    expect(Crom::global('settings')->get('site_name'))->toBe('Beyond')
        ->and(Crom::global('seo'))->not->toBeNull()
        ->and(Crom::globals()->keys()->all())->toBe(['settings', 'seo'])
        ->and(contentPath('globals/settings.yaml'))->toBeFile();
});

it('stores users', function (string $driver) {
    useDriver($driver);

    $user = User::make()->setName('Ada')->setEmail('ADA@example.com')->setPassword('secret-pass')->setSuper(true)->save();
    $repo = app(UserRepository::class);

    expect($repo->findByEmail('ada@example.com')->id())->toBe($user->id())
        ->and($repo->find($user->id())->name())->toBe('Ada')
        ->and(Hash::check('secret-pass', $repo->find($user->id())->getAuthPassword()))->toBeTrue()
        ->and($repo->count())->toBe(1);

    $user->setEmail('ada@new.test')->save();

    expect($repo->count())->toBe(1)->and($repo->findByEmail('ada@new.test'))->not->toBeNull();

    $repo->delete($user);

    expect($repo->count())->toBe(0);
})->with('drivers');

it('dispatches entry events', function (string $driver) {
    useDriver($driver);
    Event::fake([EntrySaved::class, EntryDeleted::class]);
    makeCollection('pages');

    makeEntry('pages', ['title' => 'A'])->delete();

    Event::assertDispatched(EntrySaved::class);
    Event::assertDispatched(EntryDeleted::class);
})->with('drivers');

it('uploads assets with metadata', function () {
    $repo = app(AssetRepository::class);
    $asset = $repo->upload(UploadedFile::fake()->image('My Photo.JPG', 40, 30), 'blog');

    expect($asset->path())->toBe('blog/my-photo.jpg')
        ->and($asset->get('width'))->toBe(40)
        ->and($asset->isImage())->toBeTrue()
        ->and($asset->url())->toBe('http://localhost/storage/assets/blog/my-photo.jpg');

    $asset->set('alt', 'A photo')->save();

    expect($repo->find('blog/my-photo.jpg')->alt())->toBe('A photo')
        ->and($repo->findByUrl('/storage/assets/blog/my-photo.jpg')?->path())->toBe('blog/my-photo.jpg')
        ->and($repo->in('blog'))->toHaveCount(1)
        ->and($repo->folders())->toBe(['blog']);

    $second = $repo->upload(UploadedFile::fake()->image('my-photo.jpg'), 'blog');
    expect($second->path())->toBe('blog/my-photo-1.jpg');

    $repo->delete($asset);
    expect($repo->find('blog/my-photo.jpg'))->toBeNull();
});

it('rejects disallowed uploads and traversal', function () {
    $repo = app(AssetRepository::class);

    expect(fn () => $repo->upload(UploadedFile::fake()->create('shell.php', 1)))->toThrow(InvalidPathException::class)
        ->and(fn () => $repo->upload(UploadedFile::fake()->image('a.jpg'), '../../etc'))->toThrow(InvalidPathException::class)
        ->and($repo->find('../.env'))->toBeNull();
});
