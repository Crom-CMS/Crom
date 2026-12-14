# Upgrading

## To 1.0.2

- No breaking changes. `composer update crom/crom` installs `1.0.2`.
- Existing `pages` collections keep the `home` slug as the homepage until you choose another entry.

## To 1.0.1

- Prefer `Authorization: Bearer` for API/GraphQL tokens. Query-string `?api_token=` is **disabled by default**; set `CROM_API_ACCEPT_QUERY_TOKEN=true` only if you must keep legacy clients.
- No other breaking changes from 1.0.0.

## To 1.0.0

1. Update the package: `composer require crom/crom:^1.0`.
2. Publish config if you customise it: `php artisan vendor:publish --tag=crom-config`.
3. Run migrations (additive only): `php artisan migrate`.
4. Clear caches: `php artisan optimize:clear`.
5. Run `php artisan crom:doctor`.
6. Add-ons: bump `extra.crom.crom` constraints to `^1.0`.

No content format rewrite is required for single-site installs. Multi-site conversion remains an explicit `crom:multisite` step.

## Compatibility matrix

| Crom | PHP | Laravel |
|---|---|---|
| 1.0.x | 8.2, 8.3, 8.4 | 11.x, 12.x |

Storage drivers: file and database (SQLite, MySQL 8, MariaDB 10.6+).

## From 0.x development builds

Treat 1.0.0 as the first stable API (`@api` surfaces in add-ons). Internal classes may still change in patch releases only when necessary for security.
