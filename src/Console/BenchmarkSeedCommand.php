<?php

declare(strict_types=1);

namespace Crom\Console;

use Crom\Content\Collection;
use Crom\Content\Entry;
use Crom\Content\Taxonomy;
use Crom\Content\Term;
use Crom\Facades\Crom;
use Crom\Sites\Sites;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class BenchmarkSeedCommand extends Command
{
    protected $signature = 'crom:benchmark:seed
        {--entries=10000 : Number of blog entries to create}
        {--collection=bench : Collection handle}
        {--chunk=200 : Entries per progress update}';

    protected $description = 'Seed a large content set for performance benchmarks';

    public function handle(): int
    {
        $count = max(1, (int) $this->option('entries'));
        $handle = (string) $this->option('collection');
        $chunk = max(1, (int) $this->option('chunk'));

        if (! Crom::collection($handle)) {
            Collection::make($handle, [
                'title' => Str::headline($handle),
                'route' => '/'.$handle.'/{slug}',
                'dated' => true,
                'template' => 'default',
            ])->save();
        }

        if (! Crom::taxonomy('tags')) {
            Taxonomy::make('tags', ['title' => 'Tags', 'collections' => [$handle]])->save();
        }
        foreach (['alpha', 'beta', 'gamma'] as $tag) {
            if (! Crom::term('tags', $tag)) {
                Term::make('tags', $tag, ['title' => Str::headline($tag)])->save();
            }
        }

        $site = app(Sites::class)->current()->handle();
        $this->line('Seeding into site ['.$site.'].');

        $bar = $this->output->createProgressBar($count);
        $bar->start();

        for ($i = 1; $i <= $count; $i++) {
            $slug = 'bench-'.$i;
            $existing = Crom::entries($handle)->where('slug', $slug)->first();
            if (! $existing) {
                Entry::make($handle)
                    ->setSite($site)
                    ->setSlug($slug)
                    ->setStatus('published')
                    ->setDate(now()->subMinutes($count - $i))
                    ->setData([
                        'title' => 'Benchmark entry '.$i,
                        'content' => 'Body for benchmark entry '.$i.'. '.str_repeat('lorem ', 20),
                        'tags' => ['alpha', 'beta', 'gamma'][$i % 3],
                    ])
                    ->save();
            }
            if ($i % $chunk === 0) {
                $bar->advance($chunk);
            }
        }
        $bar->finish();
        $this->newLine();
        $this->info("Seeded {$count} entries in [{$handle}].");

        return self::SUCCESS;
    }
}
