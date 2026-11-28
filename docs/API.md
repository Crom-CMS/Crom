# Crom REST API

Disabled by default. Set `CROM_API=true` (or `crom.api.enabled`) and create a token in the CP under **Users → API tokens**.

- Route prefix: `crom.api.route` (default `api/crom`)
- OpenAPI: `GET /{prefix}/openapi.json`
- Auth: `Authorization: Bearer crom_…` (or `?api_token=`)
- Writes: also set `crom.api.write` / `CROM_API_WRITE=true` and give the token `write` (or `entries:write` / `terms:write` / `forms:write`)

## Resources

| Method | Path | Notes |
|--------|------|--------|
| GET | `/collections` | Collection list |
| GET | `/collections/{c}/entries` | Published by default; `?drafts=1` with a token |
| GET | `/collections/{c}/entries/{id}` | |
| GET | `/collections/{c}/tree` | Structured collections |
| POST / PATCH / DELETE | `/collections/{c}/entries[/{id}]` | Write |
| GET | `/taxonomies/{t}/terms[/{slug}]` | |
| POST / PATCH / DELETE | `/taxonomies/{t}/terms[/{slug}]` | Write |
| GET | `/globals[/{handle}]` | |
| GET | `/navigation/{handle}/tree` | Resolved published links |
| GET | `/assets[/{id}]` | `id` = path (URL-encoded) |
| GET | `/sites` | |
| GET | `/search/{index}?q=` | |
| GET | `/forms/{handle}` | Definition |
| POST | `/forms/{handle}/submissions` | Write |
| GET | `/resources/{resource}` | Custom Eloquent resources (M30) |
| POST / PATCH / DELETE | `/resources/{resource}[/{id}]` | Write (blocked when `read_only`) |

Per-resource toggles: `crom.api.resources.*` (including `resources` for custom resources). Public (no token) read: `crom.api.public.*` (all false by default). Drafts are never returned on public reads.

## Query parameters

- `filter[field]=value` or `filter[field:op]=value` — ops: `is`, `not`, `gt`, `gte`, `lt`, `lte`, `contains`, `in`, `exists`
- `sort=-date,title`
- `limit`, `page`
- `fields=title,url`
- `site=fr` (or `*` for entries)
- `include=author` — expand relation fields; otherwise relations return `{ id, api_url }`

## Response shape

```json
{
  "data": { },
  "meta": { "pagination": { "current_page": 1, "per_page": 25, "total": 10, "last_page": 1 } },
  "links": { "first": "…", "last": "…", "prev": null, "next": null }
}
```

Fieldtypes may implement `toApi($value)`. Defaults: markdown → `{ html, raw }`, dates → ISO 8601, assets → `{ url, alt, size, transforms… }`.

## Examples

```bash
# List published blog posts
curl -H "Authorization: Bearer $TOKEN" \
  "https://example.com/api/crom/collections/blog/entries?sort=-date&limit=10"

# Filter
curl -H "Authorization: Bearer $TOKEN" \
  "https://example.com/api/crom/collections/blog/entries?filter[title:contains]=Laravel"

# Create an entry
curl -X POST -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"title":"Hello","slug":"hello","status":"published","date":"2024-06-01","content":"Hi"}' \
  "https://example.com/api/crom/collections/blog/entries"
```

## Caching, throttle, CORS

- `crom.api.cache` — response TTL (seconds); `ETag` / `If-None-Match`; cache version bumped on entry/term/global/asset/menu save or delete
- `crom.api.throttle` — requests per minute per token (or IP)
- `crom.api.cors` — when enabled, Crom’s CORS middleware is prepended before Laravel’s `HandleCors`, so it wins for the API prefix (including OPTIONS) even if `config/cors.php` has `paths: ['api/*']` and `allowed_origins: ['*']`

Tokens are stored hashed (`storage/crom/api-tokens` or `crom_api_tokens`). The plain token is shown once in the CP.
