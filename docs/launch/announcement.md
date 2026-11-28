# Announcing Crom 1.0 — a flat-file-first CMS for Laravel

Crom is an original Laravel CMS built for real shared hosting: content in Markdown/YAML (or your database), a Livewire control panel, Blade and Crom templates, and no Node build step on the server.

**Highlights**

- Collections, blueprints, assets, forms, taxonomies, navigation
- Multi-site, revisions & scheduling, search
- Optional REST + GraphQL APIs
- Static caching tuned for Apache/LiteSpeed
- Add-ons, Git integration when the host allows it, backups and `crom:doctor`

**Install**

```bash
composer require crom/crom:^1.0
php artisan crom:install
```

Then open `/crom`. Requirements: PHP 8.2+ and Laravel 11 or 12.

License: MIT. No telemetry. Docs and security policy live in the repository.
