# Crom architecture

Crom is a Laravel package (`packages/crom`, namespace `Crom\`). The application in the repository root is a plain Laravel app that installs it through a Composer path repository. It serves as the development and test harness.

```mermaid
flowchart LR
    Files[(content/*.md, *.yaml)] --> FileRepos[File repositories + Crom index]
    DB[(crom_entries, crom_users)] --> DbRepos[Database repositories]
    FileRepos --> Contracts{{Repository contracts}}
    DbRepos --> Contracts
    Contracts --> CP[Control panel: Livewire + Alpine]
    Contracts --> Front[Front end: FrontendController → PageRenderer]
    Blueprints[(blueprints/*.yaml)] --> Fieldtypes[Fieldtypes: process / augment]
    Fieldtypes --> CP
    Fieldtypes --> Front
    Front --> Blade[Blade]
    Front --> CromT[Crom templates]
```

## Layers

### Content (`src/Content`)

Plain objects, independent of storage:

- `Entry`: system properties plus a data array.
- `Collection`, `GlobalSet`, `User`.
- `Asset`: a path on a disk, plus metadata.

`Augmented` wraps raw data with the blueprint's fieldtypes and turns stored values into template values: Markdown becomes HTML, paths become `Asset`s, ids become `Entry`s. Augmentation is lazy and per key.

### Repositories (`src/Contracts`, `src/Stores`)

Contracts: `EntryRepository` (with the fluent `EntryQuery`), `CollectionRepository`, `GlobalRepository`, `UserRepository` and `AssetRepository`. `Stores\Drivers` binds the file or database implementation per repository from `crom.storage`.

- **File entries:**
  - `EntryFiles` reads and writes `{date}.{slug}.md` files (YAML front matter plus Markdown body) using atomic writes.
  - `EntryIndex` (the Crom index) caches every entry's queryable fields per collection in the Laravel cache, and re-reads only files whose modification time changed.
  - `FileEntryQuery` filters and sorts the index in memory (`Query\Comparator`, `Query\Fields`), and loads the Markdown body only for results.
- **Database entries:**
  - Entries live in `crom_entries`: system columns plus a JSON `data` column.
  - `DatabaseEntryQuery` compiles the same query API to SQL, with JSON paths for data fields.
  - Both drivers run the same test suite.
- **URIs:** `Routing\UriBuilder` computes them from the collection route and the page tree on save. `crom:index` recomputes them all.
- **Other repositories:** collections, globals, taxonomies, navigation and asset meta can use file or database (`crom.storage.*`). Blueprints/fieldsets stay YAML. Asset binaries live on a Laravel disk; file-driver meta is `.meta/{file}.yaml`, database-driver meta is `crom_assets`.
- **Events:** `Crom\Events\*` fire after saves and deletes.

### Blueprints and fieldtypes (`src/Blueprints`, `src/Fieldtypes`)

- **`BlueprintRepository`** loads blueprints:
  - It resolves fieldset imports.
  - It injects the system fields (`title`, `slug`, `date`) and the SEO tab.
  - It falls back to a default blueprint.
- **A `Fieldtype`** defines how a field behaves end to end:
  - Editing: CP view, validation rules and `preload()` meta.
  - Storage: `process()` from CP input to the stored value, and `preProcess()` back.
  - Templates: `augment()` to the template value.

### Control panel (`src/Cp`, `resources/views/cp`, `routes/cp.php`)

- **Auth:** a separate session guard (`crom`) with its own user provider and password broker. Only super admins get in during Phase 1.
- **Livewire components** (the entry editor, entry list and global editor) share `HasBlueprintForm`, which builds validation rules from the blueprint. Every component re-checks authorization on each request (`AuthorizesCp`).
- **Small JSON controllers plus Alpine components** handle the page tree and the asset browser.
- **Assets:** CSS and JS are built with Tailwind CLI and esbuild into `resources/dist`, and committed. `CpAssets` serves the published copy in `public/vendor/crom` when it's current, otherwise a fallback route that streams the files from the package.

### Front end (`src/Http`, `src/View`, `src/Navigation`, `src/Seo`)

- **`FrontendController`** is the fallback route. It resolves the URI to an entry, handles drafts and previews, and renders the 404 page.
- **`PageRenderer`** renders the template, then the layout, within one view render cycle so sections reach the layout.
- **`Cascade`** builds the template variables.
- **`Nav`** builds navigation trees.
- **SEO:** `SeoTags` builds the meta tags (including generated OG images), `Sitemap` builds `sitemap.xml`, and `SeoController` serves the sitemap and `robots.txt`. `Seo\SocialImage\*` generates cached 1200×630 PNGs; `Seo\Health\*` runs chunked SEO health scans.

### Crom templates (`src/Templates`)

A small compiler pipeline with no `eval`:

1. **`Lexer`** splits a template into text and `{{ }}` tokens. It handles comments, `@{{` escapes and `noparse`.
2. **`Parser`** builds a node tree:
   - Node types: text, output, if, variable pair, tag and recursion.
   - **`ExpressionParser`** builds expression trees by precedence climbing. Modifiers bind tightest.
   - Pair detection works by look-ahead.
3. **`TemplateCache`** keeps parsed trees in memory and in `storage/framework/crom/*.ast`.
   - Files are keyed by path and the registered tag names, and invalidated by modification time.
   - They are loaded with `unserialize(allowed_classes: [node classes])`.
4. **`Runtime`** walks the tree:
   - **`Context`** is a scope stack; variable lookup reads arrays, `ArrayAccess` and properties only, never methods.
   - Output is HTML-escaped unless the value is `Htmlable` or passes through `| raw`.
   - Tags (`TagRegistry`) receive a `TagCall`, and modifiers (`ModifierRegistry`) are plain callables.
5. **`CromEngine`** plugs the pipeline into Laravel's view factory for `.crom.html` files, so `view()`, `@include` and layouts work across engines.

## Request lifecycle (front end)

1. A request matches no application route, so Laravel hits Crom's fallback route.
2. `EntryRepository::findByUri()` looks the URI up in the Crom index or the database.
3. Unpublished entries get a 404, unless a super admin previews them with `?preview=1`.
4. `PageRenderer::renderEntry()` builds the cascade, records the current page (for `{{ crom:seo }}` and `{{ nav }}`), and renders the template and then the layout.

## Multi-site

- Sites: `crom.sites` as an explicit array (including `[]`) is config-locked; `null` means CP-managed via `content/sites.yaml` / settings DB. Empty / missing CP list → single site handle `default` from `crom.site`.
- Current site is resolved per request (domain, then URL prefix) and exposed as cascade `site` / `sites`.
- Entries (and later terms/globals/nav) are scoped by `site`; localizations point at an `origin` and inherit non-overridden fields.
- File layout when multi-site is on: `content/collections/{collection}/{site}/…`. Convert with `php artisan crom:multisite` (also triggerable from Settings → Sites).

## Site settings

- CP **Settings** centralizes site configuration (General / Sites / SEO / Email / Maintenance / CP appearance / Advanced).
- General stays on the `settings` global; Email/Maintenance/CP/Advanced bags use `SettingsRepository` (`content/settings/*.yaml` or `crom_settings`).
- `SettingsApplier` runs at boot with `Config::set()` so values work with `config:cache`. Env-locked advanced keys are never overwritten.
- `MaintenanceMode` middleware on the `web` group; CP routes and logged-in CP users always bypass. See `docs/SETTINGS.md`.

## Revisions & scheduling

- `RevisionManager` + `RevisionRepository` (file or database). Snapshots are site-scoped under `{collection}/{site}/{entry-id}/`.
- Published edits go to a working copy until publish; `PublishScheduled` runs from the scheduler and lazily on front-end requests.
- Optional collection `workflow: review` adds `in_review` and reviewer notifications.
- Optional collection `listing: { thumbnail: photo, thumbnail_shape: circle }` shows an asset field as a 32px thumbnail beside titles in the CP entry list (`thumbnail_shape`: `circle` or `square`, the default).

## Search

- `SearchManager` builds documents from published entries/terms into configured indexes (`crom.search.indexes`).
- Drivers: local (JSON inverted index), database (`crom_search`), opt-in Algolia / Meilisearch (HTTP only when configured).
- Indexes update on content events; rebuild via `crom:search:update` or Utilities.

## REST API

- Opt-in (`crom.api.enabled`). Routes under `crom.api.route` with token middleware, throttle, response cache + ETag.
- `HandleApiCors` is prepended on the HTTP kernel (ahead of Laravel `HandleCors`) when `crom.api.cors.enabled`.
- Cache version bumps on entry/term/global/asset/menu events. `Api\Serializer` + fieldtype `toApi()`; `ApiTokenRepository` (file or `crom_api_tokens`). CP: Users → API tokens.
- See `docs/API.md`.

## GraphQL API

- Opt-in (`crom.graphql.enabled`). Endpoint `crom.graphql.route` (default `graphql`); same tokens, abilities, public-read map, throttle and CORS as REST.
- `GraphQL\SchemaBuilder` generates types from blueprints (`Entry_*`, `Term_*`, `GlobalSet_*` + interfaces); fieldtypes expose `graphqlType()` / `resolveGraphql()`. `SchemaCache` memoizes per request and per PHP worker; rebuilds when blueprints/fieldsets change.
- Mutations gated by `crom.graphql.write`. Depth/complexity limits and introspection toggle. CP GraphiQL at Tools → GraphiQL (bundled dist assets).
- See `docs/GRAPHQL.md`.

## Static caching

- Opt-in via `crom.static_caching.strategy` (`null` / `app` / `file`), overridable from Settings → Advanced when not env-locked. `StaticCaching\Middleware\CacheResponse` on the front-end fallback; `SyncBypassCookie` on the `web` group. Maintenance mode forces a cache bypass.
- `ApplicationCacher` stores HTML in the app cache; `FileCacher` writes under `public/static` (plus `.index.json`). `crom:static:install` inserts an Apache/LiteSpeed block between `# CROM STATIC START/END` markers (GET, empty query, no `crom_static_bypass` / `remember_crom_*`).
- Default query keying includes `page` and `q`. Flash/errors and `?preview` skip the cache. Cookie consent is client-side only.
- `NocacheManager` handles `{{ nocache }}`, `@cromNocache`, and automatic form CSRF/started-token regions. App mode replaces placeholders in PHP; file mode keeps placeholders + a small script that POSTs to `/!/crom/nocache`.
- `Invalidator` listens to entry/term/global/nav/asset/redirect events (scheduled publish goes through `EntrySaved`).
- Warm: `crom:static:warm` renders sitemap URLs through the HTTP kernel in chunks (no outbound HTTP).

## Custom resources

- Configured in `crom.resources` (Eloquent model + blueprint handle + listing/search/route options).
- `ResourceManager` / `ResourceWriter` / `AugmentedResource`; CP Livewire list + editor; `resource` fieldtype.
- Optional front-end routes matched in `FrontendController` via `ResourceRouter` (so config changes apply without reloading routes).
- REST `/resources/{handle}`, GraphQL `Resource_*` types, searchables `resource:{handle}`, static cache invalidation rules under `crom.static_caching.invalidation.resources`.
- `crom:make-resource` scaffolds a blueprint from the model's table and prints a config stub.

## SEO extras (social images + health)

- **Social images:** `SocialImageGenerator` (GD + bundled Inter OFL) writes PNGs; `SocialImageService` caches under `crom.seo.og_cache_path` and serves `/!/crom/og/...`. Template settings live on the `seo` global. `SeoTags` walks `og_image_order` (seo image → featured → generated → default).
- **Health:** `HealthScanner` inventories published entries/terms/routed resources, processes chunks (CP poll or `crom:seo:scan`), stores `seo-report.json`. `PageProbe` + `ScanContext` render HTML without static-cache writes, 404 logging or analytics/consent scripts.

## Git integration

- Opt-in (`crom.git.enabled` / Settings → Advanced). `GitManager` + `symfony/process`; `GitEnvironment` detects `proc_open` and the git binary and disables cleanly when missing.
- `QueueCommits` listens to content events and flushes a batched commit in a terminating callback (never blocks saves). Stages only configured tracked paths; refuses secret-looking files; exclusive `GitLock`.
- Push rebases onto the remote (or `content_branch`) first; conflicts abort the rebase and keep the local commit. CP Tools → Git (`git.view`). See `docs/DEPLOYMENT.md`.

## Add-ons

- Composer packages with `extra.crom` are discovered by `AddonManager`. Compatible, enabled packages boot an `AddonServiceProvider` (failures isolated).
- Settings live under `content/addons/` (or DB). Dist assets via `/crom/_addon/{handle}/{file}`. Scaffolding under `crom:make-*`. See `docs/ADDONS.md` and `packages/crom-example-addon`.

## Import, export, backups & doctor

- Long work uses `JobRunner` + `JobStore` (`storage/crom/jobs`): chunked, resumable, respects `max_execution_time` / memory (no queue workers). CP polls `POST /crom/jobs/{id}/continue`.
- WordPress WXR (`WxRReader` streaming, XXE off), CSV, zip export/import (`ContentExporter` / `ContentImporter`), backups under `storage/crom/backups` via `BackupManager` + `SafeZip` (zip-slip guards).
- `Doctor` powers `crom:doctor` and Tools → Health. See `docs/IMPORT.md`.

## Security & performance (1.0)

- CP middleware: `web` + `crom.site` + `crom.security` (+ `crom.auth` when logged-in). Uploads go through `UploadGuard`. See `docs/SECURITY.md`.
- Benchmarks: `crom:benchmark:seed` / `crom:benchmark` → `docs/PERFORMANCE.md`.

## Shared hosting constraints

- **No background processes:** indexing happens lazily on request, or synchronously on save. Scheduled publishing also has a lazy request path when cron is missing. Imports/exports/backups are chunked in-request instead of queued.
- **No Node.js at runtime:** CP assets and the starter theme stylesheet (`starter.css`) are prebuilt and published to `public/vendor/crom`.
- **No Redis:** any Laravel cache store works; the default is the app's store (`CROM_CACHE_STORE`).
- **No `exec`:** the installer's storage link uses PHP's `symlink()`. Git uses `proc_open` via Symfony Process and turns itself off when that is disabled.

## Tests

Tests live in `packages/crom/tests` (Pest and Testbench). Each test gets a sandboxed content, blueprint, view and disk directory. Storage-sensitive tests run against both drivers (`->with('drivers')`). `tests/Feature/InstallTest.php` covers the end-to-end done criteria: install, create a post with an image in the CP, publish, render with both engines, then check the sitemap and SEO tags, on both drivers.
