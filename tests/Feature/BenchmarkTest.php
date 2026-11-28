<?php

declare(strict_types=1);

use Crom\Facades\Crom;

it('seeds and benchmarks a modest entry set', function () {
    useDriver('file');
    writeView('default.crom.html', '<h1>{{ title }}</h1><div>{{ content | raw }}</div>');
    writeView('layout.crom.html', '{{ template_content | raw }}');

    $this->artisan('crom:benchmark:seed', ['--entries' => 50, '--collection' => 'bench'])
        ->assertSuccessful();

    expect(Crom::entries('bench')->count())->toBe(50);

    $json = sys_get_temp_dir().'/crom-bench-'.uniqid().'.json';
    $this->artisan('crom:benchmark', ['--collection' => 'bench', '--json' => $json])
        ->assertSuccessful();

    expect(is_file($json))->toBeTrue();
    $data = json_decode((string) file_get_contents($json), true);
    expect($data['timings_ms']['cp_entry_list'] ?? null)->toBeNumeric()
        ->and($data['timings_ms']['frontend_entry'] ?? null)->toBeNumeric()
        ->and($data['timings_ms']['frontend_entry'])->toBeGreaterThan(0);
});
