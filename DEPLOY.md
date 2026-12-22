# ecatalogue — Hostinger Deployment Guide

A complete, production-ready digital-catalogue platform in **PHP 8 + MySQL**, designed to run on Hostinger Business / Cloud hosting. Each business gets its own subdomain (e.g. `mridaart.ecatelogue.in`) and logs into a shared dashboard on the main domain to manage its catalogue.

---

## 0. What you'll end up with

```
ecatelogue.in                 → marketing landing + /login + /register + /business/
mridaart.ecatelogue.in        → Mridaart's public storefront (auto-routed)
priyafashion.ecatelogue.in    → another vendor's storefront
anyname.ecatelogue.in         → 404 store page if no vendor owns that slug
```

* One `public_html` folder serves every vendor.
* Vendor auth is session-based (scoped to `.ecatelogue.in` so cookies work across subdomains).
* Every order is saved in the seller's order book and also goes out through a WhatsApp link. Customers pay the seller directly by UPI or cash, so no payment gateway is needed.

---

## 1. Pre-flight checklist on Hostinger

1. **Domain.** Point `ecatelogue.in` to the same hosting account (hPanel → Domains → Add website).
2. **Wildcard subdomain.** hPanel → Subdomains → *Create subdomain* → enter `*` as the subdomain, pick your root domain, **leave the document root set to `public_html`** (the default). This is what makes every `<anything>.ecatelogue.in` resolve to the same folder.
3. **Wildcard SSL.** hPanel → SSL → ensure "SSL for subdomains" / wildcard certificate is ENABLED. Hostinger Business plan supports this with Let's Encrypt. If it isn't offered automatically, submit a support ticket asking them to enable a wildcard cert — it's a one-click for their support team.
4. **PHP 8.2 or newer.** hPanel → Advanced → PHP Configuration → select PHP 8.2+, enable: `pdo_mysql`, `mbstring`, `gd`, `fileinfo`, `session`, `openssl`.

---

## 2. Create the database

1. hPanel → Databases → MySQL Databases.
2. Click **Create new database**. Note the values — you'll paste them into `includes/config.php`.
   * Database name: e.g. `u123456789_ecatalogue`
   * User: e.g. `u123456789_ec`
   * Password: generate a strong one and save it in a password manager.
3. After uploading the files (§4) and editing config (§3), apply the schema by visiting the migration runner — see §4a below. (Schema is now managed by `sql/migrations/*.sql` + `public_html/migrate.php`, not the legacy `sql/schema.sql` import.)

---

## 3. Configure the app

Edit `public_html/includes/config.php`:

```php
'apex_domain' => 'ecatelogue.in',    // your actual apex
'db' => [
    'host' => 'localhost',
    'name' => 'u123456789_ecatalogue',
    'user' => 'u123456789_ec',
    'pass' => 'YOUR_STRONG_PASSWORD',
    'charset' => 'utf8mb4',
],
'debug' => false,   // keep false in production
```

If your apex is different (say `mycatalogue.com`), also open `public_html/.htaccess` and change this line:

```
RewriteCond %{HTTP_HOST} ^(?!www\.)([a-z0-9][a-z0-9\-]*)\.ecatelogue\.in$ [NC]
```

to match your apex (regex-escape the dots — e.g. `^(?!www\.)([a-z0-9][a-z0-9\-]*)\.mycatalogue\.com$`).

---

## 4. Upload the files

**Option A — File Manager (simplest).**
1. Zip the **contents of `public_html/`** (not the folder itself).
2. hPanel → File Manager → open `public_html` → Upload → the zip → right-click → Extract.
3. Confirm: your URL root now contains `index.php`, `.htaccess`, `includes/`, `business/`, `store/`, `assets/`, `uploads/`.

**Option B — SFTP / FTP.**
1. hPanel → Advanced → FTP Accounts → create one (or use the default).
2. Use FileZilla / WinSCP to sync local `public_html/` → remote `public_html/`.

**Permissions.** Make sure `public_html/uploads/` is writable (File Manager → right-click → Change Permissions → `755`; if uploads fail, try `775`).

## 4b. Updating a site that is already live

1. Back up first: hPanel → Files → Backups, and export the database.
2. Upload `public_html/`, but **keep the live** `includes/config.php` and `uploads/`.
3. In the live `config.php`, set `'max_upload_mb' => 15`.
4. Upload `sql/migrations/` next to `public_html/` and run the migrations (§4a) straight away. The new code needs `0003_orders_and_selling.sql`.
5. Check that a folder called `storage/` can be created next to `public_html/`. Logins are kept there, so everyone has to log in once more after the update.

## 4a. Apply database migrations

