# Security

## Threat model (summary)

Crom targets shared hosting and small teams. Attackers may:

- probe the control panel without credentials;
- attempt path traversal through asset/folder handles;
- upload executable or scripted files (PHP, SVG with JS);
- abuse public forms, search, or the API;
- scrape drafts via REST/GraphQL;
- inject spreadsheet formulas via CSV exports.

Crom does **not** assume a multi-tenant SaaS isolator. Host OS hardening, HTTPS termination, and database credentials remain the operator’s job.

## What is protected

| Area | Protection |
|---|---|
| CP routes | Session auth (`crom.auth`) + permission checks; guests redirected |
| Livewire | Persistent `Authenticate` middleware; per-action abilities |
| REST / GraphQL | Bearer tokens with resource abilities; drafts never public |
| Uploads | Extension + MIME checks; forbidden executables; SVG sanitised when allowed |
| Paths | `Files::safeRelative` / `safeHandle`; zip-slip rejection |
| CSRF | Laravel `web` middleware on every CP mutating route |
| Rate limits | Login, password reset, forms (`crom-forms`), API/GraphQL (`crom-api`) |
| Headers | CP: `X-Frame-Options`, CSP `frame-ancestors`, `nosniff`, `Referrer-Policy` |
| Cookies | `httpOnly`, `SameSite=lax`, `secure` when `APP_URL` is HTTPS |
| Mass assignment | Resources write only blueprint field handles |

## How to report

Email security concerns to the project maintainers (see the repository owner). Please include steps to reproduce and avoid public disclosure until a fix ships.

## Backups and exports

Content backups and zip exports include the on-disk content tree. With the file user driver that means `content/users/*.yaml` files containing **password hashes**. Treat download links and backup storage as secrets: restrict the `backups` / `import` permissions, keep backup directories outside the web root, and rotate credentials if a backup leaks.

SVG uploads are **not** in the default asset allow-list. If you enable `svg`, Crom applies best-effort sanitization; prefer converting logos to PNG/WebP instead.

API tokens must be sent as `Authorization: Bearer …`. Query-string `?api_token=` is off by default (`CROM_API_ACCEPT_QUERY_TOKEN`); enabling it can leak tokens into access logs and Referer headers.

## Operator checklist

1. `APP_DEBUG=false` in production.
2. Document root → `/public` (or keep the root `.htaccess`).
3. Run `php artisan crom:doctor` after deploy.
4. Keep Laravel / Symfony up to date (`composer audit`).
5. Prefer HTTPS and a strong `APP_KEY`.
6. Protect backup downloads and storage; assume they contain password hashes.
