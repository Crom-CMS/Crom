<?php

declare(strict_types=1);

use Crom\Auth\Permissions;
use Crom\Content\GlobalSet;
use Crom\Content\User;
use Crom\Facades\Crom;
use Crom\Git\GitEnvironment;
use Crom\Git\GitLock;
use Crom\Git\GitLog;
use Crom\Git\GitManager;
use Crom\Git\GitPaths;
use Crom\Git\PendingChange;
use Crom\Settings\SettingsApplier;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Symfony\Component\Process\Process;

function gitAvailable(): bool
{
    if (! function_exists('proc_open')) {
        return false;
    }

    $process = new Process(['git', '--version']);
    $process->run();

    return $process->isSuccessful();
}

function gitRun(string $cwd, array $args): string
{
    $process = new Process(array_merge(['git'], $args), $cwd);
    $process->run();
    if (! $process->isSuccessful()) {
        throw new RuntimeException(trim($process->getErrorOutput() ?: $process->getOutput()) ?: 'git failed');
    }

    return trim($process->getOutput());
}

/**
 * Init a repo whose tracked layout matches crom.git.paths relative to the repo root.
 * Content/blueprints/fieldsets live inside the repo; crom.paths point there.
 *
 * @return array{repo: string, bare: string}
 */
function prepareGitRepo(?string $contentBranch = null): array
{
    $repo = (string) config('crom.git.path');
    $sandbox = dirname($repo);
    $bare = $sandbox.'/remote.git';

    File::ensureDirectoryExists($repo.'/content/collections/pages');
    File::ensureDirectoryExists($repo.'/content/settings');
    File::ensureDirectoryExists($repo.'/resources/blueprints');
    File::ensureDirectoryExists($repo.'/resources/fieldsets');
    File::ensureDirectoryExists($repo.'/config');
    file_put_contents($repo.'/config/crom.php', "<?php\nreturn [];\n");
    file_put_contents($repo.'/content/sites.yaml', "sites: []\n");
    file_put_contents($repo.'/README.md', "crom git test\n");

    // Point Crom content paths into the repo.
    config([
        'crom.paths.content' => $repo.'/content',
        'crom.paths.blueprints' => $repo.'/resources/blueprints',
        'crom.paths.fieldsets' => $repo.'/resources/fieldsets',
        'crom.git.enabled' => true,
        'crom.git.path' => $repo,
        'crom.git.auto_commit' => true,
        'crom.git.auto_push' => false,
        'crom.git.remote' => 'origin',
        'crom.git.branch' => 'main',
        'crom.git.content_branch' => $contentBranch,
        'crom.git.message' => '{action} {type} "{title}" by {user}',
        'crom.git.user.use_cp_user' => true,
        'crom.git.user.name' => 'Crom Bot',
        'crom.git.user.email' => 'crom@example.test',
        'crom.git.paths' => [
            'content',
            'resources/blueprints',
            'resources/fieldsets',
            'config/crom.php',
            'content/sites.yaml',
            'content/settings',
        ],
    ]);

    Crom::flushRepositories();
    app(GitEnvironment::class)->reset();

    // Empty template avoids copying sample hooks (often blocked under sandboxed /tmp).
    $emptyTemplate = $sandbox.'/git-template';
    File::ensureDirectoryExists($emptyTemplate);
    gitRun($repo, ['-c', 'init.templateDir='.$emptyTemplate, 'init', '-b', 'main']);
    gitRun($repo, ['config', 'user.name', 'Test']);
    gitRun($repo, ['config', 'user.email', 'test@example.test']);
    gitRun($repo, ['config', 'commit.gpgsign', 'false']);
    gitRun($repo, ['add', '.']);
    gitRun($repo, ['commit', '-m', 'initial']);

    gitRun($sandbox, ['-c', 'init.templateDir='.$emptyTemplate, 'init', '--bare', $bare]);
    gitRun($repo, ['remote', 'add', 'origin', $bare]);
    gitRun($repo, ['push', '-u', 'origin', 'main']);

    if ($contentBranch) {
        gitRun($repo, ['push', 'origin', 'main:'.$contentBranch]);
    }

    return ['repo' => $repo, 'bare' => $bare];
}