1. In `includes/config.php`, set `'migration_token' => '<long-random-string>'` (generate a fresh one — this is a single-use shared secret you'll throw away after).
2. Visit `https://yourdomain.in/migrate.php?token=<that-token>` once. You should see `Done. Applied: N`.
3. After confirming, change `'migration_token'` back to `''` (or leave it set; the endpoint always requires the token to match). Future schema changes: drop a new `sql/migrations/NNNN_*.sql`, set the token again, hit the URL, unset.

If you prefer SSH/CLI: `php public_html/migrate.php` works without the token.

---

## 5. Smoke-test

1. Visit `https://ecatelogue.in` → the marketing landing should render.
2. `/register` → create a test vendor named e.g. "Mridaart" → you're redirected to the dashboard.
3. Dashboard → **Products → Add Product** → fill a name, price, and upload a photo → Save.
4. Dashboard → **Share Store** → copy the link `https://mridaart.ecatelogue.in`.
5. Open that link in an incognito tab → public storefront renders your product → click "Add to bag" → fill in the address → place the order. It appears under Dashboard → **Orders**, and the green button opens WhatsApp with the message ready.
6. Logout → `/login` → log in again as the vendor.

If step 4 shows "Store not found", wildcard DNS/SSL isn't active yet — wait 5-10 min and re-check, or verify step 1.2 / 1.3 above.

---

## 6. Creating the first real vendor (Mridaart)

You have two equivalent paths:

**Self-serve (recommended).**  Send the owner to `https://ecatelogue.in/register`. They enter store name, email, WhatsApp, password. On submit, a slug is auto-derived from the store name (e.g. "Mridaart" → `mridaart`), so `mridaart.ecatelogue.in` is live instantly.

**Admin pre-create.** Via phpMyAdmin → `vendors` table → Insert row. Set `slug`, `name`, `email`, `phone`, `password_hash` (use PHP to generate: `php -r 'echo password_hash("their-password", PASSWORD_DEFAULT);'`).

---

## 7. Day-to-day usage (what Mridaart sees)

1. Log in at `https://ecatelogue.in/login`.
2. Dashboard opens (Home → Products → Categories → Settings → Share Store).
3. Add/edit/delete products (photos, price, MRP, sizes, stock).
4. Preview Store opens their public subdomain in a new tab.
5. Share Store shows QR + link + WhatsApp share button.
6. Customers browse `mridaart.ecatelogue.in`, add to cart, click **Order on WhatsApp**.

---

## 8. Security notes worth reading

* Passwords are hashed with `password_hash` (bcrypt by default).
* Every form uses a CSRF token (`_csrf`) validated by `csrf_check()`.
* Uploaded files are validated by MIME (`getimagesize`) and a whitelist of extensions; `uploads/.htaccess` disables script execution in that folder.
* `config.php` is blocked from direct access by `.htaccess`.
* HTTPS is enforced by redirect.
* Sessions are scoped to `.ecatelogue.in` so cookies work on subdomains. They use `HttpOnly`, `Secure`, `SameSite=Lax`.

---

## 9. Backups & maintenance

* hPanel → Files → Backups: enable **automatic backups** (Business plan has this).
* Periodically export your database from phpMyAdmin (Export → Quick → SQL → Go).
* Uploaded photos live in `public_html/uploads/` — include this folder in backups.

---

## 10. Extending (next steps you may want later)

* **Email notifications** on new orders: swap the WhatsApp flow for a `mail()` / SMTP call on a checkout POST.
* **Payment gateway:** add Razorpay or similar for cards. UPI to the seller's own ID is already built in.
* **Analytics:** drop a Google Analytics or Plausible snippet into `includes/layout-dashboard.php` and `store/index.php`.
* **Custom domain per vendor (premium tier):** add a `custom_domain` column to `vendors` and extend `detect_vendor()` to match on `HTTP_HOST` directly.

---

## 11. Repo map

```
public_html/
├── .htaccess                 # subdomain routing + HTTPS + caching
├── index.php                 # apex landing  or  subdomain → store/index.php
├── login.php / register.php / logout.php
├── assets/
│   ├── css/style.css         # all visual tokens from the handoff
│   └── js/app.js
├── business/                 # authenticated dashboard
│   ├── index.php             # dashboard home (stats, quick actions, recent)
│   ├── products.php          # list + delete
│   ├── product-edit.php      # add / edit with image upload
│   ├── categories.php
│   ├── settings.php
│   ├── orders.php, order.php # order book, packing slip
│   ├── offers.php            # coupons
│   ├── catalogue-pdf.php     # printable catalogue
│   ├── upload.php            # one photo at a time
│   └── share.php             # link, QR, poster, ready texts
├── store/
│   ├── index.php             # storefront routes
│   ├── actions.php           # bag, coupon, checkout
│   └── views/                # home, product, bag, order page
├── includes/
│   ├── config.php            # ← edit this after upload
│   ├── db.php                # PDO + session bootstrap
│   ├── auth.php              # login / register / session helpers
│   ├── helpers.php           # csrf, slugify, uploads, product queries
│   ├── icons.php             # inline SVG icons (matches design tokens)
│   └── layout-dashboard.php  # shared dashboard chrome
└── uploads/
    ├── .htaccess             # blocks script execution
    ├── products/
    ├── logos/
    └── banners/

sql/
└── migrations/               # applied by migrate.php (§4a)
```
