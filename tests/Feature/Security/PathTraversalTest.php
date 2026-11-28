<?php

declare(strict_types=1);

use Crom\Contracts\AssetRepository;
use Crom\Support\SafeZip;
use Illuminate\Support\Facades\File;

it('returns null for traversal asset paths', function () {
    useDriver('file');
    $assets = app(AssetRepository::class);
    expect($assets->find('../secrets.txt'))->toBeNull()
        ->and($assets->find('..\\secrets.txt'))->toBeNull();
});

it('rejects zip-slip entries', function () {
    expect(SafeZip::isSafeEntryName('../evil.txt'))->toBeFalse()
        ->and(SafeZip::isSafeEntryName('/abs.txt'))->toBeFalse()
        ->and(SafeZip::isSafeEntryName('ok/file.txt'))->toBeTrue();
});

it('blocks zip-slip on extract', function () {
    $dir = sys_get_temp_dir().'/crom-m35-zip-'.uniqid();
    File::ensureDirectoryExists($dir);
    $zipPath = $dir.'/evil.zip';
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::CREATE);
    $zip->addFromString('../../evil.txt', 'nope');
    $zip->close();

    expect(fn () => SafeZip::extract($zipPath, $dir.'/out'))->toThrow(RuntimeException::class);
});
