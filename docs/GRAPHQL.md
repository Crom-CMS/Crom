# Crom GraphQL API

Disabled by default. Set `CROM_GRAPHQL=true` (or `crom.graphql.enabled`) and use the same API tokens as the REST API (**Users → API tokens**).

- Endpoint: `crom.graphql.route` (default `/graphql`) — `POST` (or `GET` with `query=`)
- Auth: `Authorization: Bearer crom_…` (or `?api_token=`)
- Abilities, public-read map, throttle and CORS: **reused from `crom.api.*`**
- Mutations: also set `crom.graphql.write` / `CROM_GRAPHQL_WRITE=true` and give the token `write` (or `entries:write` / `forms:write`)
- CP explorer: **Tools → GraphiQL** (bundled, behind CP auth; only when GraphQL is enabled)

## Queries

| Field | Args | Notes |
|-------|------|--------|
| `entries` | `collection`, `filter`, `sort`, `limit`, `page`, `site` | Published only (drafts never returned) |
| `entry` | `id` **or** `uri`, `site` | |
| `terms` | `taxonomy`, `filter`, `sort`, `limit`, `page`, `site` | |
| `term` | `taxonomy`, `slug`, `site` | |
| `globalSet` | `handle`, `site` | `GlobalSetInterface` — use `... on GlobalSet_Settings { … }` for typed fields; `values` JSON always available |
| `globalSets` | `site` | |
| `nav` | `handle`, `site` | Resolved published tree |
| `assets` | `folder` | |
| `asset` | `id` (path) | `url(width, height, fit, format)` |
| `sites` | | |
| `search` | `query`, `index`, `limit`, `page`, `site` | |
| `resources` | `resource`, `filter`, `sort`, `limit`, `page` | Custom Eloquent resources (`ResourceInterface` / `Resource_{Handle}`) |
| `resource` | `resource`, `id` | Single custom resource record |

Filters use the same operators as REST (`is`, `not`, `gt`, `gte`, `lt`, `lte`, `contains`, `in`, `exists`). Pass them as a `JSON` variable — keys like `title:contains` are not valid bare GraphQL names.

## Mutations (opt-in)

| Field | Args |
|-------|------|
| `createEntry` | `collection`, `data`, `status`, `site`, `blueprint` |
| `updateEntry` | `collection`, `id`, `data`, `status`, `site` |
| `deleteEntry` | `collection`, `id` |
| `submitForm` | `handle`, `data` |

Blueprint validation, token abilities, revisions and events match REST writes.

## Security

| Setting | Default |
|---------|---------|
| `crom.graphql.max_depth` | `15` (`0` = off) |
| `crom.graphql.max_complexity` | `250` (`0` = off) |
| `crom.graphql.introspection` | off in `production`, on otherwise |

Schema is rebuilt when blueprints or fieldsets change. It is memoized per request and per PHP worker (process static). Cold builds with dozens of nested blueprints stay under ~20 ms on typical hardware — see `docs/DECISIONS.md`. Response cache (when `crom.api.cache` > 0) is invalidated on the same content events as REST (entries, terms, globals, assets, navigation).

## Example queries

```graphql
# List posts
query {
  entries(collection: "blog", sort: "-date", limit: 10) {
    data {
      id
      slug
      title
      url
      ... on Entry_Blog_Post {
        content { html raw }
        excerpt
      }
    }
    pagination { total current_page last_page }
  }
}
```

```graphql
# Filter (use a variable — colon keys are JSON)
query ($filter: JSON) {
  entries(collection: "pages", filter: $filter) {
    data { slug title }
  }
}
# variables: { "filter": { "title:contains": "About" } }
```

```graphql
# Single entry by URI
query {
  entry(uri: "/about", site: "en") {
    id
    title
    url
  }
}
```

```graphql
# Asset transforms
query {
  asset(id: "blog/photo.jpg") {
    alt
    url
    thumb: url(width: 200, height: 200, fit: "crop", format: "webp")
  }
}
```

```graphql
# Typed global (fragment) + values bag
query {
  globalSet(handle: "settings", site: "en") {
    handle
    values
    ... on GlobalSet_Settings {
      tagline
      logo {
        url(width: 120, format: "webp")
      }
    }
  }
}
```

```graphql
# Create an entry
mutation {
  createEntry(
    collection: "blog"
    status: "published"
    data: { title: "Hello", slug: "hello", content: "Hi", date: "2024-06-01" }
  ) {
    id
    url
  }
}
```

```bash
curl -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"query":"{ sites { handle name } }"}' \
  https://example.com/graphql
```

REST and GraphQL return the same published content; drafts are never exposed publicly.
