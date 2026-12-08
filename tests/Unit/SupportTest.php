<?php

declare(strict_types=1);

use Crom\Support\Files;
use Crom\Support\FrontMatter;
use Crom\Support\InvalidPathException;
use Crom\Support\Yaml;

it('parses and composes front matter', function () {
    $doc = FrontMatter::compose(['title' => 'Hello', 'tags' => ['a', 'b']], "Body **text**\n");

    [$data, $body] = FrontMatter::parse($doc);

    expect($data)->toBe(['title' => 'Hello', 'tags' => ['a', 'b']])
        ->and($body)->toBe("Body **text**\n");
});

it('keeps the closing delimiter off a trailing multi-line value', function () {
    $doc = FrontMatter::compose(['title' => 'Hello', 'description' => "Line one\n\nLine two"], '');

    expect(FrontMatter::parse($doc)[0]['description'])->toBe("Line one\n\nLine two");
});

it('handles documents without front matter', function () {
    expect(FrontMatter::parse('Just text'))->toBe([[], 'Just text']);
});

it('keeps yaml dates as strings', function () {
    expect(Yaml::parse("date: 2026-11-24\nat: 2026-11-24 14:30:00"))
        ->toBe(['date' => '2026-11-24', 'at' => '2026-11-24 14:30']);
});

it('rejects path traversal', function (string $path) {
    Files::safeRelative($path);
})->with(['../secret', 'a/../../b', "a\0b"])->throws(InvalidPathException::class);

it('normalises safe relative paths', function () {
    expect(Files::safeRelative('/blog//images/./a.jpg'))->toBe('blog/images/a.jpg');
});

it('writes files atomically', function () {
    $path = sys_get_temp_dir().'/crom-atomic-'.uniqid().'/file.txt';
    Files::atomicWrite($path, 'one');
    Files::atomicWrite($path, 'two');

    expect(file_get_contents($path))->toBe('two')
        ->and(glob(dirname($path).'/.crom*'))->toBe([]);

    Files::delete($path);
    rmdir(dirname($path));
});
