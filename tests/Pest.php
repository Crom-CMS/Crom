<?php

declare(strict_types=1);

use Crom\Content\Collection;
use Crom\Content\Entry;
use Crom\Content\User;
use Crom\Facades\Crom;
use Crom\Tests\TestCase;
use Illuminate\Support\Facades\File;

uses(TestCase::class)->in('Feature', 'Unit');

dataset('drivers', ['file', 'database']);

/**
 * Switch every repository to the given storage driver.
 */
/**
 * Switch entry/term/user/submission storage. Structure repos (collections, …)
 * stay on the file driver unless a test opts in — most fixtures seed YAML defs.
 * When $structure is false, those keys are forced to "file" so they don't follow
 * crom.storage.default when it is flipped to "database".
 */
function useDriver(string $driver, bool $structure = false): void
{
    $structureDriver = $structure ? $driver : 'file';

    config([
        'crom.storage.default' => $driver,
        'crom.storage.entries' => $driver,
        'crom.storage.terms' => $driver,
        'crom.storage.users' => $driver,
        'crom.storage.submissions' => $driver,
        'crom.storage.collections' => $structureDriver,
        'crom.storage.globals' => $structureDriver,
        'crom.storage.taxonomies' => $structureDriver,
        'crom.storage.navigation' => $structureDriver,
        'crom.storage.assets' => $structureDriver,
        'crom.storage.revisions' => $driver,
        'crom.storage.api_tokens' => $driver,
        'crom.storage.settings' => $structureDriver,
    ]);

    if ($driver === 'database') {
        $connection = config('database.default');
        if (in_array(config("database.connections.{$connection}.driver"), ['mysql', 'mariadb'], true)) {
            test()->artisan('migrate:fresh', ['--force' => true])->run();
        } else {
            test()->artisan('migrate')->run();
        }
    }

    Crom::flushRepositories();
}

function makeCollection(string $handle, array $config = []): Collection
{
    return Collection::make($handle, $config)->save();
}

function makeEntry(string $collection, array $data = [], array $attributes = []): Entry
{
    $entry = Entry::make($collection)->setData($data);

    foreach ($attributes as $key => $value) {
        $entry->{'set'.ucfirst($key)}($value);
    }

    return $entry->save();
}

function makeUser(string $email = 'admin@example.com', string $password = 'secret-password', bool $super = true): User
{
    return User::make()->setName('Ada Admin')->setEmail($email)->setPassword($password)->setSuper($super)->save();
}

function loginToCp(?User $user = null): User
{
    $user ??= makeUser();
    test()->actingAs($user, 'crom');

    return $user;
}

/**
 * Write a front-end view into the sandboxed view path, e.g. writeView('default.blade.php', '...').
 */
function writeView(string $file, string $contents): void
{
    $path = config('view.paths')[0].'/'.$file;
    File::ensureDirectoryExists(dirname($path));
    file_put_contents($path, $contents);
}

/**
 * Render a Crom template string.
 */
function tpl(string $source, array $data = []): string
{
    return Crom::renderTemplate($source, $data);
}

function contentPath(string $path = ''): string
{
    return rtrim(config('crom.paths.content').'/'.$path, '/');
}
