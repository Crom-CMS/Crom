# Crom

Crom is a flat-file-first CMS for Laravel. Content lives in Markdown and YAML files in your repository, or in your database if you prefer. You edit it in a fast control panel and render it with Blade or Crom templates.

It's built for ordinary hosting:

- No Node.js on the server.
- No queues, Redis, or required daemons (optional cron improves scheduling / backups).
- No required shell access; optional Git integration uses `proc_open` when the host allows it.
- The control panel's CSS and JavaScript ship prebuilt.

## Requirements

- PHP **8.2, 8.3 or 8.4** with `fileinfo` (plus `mbstring`, `gd`, `intl`, `zip` recommended)
- Laravel **11 or 12**
- Package version **1.0.1**

Docs: [Architecture](docs/ARCHITECTURE.md), [Deployment](docs/DEPLOYMENT.md), [Security](docs/SECURITY.md), [Performance](docs/PERFORMANCE.md), [Upgrading](docs/UPGRADING.md). License: [MIT](LICENSE). Privacy: [PRIVACY.md](PRIVACY.md).

## Installation

**New site (recommended):**

```bash
composer global require crom/cli
crom new my-site
```

Or without the CLI:

```bash
composer create-project crom/starter my-site
cd my-site
php artisan crom:make-user
php artisan serve
```

**Existing Laravel app:**

```bash
composer require crom/crom:^1.0
php artisan crom:install
```

The installer:

- copies `config/crom.php` and the control panel assets (`public/vendor/crom`);
- runs migrations if you use the database driver;
- creates starter content and a starter theme;
- renames `public/robots.txt`, which Crom serves itself;
- offers to remove Laravel's welcome route;
- creates the `public/storage` link and your first super admin.

It's safe to run again. Existing content and files are kept unless you pass `--force`.

Then open `/crom` and log in.

| Option | |
|---|---|
| `--no-theme`, `--no-content` | skip the starter theme or content |
| `--keep-welcome` | don't touch `routes/web.php` |
| `--name`, `--email`, `--password` | create the first user without prompts |
| `--force` | overwrite config, blueprints and theme files |

More commands:

```bash
php artisan crom:make-user          # another control panel user (--regular for a non-super user)
php artisan crom:index              # rebuild the Crom index and entry URIs (e.g. after editing files by hand)
php artisan crom:index:clear        # forget the Crom index
```

### Shared hosting checklist

- Point the domain at `public/`, or move `public/` contents into `public_html` and fix the paths in `index.php`.
- Upload `vendor/` or run `composer install --no-dev` if your host has Composer. Nothing else needs building.
- Make `storage/`, `bootstrap/cache/` and `content/` writable.
- If symlinks are disabled, `crom:install` explains how to serve uploads without `public/storage`.
- For speed, run `php artisan config:cache` and `php artisan route:cache`. Both are supported.

## Content

```
content/
  collections/
    pages.yaml                 # collection config
    pages/home.md              # entries: YAML front matter + Markdown body
    blog.yaml
    blog/2026-03-01.hello.md   # dated collections prefix the date
  globals/settings.yaml
  globals/seo.yaml
  taxonomies/tags.yaml         # taxonomy config
  taxonomies/tags/php.md       # terms: front matter + Markdown description
  navigation/main.yaml         # menus: entries, terms and links in a tree
  users/ada@example.com.yaml   # control panel users (file driver)
resources/blueprints/
  collections/blog/post.yaml   # fields and tabs of the entry editor
  taxonomies/tags.yaml         # fields of the term editor (optional)
  globals/settings.yaml
resources/fieldsets/           # reusable groups of fields
```

A collection config:

```yaml
title: Blog
route: /blog/{slug}      # also {parent_uri} (structured), {year}, {month}, {day}, {id}, any field
dated: true              # entries have a date; the default sort is newest first
structured: false        # true = ordered page tree with parents
sort: date:desc          # optional
template: blog/show      # optional default template for its entries
layout: layout           # or false for no layout
blueprints: [post]
sitemap: true
```

Blueprints are YAML lists of fields. See [docs/FIELDTYPES.md](../../docs/FIELDTYPES.md) for the 13 fieldtypes. `title`, `slug`, `date` (dated collections) and an SEO tab are added automatically.

A taxonomy config:

```yaml
title: Tags
route: /blog/tags/{slug} # optional: gives each term a page
collections: [blog]      # optional: entries of these collections use the terms
template: taxonomy       # optional (default taxonomy)
```

Entries are tagged with a `terms` field (`taxonomy: tags`) in their blueprint. See [docs/TEMPLATES.md](../../docs/TEMPLATES.md) for term pages and the `taxonomy` tag.

### Storage drivers

Entries, terms and users can live in files (default) or in the database:

```dotenv
CROM_STORAGE=database          # everything that supports it
CROM_STORAGE_ENTRIES=file      # or per repository
CROM_STORAGE_USERS=database
```

Collections, taxonomy definitions, menus, globals and blueprints are always files, so they stay in version control. With the file driver, Crom keeps a cached **Crom index** of all entries for fast queries. It notices files edited by hand (`CROM_WATCH=true`, the default) by comparing modification times.