function flushGit(): void
{
    app(GitManager::class)->flushQueue();
}

beforeEach(function () {
    if (! gitAvailable()) {
        $this->markTestSkipped('git / proc_open unavailable');
    }
});

it('auto-commits on entry save with the message template', function () {
    useDriver('file');
    prepareGitRepo();
    $user = loginToCp();
    makeCollection('pages', ['title' => 'Pages', 'route' => '{slug}', 'structure' => true]);

    makeEntry('pages', ['title' => 'Hello Git'], ['slug' => 'hello-git', 'status' => 'published']);
    flushGit();

    $log = gitRun(config('crom.git.path'), ['log', '-1', '--pretty=%s']);
    expect($log)->toContain('Updated entry "Hello Git" by '.$user->name());
});

it('queues saves on the database driver without failing when nothing is on disk', function () {
    useDriver('database');
    prepareGitRepo();
    loginToCp();
    makeCollection('pages', ['title' => 'Pages', 'route' => '{slug}', 'structure' => true]);

    makeEntry('pages', ['title' => 'DB only'], ['slug' => 'db-only', 'status' => 'published']);
    expect(app(GitManager::class)->queued())->not->toBeEmpty();
    flushGit(); // no file changes → no commit, no exception
    expect(app(GitManager::class)->dashboard()['database_handles'])->toContain('entries');
});

it('batches multiple saves into one commit per request', function () {
    useDriver('file');
    prepareGitRepo();
    loginToCp();
    makeCollection('pages', ['title' => 'Pages', 'route' => '{slug}', 'structure' => true]);

    makeEntry('pages', ['title' => 'One'], ['slug' => 'one', 'status' => 'published']);
    makeEntry('pages', ['title' => 'Two'], ['slug' => 'two', 'status' => 'published']);
    expect(app(GitManager::class)->queued())->toHaveCount(2);

    flushGit();

    $count = (int) gitRun(config('crom.git.path'), ['rev-list', '--count', 'HEAD']);
    // initial + 1 batched commit
    expect($count)->toBe(2)
        ->and(gitRun(config('crom.git.path'), ['log', '-1', '--pretty=%s']))->toContain('One')
        ->and(gitRun(config('crom.git.path'), ['log', '-1', '--pretty=%s']))->toContain('Two');
});

it('stages only tracked paths and refuses secrets', function () {
    useDriver('file');
    $paths = prepareGitRepo();
    loginToCp();

    // Untracked junk outside tracked paths.
    file_put_contents($paths['repo'].'/secret-notes.txt', 'nope');
    File::ensureDirectoryExists($paths['repo'].'/storage');
    file_put_contents($paths['repo'].'/storage/cache.txt', 'cache');

    // Secret under a tracked path.
    file_put_contents($paths['repo'].'/content/.env.local', 'APP_KEY=bad');

    makeCollection('pages', ['title' => 'Pages', 'route' => '{slug}', 'structure' => true]);
    makeEntry('pages', ['title' => 'Safe'], ['slug' => 'safe', 'status' => 'published']);

    $git = app(GitManager::class);
    expect(fn () => $git->commit('should fail'))->toThrow(RuntimeException::class, 'secret');

    // Without the secret, content commits and leaves junk unstaged.
    unlink($paths['repo'].'/content/.env.local');
    $result = $git->commit('Tracked only');
    expect($result['committed'])->toBeTrue();

    $show = gitRun($paths['repo'], ['show', '--name-only', '--pretty=', 'HEAD']);
    expect($show)->toContain('content/')
        ->and($show)->not->toContain('secret-notes.txt')
        ->and($show)->not->toContain('storage/');
});

it('uses a lock so two git operations cannot overlap', function () {
    useDriver('file');
    prepareGitRepo();
    config(['crom.git.lock_timeout' => 1]);
    $lock = app(GitLock::class);
    expect($lock->acquire(1))->toBeTrue();

    try {
        expect(fn () => app(GitManager::class)->commit('blocked'))->toThrow(RuntimeException::class, 'already running');
    } finally {
        $lock->release();
    }
});

