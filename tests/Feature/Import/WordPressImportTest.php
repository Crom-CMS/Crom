<?php

declare(strict_types=1);

use Crom\Facades\Crom;
use Crom\Import\WordPress\WordPressImportJob;
use Crom\Import\WordPress\WxRReader;
use Crom\Jobs\JobRunner;
use Crom\Jobs\JobState;
use Crom\Seo\RedirectRepository;
use Illuminate\Support\Facades\File;

function wxrFixture(string $name = 'sample.wxr.xml'): string
{
    return dirname(__DIR__, 2).'/Fixtures/wordpress/'.$name;
}

it('imports wordpress posts pages terms images redirects and yoast meta', function (string $driver) {
    useDriver($driver);
    loginToCp();

    $uploads = dirname(wxrFixture()).'/uploads';
    $runner = app(JobRunner::class);
    $state = $runner->start(WordPressImportJob::TYPE, [
        'wxr' => wxrFixture(),
        'posts_collection' => 'blog',
        'pages_collection' => 'pages',
        'content_format' => 'rich_text',
        'uploads_path' => $uploads,
        'download_images' => false,
        'dry_run' => false,
    ]);
    $state = $runner->runToCompletion($state->id, 5.0);

    expect($state->status)->toBe(JobState::STATUS_COMPLETED)
        ->and(Crom::users()->findByEmail('ada@example.com'))->not->toBeNull()
        ->and(Crom::term('categories', 'news')?->title())->toBe('News')
        ->and(Crom::term('tags', 'php')?->title())->toBe('PHP');

    $post = Crom::entries('blog')->where('slug', 'hello-from-wordpress')->first();
    expect($post)->not->toBeNull()
        ->and($post->get('seo.title'))->toBe('Yoast Title')
        ->and($post->get('seo.description'))->toBe('Yoast description here.')
        ->and($post->get('categories'))->toContain('news')
        ->and($post->get('tags'))->toContain('php');

    $about = Crom::entries('pages')->where('slug', 'about')->first();
    $child = Crom::entries('pages')->where('slug', 'child')->first();
    expect($about)->not->toBeNull()
        ->and($child)->not->toBeNull()
        ->and($child->parent())->toBe($about->id());

    $redirects = app(RedirectRepository::class)->all();
    expect($redirects->first(fn ($r) => str_contains($r->from, 'hello-from-wordpress')))->not->toBeNull();

    if (is_file($uploads.'/2020/01/hero.jpg')) {
        expect($post->get('featured_image'))->not->toBeNull();
    }
})->with('drivers');

it('resumes a wordpress import after interruption', function () {
    useDriver('file');
    loginToCp();

    $runner = app(JobRunner::class);
    $state = $runner->start(WordPressImportJob::TYPE, [
        'wxr' => wxrFixture(),
        'posts_collection' => 'blog',
        'pages_collection' => 'pages',
        'content_format' => 'markdown',
        'uploads_path' => dirname(wxrFixture()).'/uploads',
        'dry_run' => false,
    ]);

    // Force a pause after prepare by continuing with a tiny budget once.
    $paused = $runner->continue($state->id, 0.00001);
    expect($paused->status)->not->toBe(JobState::STATUS_FAILED);

    $state = $runner->runToCompletion($state->id, 5.0);
    expect($state->status)->toBe(JobState::STATUS_COMPLETED)
        ->and(Crom::entries('blog')->where('slug', 'hello-from-wordpress')->first())->not->toBeNull();
});

it('rejects XXE payloads when parsing WXR', function () {
    $summary = app(WxRReader::class)->summarize(wxrFixture('xxe.wxr.xml'));
    // External entity must not expand file contents into the title channel;
    // posts may still be counted but /etc/passwd content must not leak.
    $json = json_encode($summary);
    expect($json)->not->toContain('root:')
        ->and($summary['posts'])->toBeGreaterThanOrEqual(0);
});

it('dry-runs wordpress import without writing', function () {
    useDriver('file');
    $before = Crom::users()->count();
    $runner = app(JobRunner::class);
    $state = $runner->start(WordPressImportJob::TYPE, [
        'wxr' => wxrFixture(),
        'posts_collection' => 'blog',
        'pages_collection' => 'pages',
        'dry_run' => true,
    ]);
    $state = $runner->runToCompletion($state->id, 5.0);
    expect($state->status)->toBe(JobState::STATUS_COMPLETED)
        ->and(Crom::users()->count())->toBe($before)
        ->and($state->summary['posts'] ?? 0)->toBeGreaterThan(0);
});

it('enforces import permission on the CP wizard', function () {
    useDriver('file');
    $user = \Crom\Content\User::make()
        ->setName('Editor')
        ->setEmail('importer@example.com')
        ->setPassword('secret-password')
        ->setSuper(false)
        ->setPermissions(['cp'])
        ->save();
    test()->actingAs($user, 'crom');
    $this->get(route('crom.import.index'))->assertForbidden();
    $user->setPermissions(['cp', 'import'])->save();
    $this->get(route('crom.import.index'))->assertOk();
});
