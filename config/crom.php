<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Control panel
    |--------------------------------------------------------------------------
    */
    'cp' => [
        'enabled' => true,
        'route' => env('CROM_CP_ROUTE', 'crom'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Front-end routes
    |--------------------------------------------------------------------------
    |
    | When enabled, Crom registers the application's fallback route and serves
    | entries at their URIs. Routes you define yourself always win.
    |
    */
    'routes' => [
        'enabled' => env('CROM_ROUTES', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom resources (Eloquent models in the CP / templates / APIs)
    |--------------------------------------------------------------------------
    |
    | Register any Eloquent model here. Blueprints live in
    | resources/blueprints/resources/{handle}.yaml. Generate a stub with
    | `php artisan crom:make-resource App\Models\Product`.
    |
    */
    'resources' => [
        // 'products' => [
        //     'model'       => App\Models\Product::class,
        //     'title'       => 'Products',
        //     'blueprint'   => 'products',
        //     'title_field' => 'name',
        //     'listing'     => ['columns' => ['name', 'price', 'in_stock'], 'sort' => 'name'],
        //     'search'      => ['name', 'sku'],
        //     'route'       => '/products/{slug}',
        //     'template'    => 'products/show',
        //     'read_only'   => false,
        //     'sitemap'     => true,
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Storage drivers
    |--------------------------------------------------------------------------
    |
    | Per-repository storage driver: "file" or "database". A null value falls
    | back to the default. Blueprints and fieldsets stay as files. Use
    | `php artisan crom:export-to-database` / `crom:export-to-files` to copy
    | content between drivers, then flip these keys (or CROM_STORAGE).
    |
    */
    'storage' => [
        'default' => env('CROM_STORAGE', 'file'),
        'entries' => env('CROM_STORAGE_ENTRIES'),
        'terms' => env('CROM_STORAGE_TERMS'),
        'users' => env('CROM_STORAGE_USERS'),
        'submissions' => env('CROM_STORAGE_SUBMISSIONS'),
        'collections' => env('CROM_STORAGE_COLLECTIONS'),
        'globals' => env('CROM_STORAGE_GLOBALS'),
        'taxonomies' => env('CROM_STORAGE_TAXONOMIES'),
        'navigation' => env('CROM_STORAGE_NAVIGATION'),
        'assets' => env('CROM_STORAGE_ASSETS'),
        'revisions' => env('CROM_STORAGE_REVISIONS'),
        'api_tokens' => env('CROM_STORAGE_API_TOKENS'),
        'settings' => env('CROM_STORAGE_SETTINGS'),
        'blueprints' => 'file',
    ],

    'database' => [
        // Connection used by the database driver (null = the default connection).
        'connection' => env('CROM_DB_CONNECTION'),
    ],

    'paths' => [
        'content' => base_path('content'),
        'blueprints' => resource_path('blueprints'),
        'fieldsets' => resource_path('fieldsets'),
        // Form submissions with the file driver (visitor data, kept out of content/).
        'submissions' => storage_path('crom/submissions'),
        // Per-user CP preferences (theme, widgets, list columns / filters).
        'preferences' => storage_path('crom/preferences'),
        // Entry revisions + working copies (file driver).
        'revisions' => storage_path('crom/revisions'),
        // Local search indexes.
        'search' => storage_path('crom/search'),
        // API tokens (file driver).
        'api_tokens' => storage_path('crom/api-tokens'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Search
    |--------------------------------------------------------------------------
    |
    | Indexes are opt-in. Drivers: local (pure PHP), database, algolia,
    | meilisearch. Outbound HTTP is used only for the last two when configured.
    |
    */
    'search' => [
        // When false, content events do not update search indexes (CP Advanced can override if unlocked).
        'auto_update' => env('CROM_SEARCH_AUTO_UPDATE', true),
        'default' => 'site',
        'indexes' => [
            'site' => [
                'driver' => env('CROM_SEARCH_DRIVER', 'local'),
                'searchables' => ['collection:pages', 'collection:blog', 'taxonomy:tags'],
                'fields' => ['title' => 10, 'content' => 1, 'excerpt' => 3],
                'filter' => null,
            ],
        ],
        'algolia' => [
            'app_id' => env('ALGOLIA_APP_ID'),
            'api_key' => env('ALGOLIA_SECRET', env('ALGOLIA_API_KEY')),
        ],
        'meilisearch' => [
            'host' => env('MEILISEARCH_HOST', 'http://127.0.0.1:7700'),
            'key' => env('MEILISEARCH_KEY'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Revisions
    |--------------------------------------------------------------------------
    |
    | Every CP save can create a revision. When enabled on a published entry,
    | edits go to a working copy until "Publish changes". Set revisions: false
    | on a collection to opt out. Keep is the max revisions retained per entry.
    |
    */
    'revisions' => [
        'enabled' => env('CROM_REVISIONS', true),
        'keep' => (int) env('CROM_REVISIONS_KEEP', 50),
    ],

    'forms' => [
        // Submissions accepted per minute and IP address, across all forms.
        'throttle' => 10,
        // Reject submissions faster than min_seconds or older than max_seconds
        // (based on a signed timestamp embedded when the form is rendered).
        'spam' => [
            'min_seconds' => (int) env('CROM_FORM_MIN_SECONDS', 3),
            'max_seconds' => (int) env('CROM_FORM_MAX_SECONDS', 3600),
        ],
        // Optional captcha: null | turnstile | recaptcha
        'captcha' => [
            'driver' => env('CROM_CAPTCHA_DRIVER'),
            'site_key' => env('CROM_CAPTCHA_SITE_KEY'),
            'secret_key' => env('CROM_CAPTCHA_SECRET_KEY'),
        ],
    ],

    'assets' => [
        'disk' => 'public',
        'path' => 'assets',
        'max_size' => 20480, // kilobytes
        'allowed_extensions' => [
            'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif',
            'pdf', 'txt', 'csv', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'zip',
            'mp3', 'mp4', 'webm', 'mov',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Image transforms
    |--------------------------------------------------------------------------
    |
    | On-the-fly resize/crop via /!/crom/img/{params}/{path}. Requires PHP GD.
    | Cached files live under cache_path. Preferred output format is webp when
    | supported, otherwise the source format.
    |
    */
    'images' => [
        'cache_path' => storage_path('crom/img'),
        'cache_max_age' => 31536000,
        'quality' => 80,
        'format' => 'webp',
        'max_size' => 4000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Site (single-site compatibility)
    |--------------------------------------------------------------------------
    |
    | When "sites" below is empty, Crom runs as a single site using these values
    | (handle "default"). With multiple sites configured, they mirror the
    | default site for older helpers that still read crom.site.*.
    |
    */
    'site' => [
        'name' => env('APP_NAME', 'Crom Site'),
        'url' => env('APP_URL'),
        'locale' => 'en',
    ],

    /*
    |--------------------------------------------------------------------------
    | Sites (multi-site / multilingual)
    |--------------------------------------------------------------------------
    |
    | null = managed in the CP (content/sites.yaml or DB). An explicit array
    | (including []) locks sites to config and shows them read-only in Settings.
    |
    | 'sites' => [
    |     'en' => ['name' => 'English', 'locale' => 'en_US', 'lang' => 'en', 'url' => '/', 'direction' => 'ltr'],
    |     'fr' => ['name' => 'Français', 'locale' => 'fr_FR', 'lang' => 'fr', 'url' => '/fr/', 'direction' => 'ltr'],
    | ],
    |
    | Run `php artisan crom:multisite` to move content into per-site folders.
    |
    */
    'sites' => null,

    'seo' => [
        // Used when the "seo" global has no title pattern.
        'title_pattern' => '{title} | {site_name}',
        // Serve /sitemap.xml and /robots.txt (requires front-end routes).
        'sitemap' => true,
        'robots' => true,
        // URLs per sitemap file; larger collections switch sitemap.xml to an index.
        'sitemap_per_file' => 1000,
        // When multi-site: include xhtml:link hreflang alternates in one sitemap.
        'sitemap_hreflang' => true,
        // Rolling 404 log (YAML).
        'not_found_log' => storage_path('crom/not-found.yaml'),
        // og:image fallback order (seo global can override via og_image_order).
        'og_image_order' => ['seo_image', 'featured', 'generated', 'default'],
        'og_cache_path' => storage_path('crom/og'),
        'og' => [
            'background_color' => '#0f172a',
            'title_color' => '#ffffff',
            'title_size' => 56,
            'padding' => 64,
            'show_entry_image' => true,
        ],
        'health' => [
            'report_path' => storage_path('crom/seo-report.json'),
            'large_image_bytes' => 500_000,
        ],
    ],

    'markdown' => [
        // How raw HTML inside Markdown is handled: "escape", "strip" or "allow".
        'html_input' => 'escape',
    ],

    'index' => [
        'cache_store' => env('CROM_CACHE_STORE'),
        'watch' => env('CROM_WATCH', true),
    ],

    'templates' => [
        'cache_path' => storage_path('framework/crom'),
    ],

    /*
    |--------------------------------------------------------------------------
    | REST API
    |--------------------------------------------------------------------------
    |
    | Disabled by default. Tokens are created in the CP (Users → API tokens).
    | Write endpoints need api.write = true and a token with write ability.
    | Public read is off per resource unless listed under api.public.
    |
    */
    'api' => [
        'enabled' => env('CROM_API', false),
        'route' => env('CROM_API_ROUTE', 'api/crom'),
        'write' => env('CROM_API_WRITE', false),
        'throttle' => (int) env('CROM_API_THROTTLE', 60),
        // Allow ?api_token=… (leaks in logs / Referer). Prefer Authorization: Bearer.
        'accept_query_token' => (bool) env('CROM_API_ACCEPT_QUERY_TOKEN', false),
        // Response cache TTL in seconds (0 = off). Invalidated on content events.
        'cache' => (int) env('CROM_API_CACHE', 60),
        'cors' => [
            'enabled' => (bool) env('CROM_API_CORS', false),
            'origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('CROM_API_CORS_ORIGINS', '*'))))),
            'methods' => ['GET', 'POST', 'PATCH', 'DELETE', 'OPTIONS'],
            'headers' => ['Authorization', 'Content-Type', 'Accept', 'If-None-Match', 'X-CSRF-TOKEN'],
            'max_age' => 86400,
        ],
        'resources' => [
            'collections' => true,
            'entries' => true,
            'taxonomies' => true,
            'globals' => true,
            'navigation' => true,
            'assets' => true,
            'sites' => true,
            'search' => true,
            'forms' => true,
            'resources' => true,
        ],
        // Resources readable without a token (drafts never exposed publicly).
        'public' => [
            'collections' => false,
            'entries' => false,
            'taxonomies' => false,
            'globals' => false,
            'navigation' => false,
            'assets' => false,
            'sites' => false,
            'search' => false,
            'forms' => false,
            'resources' => false,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | GraphQL API
    |--------------------------------------------------------------------------
    |
    | Disabled by default. Reuses API tokens, abilities, public-read map,
    | throttle and CORS from crom.api.*. Mutations need graphql.write.
    |
    */
    'graphql' => [
        'enabled' => env('CROM_GRAPHQL', false),
        'route' => env('CROM_GRAPHQL_ROUTE', 'graphql'),
        'write' => env('CROM_GRAPHQL_WRITE', false),
        // Schema cache (seconds). 0 = rebuild every request. Invalidated when
        // blueprints/fieldsets change (mtime fingerprint) or ResponseCache bumps.
        'schema_cache' => (int) env('CROM_GRAPHQL_SCHEMA_CACHE', 3600),
        // Max query depth / complexity (0 = unlimited).
        'max_depth' => (int) env('CROM_GRAPHQL_MAX_DEPTH', 15),
        'max_complexity' => (int) env('CROM_GRAPHQL_MAX_COMPLEXITY', 250),
        // null = off in production, on otherwise. Explicit true/false wins.
        'introspection' => env('CROM_GRAPHQL_INTROSPECTION'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Static caching
    |--------------------------------------------------------------------------
    |
    | Strategies: null (off), "app" (Laravel cache), "file" (HTML under
    | public/static). Only GET 200 guest pages without ?preview. CSRF and
    | {{ nocache }} / @cromNocache regions are filled per request (app) or via
    | /!/crom/nocache (file). Run `php artisan crom:static:install` for the
    | Apache/LiteSpeed rewrite block.
    |
    */
    'static_caching' => [
        'strategy' => env('CROM_STATIC_CACHE'), // null | app | file
        'path' => public_path('static'),
        'exclude' => [
            'urls' => [
                '/!/*',
            ],
            'collections' => [],
        ],
        // ignore = strip query string from the cache key (UTM-safe, unsafe for search)
        // include = only listed params participate in the key (default: page + q)
        // bypass = any query string skips the cache
        'query' => [
            'mode' => 'include',
            'params' => ['page', 'q'],
        ],
        'invalidation' => [
            // "flush" clears the whole cache; "rules" uses collection url patterns only
            'globals' => 'flush',
            'navigation' => 'flush',
            'assets' => 'flush',
            'redirects' => 'flush',
            'collections' => [
                // 'blog' => ['urls' => ['/', '/blog', '/blog/*']],
            ],
            'resources' => [
                // 'products' => ['urls' => ['/products', '/products/*']],
            ],
        ],
        'warm' => [
            'chunk' => (int) env('CROM_STATIC_WARM_CHUNK', 25),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Git integration
    |--------------------------------------------------------------------------
    |
    | Optional auto-commit of tracked content paths after CP saves. Uses
    | symfony/process. Disabled cleanly when proc_open or git is missing.
    | Revisions (M25) stay independent. See docs/DEPLOYMENT.md.
    |
    */
    'git' => [
        'enabled' => env('CROM_GIT', false),
        'path' => env('CROM_GIT_PATH', base_path()),
        'binary' => env('CROM_GIT_BINARY', 'git'),
        'paths' => [
            'content',
            'resources/blueprints',
            'resources/fieldsets',
            'config/crom.php',
            'content/sites.yaml',
            'content/settings',
        ],
        'user' => [
            'name' => env('CROM_GIT_USER_NAME'),
            'email' => env('CROM_GIT_USER_EMAIL'),
            // When true, author is the logged-in CP user (falls back to name/email above).
            'use_cp_user' => true,
        ],
        'message' => '{action} {type} "{title}" by {user}',
        'auto_commit' => env('CROM_GIT_AUTO_COMMIT', true),
        'auto_push' => env('CROM_GIT_AUTO_PUSH', false),
        'remote' => env('CROM_GIT_REMOTE', 'origin'),
        // Local/default branch (null = current). content_branch pushes content commits there.
        'branch' => env('CROM_GIT_BRANCH'),
        'content_branch' => env('CROM_GIT_CONTENT_BRANCH'),
        'log_path' => storage_path('crom/git-log.json'),
        'lock_path' => storage_path('crom/git.lock'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Add-ons
    |--------------------------------------------------------------------------
    |
    | Packages with composer.json extra.crom are discovered automatically.
    | Use "packages" for test manifests. Disabled add-ons are not booted.
    |
    */
    'addons' => [
        'packages' => [
            // ['package' => 'crom/example-addon', 'provider' => ..., 'path' => ..., 'extra' => [...]],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Chunked jobs (imports / exports)
    |--------------------------------------------------------------------------
    */
    'jobs' => [
        'path' => storage_path('crom/jobs'),
        'chunk_seconds' => (float) env('CROM_JOB_CHUNK_SECONDS', 8),
    ],

    /*
    |--------------------------------------------------------------------------
    | Backups
    |--------------------------------------------------------------------------
    |
    | Stored outside the public web root by default. Scheduled via Laravel's
    | scheduler; also available as "Back up now" in Tools → Backups.
    |
    */
    'backups' => [
        'enabled' => env('CROM_BACKUPS', true),
        'path' => env('CROM_BACKUPS_PATH', storage_path('crom/backups')),
        'disk' => env('CROM_BACKUPS_DISK'), // optional Laravel disk name; path used when null
        'schedule' => env('CROM_BACKUPS_SCHEDULE', 'daily'), // daily|weekly|hourly|off
        'retention' => (int) env('CROM_BACKUPS_RETENTION', 7),
        'include_assets' => env('CROM_BACKUPS_INCLUDE_ASSETS', true),
    ],

];
