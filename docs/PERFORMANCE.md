# Performance

## Targets (M35)

| Metric | Target |
|---|---|
| Front-end entry render (file driver, warm Crom index, uncached) | **&lt; 150 ms** |
| CP entry list (title search / paginate 25) | **&lt; 500 ms** |

Measured with `php artisan crom:benchmark:seed` then `php artisan crom:benchmark` (PageRenderer for the front-end metric).

## How to run

```bash
# File driver (default)
php artisan crom:benchmark:seed --entries=10000
php artisan crom:benchmark --collection=bench --json=storage/crom/benchmark-file.json

# Database driver (example: MySQL)
CROM_STORAGE=database CROM_STORAGE_ENTRIES=database \
  DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_DATABASE=crom_bench \
  DB_USERNAME=root DB_PASSWORD= \
  php artisan migrate --force
CROM_STORAGE=database CROM_STORAGE_ENTRIES=database \
  DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_DATABASE=crom_bench \
  DB_USERNAME=root DB_PASSWORD= \
  php artisan crom:benchmark:seed --entries=10000
CROM_STORAGE=database CROM_STORAGE_ENTRIES=database \
  DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_DATABASE=crom_bench \
  DB_USERNAME=root DB_PASSWORD= \
  php artisan crom:benchmark --json=storage/crom/benchmark-database.json
```

Seed writes into the **current site** handle (multi-site aware).

## Results (M35 release run)

Host: Apple Silicon, PHP 8.2.30, Crom 1.0.0, 10,000 published `bench` entries.

| Metric | File driver (ms) | Database / MySQL 8.4 (ms) |
|---|---:|---:|
| frontend_entry (PageRenderer) | **93.10** | **35.46** |
| listing_paginated (25) | 139.73 | 54.04 |
| cp_entry_list (title LIKE + page 25) | **227.34** | **56.53** |
| sitemap (groups) | 1579.64 | 235.99 |
| search | 1.30 | 0.71 |
| rest / graphql list equiv (25) | 121.09 | 39.13 |

**Targets:** front-end &lt; 150 ms ✓ (file), CP list &lt; 500 ms ✓ (both drivers).

Shared hosts vary with disk I/O — keep `crom.index.watch` sensible and prefer cron for heavy rebuilds.

## Hot-path fixes in 1.0

- CP `EntryList` search filters with a single `title LIKE` on the primary query.
- Entry relation fields use `findMany` / query `with()`.
- API serializer batches related entries.
- Static file cache + Apache rewrite for uncached-host serving of HTML.
- MySQL JSON `LIKE` uses `LOWER()` (binary collation on `JSON_UNQUOTE`); numeric compares/order cast to `DECIMAL`.

## MySQL notes

### Run the Pest suite on MySQL 8 / MariaDB 10.6+

```bash
mysql -u root -e "CREATE DATABASE IF NOT EXISTS crom_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

cd packages/crom
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 \
  DB_DATABASE=crom_test DB_USERNAME=root DB_PASSWORD= \
  vendor/bin/pest
```

Migrations run when tests call `useDriver('database')` (`migrate:fresh` on MySQL/MariaDB). Strict mode is on.

### Supported matrix

| PHP | Laravel | Storage DB |
|-----|---------|------------|
| 8.2, 8.3, 8.4 | 11, 12 | SQLite, MySQL 8, MariaDB 10.6+ |
