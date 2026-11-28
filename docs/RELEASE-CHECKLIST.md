# Crom public release checklist

Owner actions you must do; agent-prepared items are checked.

## Already prepared in this repo (`/Users/cedricchetty/Documents/cms/Crom`)

- [x] Package source synced from `packages/crom` at **1.0.1**
- [x] MIT `LICENSE` + SPDX in `composer.json`
- [x] `THIRD_PARTY_NOTICES.md`, `PRIVACY.md`, public `SECURITY.md`
- [x] `CONTRIBUTING.md`, `CODE_OF_CONDUCT.md`, issue + PR templates
- [x] GitHub Actions: Pest matrix, Pint, `composer audit`, tag → Release
- [x] Dependabot for Composer + Actions
- [x] `.gitattributes` `export-ignore` for tests/CI/dev assets
- [x] User docs under `docs/` (internal agent specs / REVIEW kept out)
- [x] `CHANGELOG.md` Keep a Changelog style with 1.0.1 security notes
- [x] Launch drafts under `docs/launch/`

## Decisions still needed from you

- [x] GitHub remote detected: `https://github.com/cedricchetty/Crom.git` (composer homepage/support updated).
- [ ] Confirm **author** email on Packagist (currently `cedricchetty25@gmail.com`).
- [ ] Domain for docs/marketing (optional for first tag).
- [ ] Docs site: VitePress on GitHub Pages *(recommended)* vs Crom dogfood on cPanel.
- [ ] Packagist vendor `crom` — confirm you can claim `crom/crom` (or change package name).

## Manual steps (in order)

### 1. GitHub repository

```bash
cd /Users/cedricchetty/Documents/cms/Crom
git push -u origin main
git tag v1.0.1
git push origin v1.0.1
```

Enable: Issues, Discussions (optional), **Private vulnerability reporting**  
(Settings → Code security → Private vulnerability reporting).

### 2. Packagist

1. https://packagist.org/packages/submit — submit `https://github.com/OWNER/crom`
2. Package name must be `crom/crom` (matches `composer.json`)
3. Add Packagist GitHub Service / webhook so tags auto-update

### 3. Starter + optional follow-ups

- [x] **`crom/starter`** prepared at `/Users/cedricchetty/Documents/cms/crom-starter`
  - Create GitHub repo `cedricchetty/crom-starter`, push, submit Packagist as `crom/starter`
  - Requires `crom/crom` on Packagist first (or temporarily use a VCS repository)
- [ ] `crom/example-addon` — split from `packages/crom-example-addon`

### 4. Docs site (after domain / Pages decision)

- VitePress: new `crom/docs` or `/docs` site from the markdown here; enable GitHub Pages.
- Or deploy a Crom site on cPanel that renders the same markdown.

### 5. First announcement

Use drafts in `docs/launch/` after the Packagist packages resolve:

```bash
composer create-project crom/starter my-site
```

### 6. Post-publish smoke

- Fresh Laravel 12 app → require package → `crom:install` → login → `crom:doctor`
- Confirm GitHub Release notes for `v1.0.1` look correct
