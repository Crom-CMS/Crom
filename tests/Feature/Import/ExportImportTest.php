<?php

declare(strict_types=1);

use Crom\Backup\BackupManager;
use Crom\Facades\Crom;
use Crom\Import\Zip\ContentExporter;
use Crom\Import\Zip\ContentImporter;
use Crom\Jobs\JobRunner;
use Crom\Jobs\JobState;
use Crom\Support\SafeZip;
use Illuminate\Support\Facades\File;
it('round-trips export zip on both drivers', function (string $driver) {
    useDriver($driver);
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{slug}', 'structured' => true]);
    makeEntry('pages', ['title' => 'Home'], ['slug' => 'home', 'status' => 'published']);

    $runner = app(JobRunner::class);
    $export = $runner->start(ContentExporter::TYPE, []);
    $export = $runner->runToCompletion($export->id, 10.0);
    expect($export->status)->toBe(JobState::STATUS_COMPLETED)
        ->and(is_file($export->summary['zip'] ?? ''))->toBeTrue();

    // Mutate then restore from zip.
    $entry = Crom::entries('pages')->where('slug', 'home')->first();
    $entry->set('title', 'Changed')->save();
    expect(Crom::entries('pages')->where('slug', 'home')->first()?->get('title'))->toBe('Changed');

    $import = $runner->start(ContentImporter::TYPE, ['zip' => $export->summary['zip']]);
    $import = $runner->runToCompletion($import->id, 10.0);
    expect($import->status)->toBe(JobState::STATUS_COMPLETED);

    Crom::flushRepositories();
    expect(Crom::entries('pages')->where('slug', 'home')->first()?->get('title'))->toBe('Home');
})->with('drivers');

it('rejects zip-slip paths on extract', function () {
    $dir = sys_get_temp_dir().'/crom-zipslip-'.uniqid();
    File::ensureDirectoryExists($dir);
    $zipPath = $dir.'/evil.zip';
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::CREATE);
    $zip->addFromString('../evil.txt', 'nope');
    $zip->close();

    $dest = $dir.'/out';
    expect(fn () => SafeZip::extract($zipPath, $dest))->toThrow(RuntimeException::class);
    expect(is_file(dirname($dest).'/evil.txt'))->toBeFalse();
});

it('creates prunes and restores backups', function () {
    useDriver('file');
    makeCollection('pages', ['title' => 'Pages', 'route' => '/{slug}', 'structured' => true]);
    makeEntry('pages', ['title' => 'Home'], ['slug' => 'home', 'status' => 'published']);

    config(['crom.backups.retention' => 2, 'crom.backups.include_assets' => false]);
    $manager = app(BackupManager::class);

    $one = $manager->create('one');
    expect(is_file($one))->toBeTrue();
    $two = $manager->create('two');
    $manager->create('three');

    expect(count($manager->list()))->toBe(2)
        ->and(is_file($two))->toBeTrue();

    Crom::entries('pages')->where('slug', 'home')->first()?->set('title', 'Changed')->save();
    $manager->restore(basename($two), safetyBackup: false);
    Crom::flushRepositories();
    expect(Crom::entries('pages')->where('slug', 'home')->first()?->get('title'))->toBe('Home');
});

it('enforces backups and health permissions', function () {
    useDriver('file');
    $user = \Crom\Content\User::make()
        ->setName('Ops')
        ->setEmail('ops@example.com')
        ->setPassword('secret-password')
        ->setSuper(false)
        ->setPermissions(['cp'])
        ->save();
    test()->actingAs($user, 'crom');
    $this->get(route('crom.backups.index'))->assertForbidden();
    $this->get(route('crom.health'))->assertForbidden();
    $user->setPermissions(['cp', 'backups', 'health.view'])->save();
    $this->get(route('crom.backups.index'))->assertOk();
    $this->get(route('crom.health'))->assertOk()->assertSee('PASS', false);
});