## Control panel sections

After install, `/crom` includes:

- **Content:** Collections, Taxonomies, Navigation, Globals, Assets
- **Fields:** Blueprints and Fieldsets (visual editors that write YAML)
- **Tools:** Forms (submissions and CSV export) and Utilities (rebuild index, clear caches, test email, content zip, system info)
- **Users:** Control panel users

## Front end

Crom registers Laravel's fallback route, so your own routes always win. A request to `/blog/hello` finds the published entry with that URI and renders:

- **template:** the entry's `template` field, else the collection's `template`, else `default`;
- **layout:** the collection's `layout`, else `layout`. The template's output is passed in as `template_content`.

Drafts are visible at their URL with `?preview=1` to logged-in super admins. Unknown URIs render `errors/404` inside the layout if that template exists.

Every template gets:

- the entry's fields (`title`, `content`, ...);
- each global set by handle (`settings`);
- `entry`, `site` (`name`, `url`, `locale`), `globals`, `current_uri`, `current_url`, `now` and `logged_in`.

### Crom templates

Files ending in `.crom.html`. They're HTML with `{{ }}` tags, escaped by default, and can never run PHP:

```html
<h1>{{ title }}</h1>
{{ content }}

{{ collection:blog limit="3" }}
    <a href="{{ url }}">{{ title }}</a> {{ date | date('j M Y') }}
{{ /collection:blog }}
```

Full reference: [docs/TEMPLATES.md](../../docs/TEMPLATES.md).

### Blade

Everything works in Blade too:

```blade
<h1>{{ $title }}</h1>
{{ $content }}

@foreach (Crom::entries('blog')->where('status', 'published')->limit(3)->get() as $post)
    <a href="{{ $post->url }}">{{ $post->title }}</a>
@endforeach

{{ crom_global('settings', 'tagline') }}
@foreach (crom_nav('main') as $item) {{ $item->title }} @endforeach   {{-- a menu, or a collection's pages --}}
```

The two engines mix freely: a Crom template can use a Blade layout and the other way round, and sections are shared.

### PHP API

```php
use Crom\Facades\Crom;

Crom::entries('blog')->where('status', 'published')->where('seo.noindex', '!=', true)
    ->orderBy('date', 'desc')->paginate(10);
Crom::entry($id);  Crom::findByUri('/about');
Crom::collection('blog');  Crom::global('settings')->get('tagline');
Crom::asset('photos/hero.jpg')->url();
Crom::fieldtype(MyFieldtype::class);
Crom::tag('weather', fn ($tag) => ...);  Crom::modifier('initials', fn ($value) => ...);
```

Events are fired for saved and deleted entries, globals, assets and users (`Crom\Events\*`).

## SEO

- Every collection blueprint gets an **SEO** tab with these fields:
  - meta title and description;
  - canonical URL;
  - social image;
  - noindex and nofollow;
  - exclude from sitemap;
  - change frequency and priority.
- The **SEO** global holds the site-wide settings:
  - site name and title pattern (`{title} | {site_name}`);
  - default description and image;
  - X/Twitter handle;
  - Google and Bing verification;
  - a "discourage search engines" switch;
  - `robots.txt`.
- `@cromSeo`, `<x-crom::seo />` or `{{ crom:seo }}` print the tags for the current page:
  - `<title>`, description and canonical;
  - robots;
  - Open Graph and Twitter cards;
  - verification.
- `/sitemap.xml` lists published, indexable entries. It becomes a sitemap index with per-collection files once a collection has more than 1000 URLs.
- `/robots.txt` comes from the SEO global. By default it allows everything and links the sitemap.

## Configuration

Highlights of `config/crom.php`:

| Key | |
|---|---|
| `cp.route` (`CROM_CP_ROUTE`) | control panel path, default `crom` |
| `routes.enabled` (`CROM_ROUTES`) | serve entries on the front end |
| `storage.*` | storage drivers, see above |
| `paths.*` | content, blueprints and fieldsets directories |
| `assets.disk`, `assets.path`, `assets.max_size`, `assets.allowed_extensions` | uploads |
| `site.name`, `site.url`, `site.locale` | used in meta tags, sitemap and templates |
| `seo.title_pattern`, `seo.sitemap`, `seo.robots`, `seo.sitemap_per_file` | SEO defaults |
| `markdown.html_input` | `escape` (default), `strip` or `allow` raw HTML in Markdown |
| `index.cache_store` (`CROM_CACHE_STORE`), `index.watch` (`CROM_WATCH`) | the Crom index |
| `templates.cache_path` | parsed template cache, cleared by `php artisan view:clear` |

## Development

```bash
cd packages/crom
composer install && vendor/bin/pest     # tests
vendor/bin/pint                         # code style
npm install && npm run build            # rebuild resources/dist (commit the result)
```

More: [architecture](../../docs/ARCHITECTURE.md), [decisions](../../docs/DECISIONS.md), [progress](../../docs/PROGRESS.md).