it('pushes to a local bare remote after rebase', function () {
    useDriver('file');
    $paths = prepareGitRepo();
    loginToCp();
    makeCollection('pages', ['title' => 'Pages', 'route' => '{slug}', 'structure' => true]);
    makeEntry('pages', ['title' => 'Push me'], ['slug' => 'push-me', 'status' => 'published']);
    flushGit();

    $result = app(GitManager::class)->push();
    expect($result['ok'])->toBeTrue();

    $bareLog = gitRun($paths['bare'], ['log', '-1', '--pretty=%s']);
    expect($bareLog)->toContain('Push me');
});

it('aborts rebase on conflict and leaves the repo clean with a CP warning', function () {
    useDriver('file');
    $paths = prepareGitRepo();
    loginToCp();

    // Diverging histories: remote and local both edit the same file differently.
    $sandbox = dirname($paths['repo']);
    $clone = $sandbox.'/clone';
    gitRun($sandbox, ['clone', $paths['bare'], $clone]);
    gitRun($clone, ['config', 'user.name', 'Other']);
    gitRun($clone, ['config', 'user.email', 'other@example.test']);
    file_put_contents($clone.'/content/sites.yaml', "sites:\n  conflict: true\n");
    gitRun($clone, ['add', 'content/sites.yaml']);
    gitRun($clone, ['commit', '-m', 'remote change']);
    gitRun($clone, ['push', 'origin', 'main']);

    file_put_contents($paths['repo'].'/content/sites.yaml', "sites:\n  local: true\n");
    gitRun($paths['repo'], ['add', 'content/sites.yaml']);
    gitRun($paths['repo'], ['commit', '-m', 'local change']);

    expect(fn () => app(GitManager::class)->push())->toThrow(RuntimeException::class, 'conflict');

    // Repo must not be conflicted or detached.
    expect(is_dir($paths['repo'].'/.git/rebase-merge'))->toBeFalse()
        ->and(is_dir($paths['repo'].'/.git/rebase-apply'))->toBeFalse()
        ->and(gitRun($paths['repo'], ['rev-parse', '--abbrev-ref', 'HEAD']))->toBe('main')
        ->and(gitRun($paths['repo'], ['log', '-1', '--pretty=%s']))->toBe('local change');

    $alert = app(GitLog::class)->latestAlert();
    expect($alert)->not->toBeNull()
        ->and($alert['level'])->toBe('warning')
        ->and($alert['message'])->toContain('rebase');
});

it('pushes content commits to a separate content branch', function () {
    useDriver('file');
    $paths = prepareGitRepo(contentBranch: 'content');
    loginToCp();
    makeCollection('pages', ['title' => 'Pages', 'route' => '{slug}', 'structure' => true]);
    makeEntry('pages', ['title' => 'On content'], ['slug' => 'on-content', 'status' => 'published']);
    flushGit();

    app(GitManager::class)->push();

    $branches = gitRun($paths['bare'], ['branch', '-a']);
    expect($branches)->toContain('content');

    $msg = gitRun($paths['bare'], ['log', 'content', '-1', '--pretty=%s']);
    expect($msg)->toContain('On content');
});

it('disables cleanly without proc_open and shows a CP notice', function () {
    useDriver('file');
    prepareGitRepo();
    app(GitEnvironment::class)->force(false, 'The proc_open PHP function is disabled on this host, so Git commands cannot run.');

    config(['crom.git.enabled' => true]);
    expect(app(GitManager::class)->enabled())->toBeFalse()
        ->and(app(GitManager::class)->unavailableReason())->toContain('proc_open');

    loginToCp();
    $this->get(route('crom.git'))
        ->assertOk()
        ->assertSee('Git is unavailable', false)
        ->assertSee('proc_open', false);
});

