# Changelog

## 1.0.2 — 2026-12-14

### Added
- Create, configure, and delete collections in the control panel. Deleting a collection removes its entries and keeps its blueprints.
- A collection named `pages` is the site page tree: ordered, nested, and served with a homepage at `/`.
- Choose which entry is the homepage. Each site can have its own. The top-level `home` slug stays at `/` until one is chosen.

### Changed
- Optional listing thumbnails beside entry titles in the control panel.
- Collection routes can differ per site.

### Fixed
- Trailing multi-line YAML front matter, and inherited values in entry queries.

## 1.0.1 — 2026-11-28

### Security
- API tokens via `?api_token=` are **off by default** (`CROM_API_ACCEPT_QUERY_TOKEN`); use `Authorization: Bearer`
- Hardened SVG sanitization when operators explicitly allow SVG uploads (still not in the default allow-list)
- Documented that backups/exports may contain password hashes; CP backups screen warns operators

### Changed
- License: MIT
- README clarifies optional Git / cron vs required shell access
- Removed trademark-adjacent phrasing from internal phase-3 notes

## 1.0.0 — 2026-11-26

First stable release. Phase 1–3 complete.

### Highlights

- Flat-file-first CMS for Laravel 11/12 with optional database driver
- Control panel (Livewire), Crom templates + Blade, SEO, forms, taxonomies, navigation
- Multi-site & multilingual, revisions / scheduling, search
- REST + GraphQL APIs with token auth
- Static caching, site settings, custom Eloquent resources
- SEO health & social images, Git integration, add-on system + scaffolding
- Import (WordPress WXR, CSV), export/backups, `crom:doctor`
- Hardening: upload guards, security headers, permission enumeration tests, benchmarks

### Upgrade notes

See `docs/UPGRADING.md`. Add-ons should require `extra.crom.crom: ^1.0`.
