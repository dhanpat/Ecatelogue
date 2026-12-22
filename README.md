# ecatalogue — Digital Catalogue Platform

A complete PHP 8 + MySQL implementation of the "Ecatalogue v2" design from Claude Design, ready to drop into a Hostinger Business plan.

## What it is

* **Main domain** (`ecatelogue.in`) — marketing landing, vendor signup/login, shared business dashboard.
* **Vendor subdomain** (e.g. `mridaart.ecatelogue.in`) — that vendor's shop: products with sizes and prices, bag, coupons, checkout, an order page with a UPI code, and the order sent on WhatsApp.
* **Business dashboard** — products with multi-photo upload, order book, payment status, packing slips, coupons, delivery rules, PDF catalogue, QR poster and store visits.

## Folder map

```
public_html/   ← upload this whole folder to Hostinger's public_html
sql/migrations/ ← applied by public_html/migrate.php
DEPLOY.md      ← full step-by-step deployment guide (read this)
```

## Quick start

1. **Hostinger:** create the domain, add `*` wildcard subdomain → `public_html`, enable wildcard SSL.
2. **Database:** create one in hPanel. The tables are made by `migrate.php` (DEPLOY.md §4a).
3. **Configure:** edit `public_html/includes/config.php` with your DB credentials and apex domain.
4. **Upload:** copy the contents of `public_html/` to Hostinger's `public_html/`.
5. **Visit:** `https://yourdomain.in` → register → add products → share `https://yourslug.yourdomain.in`.

Full instructions, troubleshooting, and security notes live in **[DEPLOY.md](./DEPLOY.md)**.

## Design fidelity

The design tokens (`--accent: #4F76D8`, `--bg: #F7F9FF`, `--nav-bg: #1B2348`, DM Sans, the 18px border-radius card system, the stripe pattern image placeholders, the green WhatsApp CTA, the hero gradients) are all lifted directly from the handoff's `ec2-shared.jsx` / `ec2-dashboard.jsx` / `ec2-storefront.jsx` and applied in `public_html/assets/css/style.css`. Icons (`includes/icons.php`) reuse the exact SVG paths from the handoff's `ICON_PATHS` map.

## Tech choices & why

| Concern | Choice | Why |
|---|---|---|
| Server lang | PHP 8.2 | Hostinger's default stack; zero-config deploy |
| DB | MySQL / MariaDB | Included on every Hostinger plan |
| Auth | Sessions + bcrypt | Simple, secure, no extra dependencies |
| Routing | Apache rewrites + `detect_vendor()` | Works identically on Hostinger's LiteSpeed |
| Images | Local filesystem under `/uploads/` | No S3 setup required; Hostinger's SSD storage is fast |
| Orders | Saved in MySQL, sent on WhatsApp | The seller keeps a record even if the message is never sent |

## What you get without writing more code

* Pixel-faithful storefront + dashboard UI on desktop and mobile
* Vendor signup → their subdomain is live within seconds (slugified from store name)
* CSRF-protected forms, hashed passwords, scoped cookies across subdomains
* Wildcard-SSL-ready, HTTPS enforced, gzip + browser caching via `.htaccess`
* Script execution disabled inside `/uploads/`, sensitive files denied
* Per-vendor brand colour (picker in Settings; applied to the storefront automatically)
* QR code generator for offline sharing (prints on visiting cards etc.)
