<?php

declare(strict_types=1);

namespace Crom\Http;

use Crom\Contracts\GlobalRepository;
use Crom\Seo\Sitemap;
use Illuminate\Http\Response;

/**
 * Serves sitemap.xml, the per-collection sitemap pages and robots.txt.
 */
class SeoController
{
    public function sitemap(Sitemap $sitemap): Response
    {
        return $this->xml($sitemap->index());
    }

    public function sitemapPage(Sitemap $sitemap, string $collection, string $page): Response
    {
        $xml = ctype_digit($page) ? $sitemap->page($collection, (int) $page) : null;

        abort_if($xml === null, 404);

        return $this->xml($xml);
    }

    public function robots(GlobalRepository $globals): Response
    {
        $seo = $globals->find('seo');
        $custom = trim((string) $seo?->get('robots'));

        $body = match (true) {
            (bool) $seo?->get('noindex_site') => "User-agent: *\nDisallow: /\n",
            $custom !== '' => str_replace("\r\n", "\n", $custom)."\n",
            default => "User-agent: *\nDisallow:\n\nSitemap: ".rtrim((string) (config('crom.site.url') ?: url('/')), '/')."/sitemap.xml\n",
        };

        return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    private function xml(string $xml): Response
    {
        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
