# Contributing to Crom

Thanks for helping improve Crom. This package targets Laravel 11/12 on shared hosting as well as normal VPS setups.

## Development setup

```bash
git clone https://github.com/cedricchetty/Crom.git
cd Crom
composer install
composer test
```

Tests use Pest + Orchestra Testbench (SQLite in-memory / temp dirs). Git integration tests need `git` and `proc_open`.

To exercise inside a full Laravel app, path-repository the package from a local CMS project (see the upstream monorepo during development).

### Control panel assets

Prebuilt assets live in `resources/dist/` and must remain committed so installs work without Node on the server.

```bash
npm install
npm run build
```

## Coding standards

- PHP 8.2+, strict types, Laravel conventions.
- Run `composer format` (Laravel Pint) before opening a PR.
- Prefer small, focused PRs with tests for behaviour changes.
- Public API for add-ons is anything marked `@api` plus documented config keys, template tags, and file formats.

## Commit / PR conventions

- Prefer clear imperative subjects (“Fix query API token default”).
- Link issues when relevant.
- Do not commit `.env`, credentials, or personal content.

## Security

Report vulnerabilities privately — see [SECURITY.md](SECURITY.md). Do not open public issues for undisclosed vulns.
