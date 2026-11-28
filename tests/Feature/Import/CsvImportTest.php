<?php

declare(strict_types=1);

use Crom\Facades\Crom;
use Crom\Import\Csv\CsvImporter;
use Crom\Jobs\JobRunner;
use Crom\Jobs\JobState;
use Crom\Support\CsvSafe;
use Illuminate\Support\Facades\File;

it('neutralizes csv formula injection', function () {
    expect(CsvSafe::cell('=1+1'))->toBe("'=1+1")
        ->and(CsvSafe::cell('+cmd'))->toBe("'+cmd")
        ->and(CsvSafe::cell('-2'))->toBe("'-2")
        ->and(CsvSafe::cell('@sum'))->toBe("'@sum")
        ->and(CsvSafe::cell('hello'))->toBe('hello');
});

it('imports csv with mapping create update dry-run and errors', function (string $driver) {
    useDriver($driver);
    makeCollection('blog', ['title' => 'Blog', 'route' => '/blog/{slug}', 'dated' => true]);

    $csv = sys_get_temp_dir().'/crom-csv-'.uniqid().'.csv';
    File::put($csv, "title,slug,status\nHello,hello,published\n=CMD,evil,published\n");

    $runner = app(JobRunner::class);

    $dry = $runner->start(CsvImporter::TYPE, [
        'path' => $csv,
        'target' => 'collection',
        'handle' => 'blog',
        'mode' => 'create',
        'match_on' => 'slug',
        'mapping' => ['title' => 'title', 'slug' => 'slug', 'status' => 'status'],
        'dry_run' => true,
    ]);
    $dry = $runner->runToCompletion($dry->id, 5.0);
    expect($dry->status)->toBe(JobState::STATUS_COMPLETED)
        ->and(Crom::entries('blog')->count())->toBe(0)
        ->and($dry->summary['preview'][0]['title'] ?? null)->toBe('Hello')
        ->and($dry->summary['preview'][1]['title'] ?? null)->toBe("'=CMD");

    $create = $runner->start(CsvImporter::TYPE, [
        'path' => $csv,
        'target' => 'collection',
        'handle' => 'blog',
        'mode' => 'create',
        'match_on' => 'slug',
        'mapping' => ['title' => 'title', 'slug' => 'slug', 'status' => 'status'],
        'dry_run' => false,
    ]);
    $create = $runner->runToCompletion($create->id, 5.0);
    expect($create->status)->toBe(JobState::STATUS_COMPLETED)
        ->and(Crom::entries('blog')->where('slug', 'hello')->first()?->get('title'))->toBe('Hello');

    File::put($csv, "title,slug,status\nHello updated,hello,published\nMissing,missing-nope,published\n");
    $update = $runner->start(CsvImporter::TYPE, [
        'path' => $csv,
        'target' => 'collection',
        'handle' => 'blog',
        'mode' => 'update',
        'match_on' => 'slug',
        'mapping' => ['title' => 'title', 'slug' => 'slug', 'status' => 'status'],
        'dry_run' => false,
    ]);
    $update = $runner->runToCompletion($update->id, 5.0);
    expect(Crom::entries('blog')->where('slug', 'hello')->first()?->get('title'))->toBe('Hello updated')
        ->and($update->errors)->not->toBeEmpty();
})->with('drivers');
