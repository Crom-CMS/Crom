<?php

declare(strict_types=1);

use Crom\Doctor\CheckResult;
use Crom\Doctor\Doctor;

it('runs doctor checks and supports json exit codes', function () {
    config(['app.debug' => false, 'cors.paths' => ['api/*']]);
    $report = app(Doctor::class)->report();
    expect($report)->toHaveKeys(['ok', 'failed', 'warned', 'checks'])
        ->and($report['checks'])->not->toBeEmpty();

    $ids = collect($report['checks'])->pluck('id')->all();
    expect($ids)->toContain('php_version')
        ->and($ids)->toContain('cors_paths')
        ->and($ids)->toContain('php_limits')
        ->and($ids)->toContain('env_public');

    $cors = collect($report['checks'])->firstWhere('id', 'cors_paths');
    expect($cors['status'])->toBe(CheckResult::WARN);

    $this->artisan('crom:doctor', ['--json' => true])
        ->assertExitCode($report['ok'] ? 0 : 1);
});

it('fails doctor when app debug is on in production', function () {
    app()->detectEnvironment(fn () => 'production');
    config(['app.debug' => true]);
    $report = app(Doctor::class)->report();
    $debug = collect($report['checks'])->firstWhere('id', 'app_debug');
    expect($debug['status'])->toBe(CheckResult::FAIL)
        ->and($report['ok'])->toBeFalse();

    $this->artisan('crom:doctor')->assertFailed();
});
