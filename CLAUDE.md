# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Stack & layout

PHP 8.2 + MySQL/MariaDB, no framework, no build step, no package manager. The entire runnable app lives under `public_html/` and is deployed by copying that folder to Hostinger's `public_html`. `sql/schema.sql` is imported once via phpMyAdmin. `DEPLOY.md` is the authoritative deployment reference; `_design/` and the empty `ECatelogue/` dir are handoff/design scratch.

Local dev: this repo sits in a Laragon tree (`c:\laragon\www\ecatelogue`), but Laragon serves from the repo root, not `public_html/`. To test locally, point a vhost at `public_html/` or open `public_html/index.php` through Laragon. There is no test suite, linter, or build command — edit PHP and reload.

## Architecture

**Single-folder multi-tenant router.** One `public_html/` serves the apex marketing site, the authenticated dashboard, *and* every vendor's public storefront. Tenant selection happens in two places:

1. [public_html/.htaccess](public_html/.htaccess) — any `<slug>.<apex>` host (except `www`) is rewritten to `store/index.php`. The apex regex is hardcoded to `ecatelogue\.in` and must be edited if the apex changes (see DEPLOY.md §3).
2. [public_html/includes/helpers.php](public_html/includes/helpers.php) — `detect_vendor()` parses `HTTP_HOST`, strips the apex suffix, and loads the vendor row. It also honors a `?store=<slug>` query fallback for environments without wildcard DNS (use this for local testing).

[public_html/index.php](public_html/index.php) is the apex router: if `detect_vendor()` returns a vendor, it delegates to `store/index.php`; otherwise it renders the marketing landing. `store/index.php` is the entire customer-facing storefront (grid + detail + cart + WhatsApp checkout) in one file. `business/` is the authenticated dashboard; each page is standalone and includes `layout-dashboard.php` for chrome.

**Cookie/session scope.** Sessions are bound to `.<apex_domain>` in [includes/db.php](public_html/includes/db.php) so the same login works on the apex (dashboard) and every subdomain. Changing `apex_domain` in config.php is *not* enough — the `.htaccess` regex must match.

**Config bootstrap.** `includes/db.php` loads `config.php` into a global `$CFG`, starts the session, and defines `db()` (lazy PDO) and `cfg($key)`. Every entry point requires `includes/helpers.php`, which requires `db.php`. The `EC_BOOTED` guard ensures this is idempotent.

**Uploads.** `save_upload()` validates by `getimagesize()` MIME (not extension), writes under `public_html/uploads/<subdir>/`, and returns a public URL. `uploads/.htaccess` disables PHP execution in that tree — preserve this when adding upload paths.

**Data model** (see [sql/migrations/](sql/migrations/)): `vendors` (1) → `categories`, `products` (N); `products` (1) → `product_images`, `product_variants` (N). Products carry `sizes_csv` and `types_csv` — comma-separated option lists that the storefront/admin parse into `sizes[]` and `types[]`. `product_variants` holds the **(size × type) price matrix**: one row per enabled combination, with its own price/mrp/in_stock. Missing combos are "not available." When a product has ≥1 variant row the storefront uses variant-driven pricing; with none it falls back to the base `products.price` and behaves as a flat-price product. Cart keys are `pid|size|type` so a product in two variants counts as two lines. There are no orders/customers tables — checkout is a `wa.me` deep link, no server-side order record.

## Tenant isolation (hard rule)

Every query against `products`, `categories`, or `product_images` MUST live in [public_html/includes/repo.php](public_html/includes/repo.php) and take `$vendorId` as the first argument. Page files in `business/` and `store/` MUST go through these helpers — never inline a query on a tenant table. Vendor-identity queries on `vendors` may live in [includes/auth.php](public_html/includes/auth.php) or [includes/helpers.php](public_html/includes/helpers.php) (for routing/slug helpers) but tenant-data queries are repo-only.

[tools/check-tenant-isolation.php](tools/check-tenant-isolation.php) enforces this — run it after any change that touches DB code:
```
php tools/check-tenant-isolation.php
```
It tokenizes every PHP file, scans string literals for forbidden table references, and exits non-zero on any violation. Wire it into pre-commit / CI before this codebase has more than one developer.

## Database migrations

Schema changes go in [sql/migrations/NNNN_name.sql](sql/migrations/) — never edit `sql/schema.sql` (it's a deprecated single-file snapshot). Each migration must be self-idempotent (`IF NOT EXISTS` / `IF EXISTS`) because MySQL DDL implicitly commits, so a partial failure can't be rolled back.

Apply migrations via [public_html/migrate.php](public_html/migrate.php):
- **Local / CLI**: `php public_html/migrate.php`
- **Production / web**: set `cfg('migration_token')` in [config.php](public_html/includes/config.php) to a long random string, then visit `https://yourdomain/migrate.php?token=…`

The runner records each applied filename in `schema_migrations`. Re-running is a no-op.

## Conventions worth knowing

- Every form POST must include `csrf_field()` and every handler must call `csrf_check()` before mutating state.
- Output escaping goes through `h()`; prices through `fmt_inr()`.
- New vendor slugs go through `unique_slug()` (slugify + collision suffix).
- Icons come from `ico($name, $size, $color)` in [includes/icons.php](public_html/includes/icons.php), which mirrors the handoff's `ICON_PATHS`. Add new icons there rather than inlining SVG.
- Design tokens (accent `#4F76D8`, bg `#F7F9FF`, nav `#1B2348`, DM Sans, 18px radius) are set in [assets/css/style.css](public_html/assets/css/style.css); per-vendor `accent_color` overrides `--accent` at runtime on the storefront.
- Pretty URLs (`/login`, `/register`, `/logout`, `/dashboard`) are `.htaccess` rewrites, not a router — adding a new top-level route means adding a `RewriteRule` and a matching `.php` file.

## Gotchas

- `public_html/api/` and `public_html/ECatelogue/` exist but are empty — not dead code to delete without checking with the user first.
- `public_html/uploads.zip` is a deploy artifact, not source.
- The seed vendor row in `schema.sql` has a bcrypt hash for password `demo1234`; delete it before going live (DEPLOY.md §2).
- HTTPS is force-redirected by `.htaccess` except when `HTTP_HOST` is `localhost`. If you test under a different local hostname (e.g. `ecatelogue.test`), you'll get redirected to https and need a local cert or a temporary rule tweak.