it('enforces git.view permission', function () {
    useDriver('file');
    prepareGitRepo();

    $user = User::make()
        ->setName('Editor')
        ->setEmail('editor-git@example.com')
        ->setPassword('secret-password')
        ->setSuper(false)
        ->setPermissions(['cp'])
        ->save();
    test()->actingAs($user, 'crom');

    $this->get(route('crom.git'))->assertForbidden();

    expect(Permissions::base())->toContain('git.view');

    $user->setPermissions(['cp', 'git.view'])->save();
    $this->get(route('crom.git'))->assertOk();
});

it('shows database-driver notice and works with both storage drivers', function (string $driver) {
    useDriver($driver, structure: true);
    prepareGitRepo();
    loginToCp();

    $data = app(GitManager::class)->dashboard();
    if ($driver === 'database') {
        expect($data['database_handles'])->not->toBeEmpty();
        $this->get(route('crom.git'))
            ->assertOk()
            ->assertSee('Database-stored content is not tracked', false);
    } else {
        // File driver may still list nothing if all file — prepareGitRepo keeps file paths.
        expect($data['database_handles'])->toBe([]);
    }
})->with('drivers');

it('supports Commit now Push Pull from the Livewire dashboard', function () {
    useDriver('file');
    $paths = prepareGitRepo();
    loginToCp();
    makeCollection('pages', ['title' => 'Pages', 'route' => '{slug}', 'structure' => true]);
    makeEntry('pages', ['title' => 'Manual'], ['slug' => 'manual', 'status' => 'published']);
    // Clear the auto queue so Commit now is what creates the commit.
    $git = app(GitManager::class);
    // Drain queue without committing by disabling auto and resetting queue via flush after disable… instead commit via UI.
    flushGit();

    file_put_contents($paths['repo'].'/content/settings/email.yaml', "from_address: a@b.c\n");

    Livewire::test('crom-git')
        ->set('message', 'Manual commit from CP')
        ->call('commitNow')
        ->assertHasNoErrors();

    expect(gitRun($paths['repo'], ['log', '-1', '--pretty=%s']))->toBe('Manual commit from CP');

    Livewire::test('crom-git')->call('push')->assertHasNoErrors();
    expect(gitRun($paths['bare'], ['log', '-1', '--pretty=%s']))->toBe('Manual commit from CP');
});

it('applies Advanced Git settings when unlocked', function () {
    useDriver('file', structure: true);
    config(['crom.sites' => null]);
    GlobalSet::make('settings')->setTitle('Settings')->setData(['site_name' => 'Example'])->save();
    GlobalSet::make('seo')->setTitle('SEO')->setData([])->save();
    loginToCp();

    $this->put(route('crom.settings.update', 'advanced'), [
        'static_caching' => '',
        'git' => '1',
        'git_auto_commit' => '1',
        'git_auto_push' => '1',
        'git_remote' => 'origin',
        'git_branch' => 'main',
        'git_content_branch' => 'content',
        'git_message' => '{action} {type} "{title}" by {user}',
        'git_use_cp_user' => '1',
    ])->assertRedirect();

    app(SettingsApplier::class)->apply();

    expect(config('crom.git.enabled'))->toBeTrue()
        ->and(config('crom.git.auto_push'))->toBeTrue()
        ->and(config('crom.git.content_branch'))->toBe('content');
});

it('composes message templates from pending changes', function () {
    $change = new PendingChange('Updated', 'entry', 'Bonjour', 'Ada');
    expect($change->message('{action} {type} "{title}" by {user}'))
        ->toBe('Updated entry "Bonjour" by Ada');

    $git = app(GitManager::class);
    config(['crom.git.message' => '{action} {type} "{title}" by {user}']);
    expect($git->composeMessage([
        new PendingChange('Updated', 'entry', 'A', 'Ada'),
        new PendingChange('Updated', 'entry', 'B', 'Ada'),
    ]))->toContain('A')->toContain('B');
});

it('finds secret patterns under tracked paths', function () {
    $paths = app(GitPaths::class);
    expect($paths->findSecrets(['content/.env', 'content/pages/home.md', 'config/crom.php']))
        ->toBe(['content/.env'])
        ->and($paths->findSecrets(['content/foo.key', 'content/credentials.json']))
        ->toEqualCanonicalizing(['content/foo.key', 'content/credentials.json']);
});
