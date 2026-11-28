# Site settings

CP → **Settings** centralizes site configuration (M29b). Super admins see every tab; others need `settings` or `settings.{tab}.edit`. **Advanced** is super-admin only.

| Tab | Storage | Notes |
|---|---|---|
| General | `settings` global | `{{ settings:site_name }}`, logos, contact, social, timezone… Localizable: tagline, address. |
| Sites | `content/sites.yaml` or DB bag `sites` | Only when `crom.sites` is `null`. Otherwise config is read-only. |
| SEO | `seo` global | Same handle/data; `/crom/globals/seo` redirects here. |
| Email | `content/settings/email.yaml` | From name/address override `mail.from` at runtime. Secrets stay in `.env`. |
| Maintenance | `content/settings/maintenance.yaml` | 503 + `Retry-After`; CP and logged-in CP users never blocked. |
| Control panel | `content/settings/cp.yaml` | Name, logo, accent (contrast-checked), login background, hide branding. |
| Advanced | `content/settings/advanced.yaml` | Static cache / API / GraphQL / revisions / search auto-update / Git toggles (remote, branch, content branch, message). Env wins when set (`CROM_GIT`, `CROM_GIT_AUTO_*`, …). |

Storage driver: `crom.storage.settings` (falls back to `crom.storage.default`). Install seeds defaults; existing installs fill General lazily from the current globals / `crom.site`.

Every save dispatches `SettingsSaved`. Public-facing changes flush the static cache. Cheap revision snapshots land under `storage/crom/revisions/settings/` when revisions are enabled.

Site name / logo / favicon from General feed SEO tags, JSON-LD Organization, `/site.webmanifest`, outbound mail from-name, and the CP chrome.
