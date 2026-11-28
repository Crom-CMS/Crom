# Multi-site & multilingual

Crom sites are configured in Settings → Sites or locked via `config/crom.php` `sites` array.

## Concepts

- Each site has a `handle`, `name`, `locale`, `lang`, `url`, and direction.
- Entries and terms can be localised: `site` + optional `origin` (id of the source-language entry).
- File layout uses site folders when enabled: `content/collections/{collection}/{site}/…`.
- Convert an existing single-site install with `php artisan crom:multisite` (or the Settings UI). Dry-run first.

## Front end

- Language switcher and `hreflang` tags use the Sites manager and entry origins.
- Sitemaps are site-aware; per-site URLs follow each site’s `url` / path prefix.
- Permissions: `sites` and `sites.{handle}.access`.

## APIs & search

REST, GraphQL, search indexes, static cache invalidation, SEO health, and imports are site-aware. Pass `site` where the API documents it, or rely on the current request site.
