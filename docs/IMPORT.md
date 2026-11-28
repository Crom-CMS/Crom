# Import, export & backups

Crom long operations (WordPress/CSV import, full export, backup, restore) run as **chunked jobs**. They respect `max_execution_time` and `memory_limit`, pause when the budget is spent, and continue from the CP progress bar or `php artisan … --resume=ID`. No queue worker is required.

## WordPress (`crom:import:wordpress`)

Accepts a WXR XML export.

- Posts → collection (default `blog`), pages → `pages` (hierarchy via `post_parent`)
- Categories / tags → taxonomies `categories` / `tags`
- Authors → users **without** reusable passwords; a reset link is sent when mail works
- Featured + content images from a local `wp-content/uploads` path (or an uploaded zip extracted to that path). **Downloading** from the old site is opt-in (`--download-images`)
- Gutenberg/HTML → `rich_text` or Markdown (`--content-format`)
- Redirects from old permalinks → Crom redirects
- Yoast / Rank Math SEO meta → `seo.*`
- **Multilingual:** if WPML/Polylang meta is present, Crom maps language codes onto sites when a matching site handle/locale exists; otherwise content lands on the default site. Full WPML tree migration is out of scope — see the dry-run warning in the CP.

XML is parsed with a streaming reader and external entities disabled (XXE safe).

## CSV (`crom:import:csv`)

Target a collection or custom resource. CP wizard: column → field mapping, preview, create / update / upsert (match on slug or another field), dry-run, row error report.

All CSV **exports** (forms and elsewhere) prefix cells that start with `= + - @` so spreadsheets do not treat visitor data as formulas (`Crom\Support\CsvSafe`).

## Full zip (`crom:export` / `crom:import:zip`)

Exports **file-format** content (plus blueprints/fieldsets) regardless of the active storage driver. Import restores into the current install and, when the database driver is active, loads rows via `ContentConverter`.

## Backups

Config: `crom.backups` (also Settings → Advanced). Default path is `storage/crom/backups` (never under `public/`). Schedule via Laravel’s scheduler; Tools → Backups lists, downloads, deletes, restores (with confirmation and an automatic pre-restore backup). Zip extraction rejects zip-slip and oversized archives. If `ext-zip` is missing, the CP shows a clear fallback message.

## Doctor (`crom:doctor`)

Also Tools → Health. Pass / warn / fail with fix hints. Exit code is non-zero when any check fails; `--json` for deploy scripts.
