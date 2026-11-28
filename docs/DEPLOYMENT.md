# Deployment

Crom targets shared cPanel-style hosting: PHP 8.2+, no Node on the server, no required queue workers.

## cPanel step by step

1. **Upload / clone** the Laravel app (Git deploy preferred: clone into e.g. `~/apps/mysite`).
2. **PHP**: select 8.2+ with `fileinfo`, `mbstring`, `gd`, `intl`, `zip`, and a PDO driver.
3. **Composer**: `composer install --no-dev -o` on the host (or build locally and sync `vendor/` if Composer is unavailable).
4. **Environment**: copy `.env.example` → `.env`, set `APP_KEY`, `APP_URL` (HTTPS), `APP_DEBUG=false`, `APP_ENV=production`.
5. **Document root** must point at `/public`:
   - cPanel → Domains → Document Root → `…/public`, **or**
   - Keep the app at the account root and use the **root `.htaccess`** that rewrites into `public/` (Crom’s installer expects this layout).
6. **Permissions**: `storage/` and `bootstrap/cache/` writable by the web user (`775` or as your host documents).
7. **Storage link**: `php artisan storage:link`. If the host forbids symlinks, copy or alias `storage/app/public` to `public/storage`, or serve assets from a dedicated disk.
8. **Install Crom**: `php artisan crom:install` (then create the first user if prompted).
9. **Cron** (required for schedules; features still have manual/lazy fallbacks):

   ```
   * * * * * php /home/USER/path/to/artisan schedule:run >> /dev/null 2>&1
   ```

10. **Caches** (production): `php artisan config:cache && php artisan route:cache && php artisan view:cache`.
11. **Static cache (optional)**: set strategy `file`, run `php artisan crom:static:install` so `public/.htaccess` contains the `# CROM STATIC` rewrite block.
12. **Verify**: `php artisan crom:doctor` (exit 0) and open `/crom`.

Never put `.env` inside `public/`. Backups default to `storage/crom/backups` (outside the web root).

## Git integration

Optional content versioning for file-driven installs (`crom.git`, M32).

### Enable

1. Ensure the host allows `proc_open` and a `git` binary (`which git`). If either is missing, Crom disables Git and shows why under **Tools → Git**.
2. Initialize a Git repo at the app root (or set `CROM_GIT_PATH` / `crom.git.path`).
3. Turn on Git: `CROM_GIT=true` in `.env`, or **Settings → Advanced → Enable Git integration** (`.env` wins and locks the toggle).
4. Tracked paths (relative to the repo root) default to:

   - `content`
   - `resources/blueprints`
   - `resources/fieldsets`
   - `config/crom.php`
   - `content/sites.yaml`
   - `content/settings`

   Never commit `.env`, `storage/`, `vendor/`, caches, static-cache HTML, or uploads outside those paths. Crom refuses to stage files matching secret patterns (`.env*`, `*.key`, `credentials`, …).

### Behaviour

- Saves queue a commit; it runs in a **terminating callback** after the HTTP response (batched per request). Failures are logged and shown in the CP — never to visitors, and never blocking the save.
- Message template (default `{action} {type} "{title}" by {user}`) is configurable in Advanced / `crom.git.message`.
- Author: CP user by default, or fixed `crom.git.user.name` / `email`.
- **Auto-push** is off by default (`CROM_GIT_AUTO_PUSH` / Advanced). Before every push Crom fetches and rebases onto the remote branch. On conflict it **aborts the rebase**, keeps the local commit, leaves the repo clean (no conflicted/detached HEAD), and records a CP warning with next steps.
- Optional `crom.git.content_branch` (e.g. `content`) pushes content commits to a separate remote branch so developers can push code to `main` without fighting content history.
- Pull from the CP is **fast-forward only**.
- A file lock prevents two requests from running Git at once.

### Database content

Git only tracks files. If entries/globals/navigation/etc. use the database driver, **Tools → Git** explains that and suggests the files driver or `php artisan crom:export-to-files`.

### Revisions vs Git

Entry revisions / working copies (M25) are independent. Git is optional history for the whole content tree; revisions are per-entry editorial history inside Crom.

## Cron, backups & health

Cron remains useful for scheduled publishing, SEO health scans, and backups:

```
* * * * * php /home/USER/path/artisan schedule:run >> /dev/null 2>&1
```

Scheduled backups (`crom.backups.schedule`, default daily) run through that line. You can also use Tools → Backups → **Back up now**, or `php artisan crom:backup`.

`php artisan crom:doctor` (or Tools → Health) reports pass/warn/fail with fix hints. Non-zero exit when anything fails; `--json` for deploy scripts. See `docs/IMPORT.md` and `docs/SECURITY.md`.
