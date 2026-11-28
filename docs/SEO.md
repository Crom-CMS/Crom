# SEO

Meta tags, sitemaps, social images and the SEO health dashboard.

## Meta tags

`SeoTags` (Blade `@cromSeo` / `<x-crom::seo />` / `{{ crom:seo }}`) resolves title, description, canonical, robots, Open Graph, Twitter and JSON-LD from the entry SEO tab and the `seo` global.

### Social images (OG)

When enabled (`og_enabled` on the seo global), Crom can generate 1200×630 PNGs with GD:

- URL: `/!/crom/og/{site}/{entry-id}.png` (also `…/term/{taxonomy}/{slug}.png` and `…/resource/{handle}/{id}.png`)
- Cached under `storage/crom/og` (config: `crom.seo.og_cache_path`)
- Regenerated when the entry (or template settings) change
- Fallback order for `og:image` / `twitter:image` (configurable): `seo_image`, `featured`, `generated`, `default`

Templates: Settings → SEO → Social images (background colour/image, logo, title size/colour, padding, per-collection overrides). Font: Inter (OFL) in `packages/crom/resources/fonts/inter/`.

## SEO health

CP **Tools → SEO** (permission `seo.health.view`). Chunked, resumable scan of published indexable content per site (entries, terms with routes, custom resources with routes).

Checks: titles & descriptions (missing / short / long / duplicate), H1s in rendered HTML, images without alt, broken internal links, redirect chains/loops, orphan pages, noindex audit, missing translations, oversized images.

- On demand in the CP (progress bar) or `php artisan crom:seo:scan`
- Nightly via the scheduler when cron runs `schedule:run`
- Results: `storage/crom/seo-report.json`, score per site, ignore list, links to editors

Rendering for checks does not write the static cache, the 404 log, or analytics/consent scripts.
