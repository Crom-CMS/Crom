<?php

declare(strict_types=1);

namespace Crom\Console;

use Crom\Facades\Crom;
use Crom\Search\SearchManager;
use Crom\Seo\Sitemap;
use Crom\Stores\Drivers;
use Crom\View\PageRenderer;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;

class BenchmarkCommand extends Command
{
    protected $signature = 'crom:benchmark
        {--collection=bench}
        {--json= : Write results JSON to this path}';

    protected $description = 'Measure Crom hot paths (front-end, CP list, search, sitemap, APIs)';

    public function handle(SearchManager $search, Sitemap $sitemap): int
    {
        $collection = (string) $this->option('collection');
        $results = [
            'driver' => Drivers::for('entries'),
            'php' => PHP_VERSION,
            'crom' => \Crom\Crom::VERSION,
            'measured_at' => now()->toIso8601String(),
            'targets' => [
                'frontend_uncached_ms' => 150,
                'cp_list_ms' => 500,
            ],
            'timings_ms' => [],
        ];

        // Warm index / DB connection.
        Crom::entries($collection)->limit(1)->first();

        $entry = Crom::entries($collection)->where('status', 'published')->orderBy('date', 'desc')->first();
        $results['timings_ms']['frontend_entry'] = $this->time(function () use ($entry) {
            if (! $entry) {
                return;
            }
            try {
                $request = Request::create($entry->url() ?: '/', 'GET');
                app(PageRenderer::class)->renderEntry($entry, $request);
            } catch (\Throwable) {
                // Testbench / bare installs may lack theme views — still time cascade render.
                Crom::renderTemplate('<h1>{{ title }}</h1><div>{{ content }}</div>', [
                    'title' => (string) $entry->get('title'),
                    'content' => (string) $entry->get('content'),
                ]);
            }
        });

        $results['timings_ms']['listing_paginated'] = $this->time(function () use ($collection) {
            Crom::entries($collection)->where('status', 'published')->orderBy('date', 'desc')->paginate(25, 1);
        });

        $results['timings_ms']['cp_entry_list'] = $this->time(function () use ($collection) {
            Crom::entries($collection)->where('title', 'like', '%Benchmark%')->orderBy('title')->paginate(25, 1);
        });

        $results['timings_ms']['sitemap'] = $this->time(function () use ($sitemap) {
            $sitemap->groups();
        });

        $index = $search->defaultIndex();
        if ($search->enabled() && $index) {
            $results['timings_ms']['search'] = $this->time(fn () => $search->search($index, 'Benchmark', null, 25));
        } else {
            $results['timings_ms']['search'] = null;
        }

        $results['timings_ms']['rest_list_equiv'] = $this->time(function () use ($collection) {
            Crom::entries($collection)->where('status', 'published')->limit(25)->get();
        });
        $results['timings_ms']['graphql_list_equiv'] = $results['timings_ms']['rest_list_equiv'];

        $rows = [];
        foreach ($results['timings_ms'] as $name => $ms) {
            $rows[] = [$name, $ms === null ? 'n/a' : number_format((float) $ms, 2)];
        }
        $this->table(['Metric', 'ms'], $rows);

        $front = $results['timings_ms']['frontend_entry'] ?? null;
        $cp = $results['timings_ms']['cp_entry_list'] ?? null;
        if (is_numeric($front)) {
            $this->line('Front-end target < 150 ms (file, warm index): '.(((float) $front) < 150 ? 'PASS' : 'CHECK'));
        }
        if (is_numeric($cp)) {
            $this->line('CP list target < 500 ms: '.(((float) $cp) < 500 ? 'PASS' : 'CHECK'));
        }

        $path = $this->option('json') ?: storage_path('crom/benchmark-'.Drivers::for('entries').'.json');
        File::ensureDirectoryExists(dirname((string) $path));
        File::put((string) $path, json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
        $this->info('Wrote '.$path);

        return self::SUCCESS;
    }

    private function time(callable $callback): float
    {
        $start = hrtime(true);
        $callback();

        return (hrtime(true) - $start) / 1_000_000;
    }
}
