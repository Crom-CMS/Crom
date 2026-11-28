# Privacy

Crom does **not** phone home. There is no telemetry, usage analytics, license check, or automatic update ping built into the package.

## Data that stays on your server

- Content, users, assets, form submissions, backups, search indexes, and settings are stored where you configure them (files under your project and/or your database).
- Control panel sessions use your Laravel session driver.

## Opt-in outbound requests

These features only contact external services when **you** enable them and provide credentials:

| Feature | When |
|---|---|
| Algolia / Meilisearch search | Search driver set to a remote engine |
| Turnstile / reCAPTCHA | Form captcha driver configured |
| Git push / pull | Git integration enabled and remotes configured |
| WordPress media download | During WordPress import when fetching remote media |
| SEO health probes | Local HTTP requests to **your** site URLs during a scan |

Disable or do not configure those drivers if you need a fully offline install.
