<?php

declare(strict_types=1);

namespace Crom\Console;

use Crom\Content\Entry;
use Crom\Content\Term;
use Crom\Seo\Sitemap;
use Crom\Sites\Sites;
use Crom\StaticCaching\StaticCache;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Warm the static cache by rendering sitemap URLs internally (no HTTP).
 * Chunked for shared-hosting time limits.
 */
class StaticWarmCommand extends Command
{
    protected $signature = 'crom:static:warm
                            {--chunk= : Pages per run (default crom.static_caching.warm.chunk)}
                            {--offset=0 : Skip this many URLs}
                            {--site= : Only warm one site handle}';

    protected $description = 'Warm the Crom static page cache from sitemap URLs';

    public function handle(StaticCache $cache, Sitemap $sitemap, Sites $sites): int
    {
        if (! $cache->enabled()) {
            $this->warn('Static caching is disabled (crom.static_caching.strategy is null).');

            return self::SUCCESS;
        }

        Auth::guard('crom')->logout();

        $urls = $this->collectUrls($sitemap, $sites, $this->option('site'));
        $chunk = max(1, (int) ($this->option('chunk') ?: config('crom.static_caching.warm.chunk', 25)));
        $offset = max(0, (int) $this->option('offset'));
        $slice = array_slice($urls, $offset, $chunk);

        if ($slice === []) {
            $this->info('Nothing to warm (offset beyond URL list).');

            return self::SUCCESS;
        }

        $warmed = 0;
        $failed = 0;

        foreach ($slice as $url) {
            try {
                $request = Request::create($url, 'GET');
                $request->headers->set('HOST', parse_url((string) (config('app.url') ?: 'http://localhost'), PHP_URL_HOST) ?: 'localhost');
                $kernel = app()->make(\Illuminate\Contracts\Http\Kernel::class);
                $response = $kernel->handle($request);
                if ($response->getStatusCode() === 200) {
                    $warmed++;
                } else {
                    $failed++;
                }
                $kernel->terminate($request, $response);
            } catch (\Throwable $e) {
                $failed++;
                $this->warn("Failed {$url}: ".$e->getMessage());
            }
        }

        $next = $offset + count($slice);
        $total = count($urls);
        $this->info("Warmed {$warmed} page(s)".($failed ? ", {$failed} failed" : '')." (offset {$offset}, next offset {$next} of {$total}).");

        if ($next < $total) {
            $this->line('Continue with: php artisan crom:static:warm --offset='.$next.($this->option('chunk') ? ' --chunk='.$chunk : ''));
        }

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function collectUrls(Sitemap $sitemap, Sites $sites, mixed $siteFilter): array
    {
        $urls = [];
        $filter = is_string($siteFilter) && $siteFilter !== '' ? $siteFilter : null;

        foreach ($sitemap->groups() as $items) {
            foreach ($items as $item) {
                if ($item instanceof Entry) {
                    if ($filter !== null && $item->site() !== $filter) {
                        continue;
                    }
                    if ($url = $item->url()) {
                        $urls[] = $url;
                    }
                } elseif ($item instanceof Term) {
                    if ($url = $item->url()) {
                        $urls[] = $url;
                    }
                }
            }
        }

        // Ensure home is included per site.
        if ($sites->enabled()) {
            foreach ($sites->all() as $site) {
                if ($filter !== null && $site->handle() !== $filter) {
                    continue;
                }
                $home = $site->pathPrefix() === '' ? '/' : $site->pathPrefix().'/';
                $urls[] = $home;
            }
        } else {
            $urls[] = '/';
        }

        return array_values(array_unique($urls));
    }
}
