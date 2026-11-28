<?php

declare(strict_types=1);

use Crom\Contracts\AssetRepository;
use Crom\Support\Files;
use Crom\Support\InvalidPathException;
use Crom\Support\UploadGuard;
use Illuminate\Http\UploadedFile;

it('rejects executable uploads through the asset repository', function () {
    useDriver('file');
    $file = UploadedFile::fake()->create('shell.php', 10, 'application/x-php');

    expect(fn () => app(AssetRepository::class)->upload($file))
        ->toThrow(InvalidPathException::class);
});

it('rejects forbidden extensions even when faked as images', function () {
    expect(fn () => UploadGuard::assertAllowed(
        UploadedFile::fake()->create('x.phtml', 5, 'text/plain'),
        ['phtml', 'jpg'],
    ))->toThrow(InvalidPathException::class);
});

it('sanitizes svg script tags', function () {
    $dirty = '<svg xmlns="http://www.w3.org/2000/svg" onclick="alert(1)"><script>alert(1)</script><circle r="1"/></svg>';
    $clean = UploadGuard::sanitizeSvg($dirty);
    expect($clean)->not->toContain('<script')
        ->and($clean)->not->toContain('onclick=')
        ->and($clean)->toContain('<circle');
});

it('rejects path traversal in safeRelative and safeHandle', function () {
    expect(fn () => Files::safeRelative('foo/../../etc/passwd'))->toThrow(InvalidPathException::class)
        ->and(fn () => Files::safeHandle('../evil'))->toThrow(InvalidPathException::class)
        ->and(Files::safeRelative('blog/photo.jpg'))->toBe('blog/photo.jpg');
});
