<?php
// ─── Ecatalogue — Shared helpers ────────────────────────────────
// Generic utilities only — escaping, formatting, CSRF, slug, uploads,
// vendor-from-host routing. NO tenant data CRUD here. All vendor-scoped
// queries live in includes/repo.php; vendor identity in includes/auth.php.
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/repo.php';

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function fmt_inr($n): string { return '₹' . number_format((float)$n, 0, '.', ','); }

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_field(): string {
    return '<input type="hidden" name="_csrf" value="' . csrf_token() . '">';
}
function csrf_check(): void {
    if (($_POST['_csrf'] ?? '') !== ($_SESSION['csrf'] ?? 'x')) {
        http_response_code(419);
        exit('Session expired. Please reload the page.');
    }
}

function slugify(string $s): string {
    $s = strtolower(trim($s));
    $s = preg_replace('~[^a-z0-9]+~', '-', $s);
    return trim($s, '-') ?: 'store';
}

function unique_slug(string $base): string {
    $base = slugify($base);
    $slug = $base; $i = 1;
    $st = db()->prepare('SELECT 1 FROM vendors WHERE slug = ?');
    while (true) {
        $st->execute([$slug]);
        if (!$st->fetchColumn()) return $slug;
        $slug = $base . '-' . (++$i);
    }
}

// Pull vendor from subdomain OR ?store= fallback.
//
// On Hostinger shared hosting we sit behind Cloudflare, which rewrites the
// Host header to the apex (so LiteSpeed routes to public_html) and passes
// the customer-visible subdomain in X-Original-Host. Prefer that header when
// present so vendor detection still keys off the real subdomain.
function detect_vendor(): ?array {
    $apex = cfg('apex_domain');
    $host = $_SERVER['HTTP_X_ORIGINAL_HOST'] ?? $_SERVER['HTTP_HOST'] ?? '';
    $host = preg_replace('~:\d+$~', '', $host);

    $slug = null;
    if ($host && $apex && str_ends_with($host, '.' . $apex)) {
        $sub = substr($host, 0, -strlen('.' . $apex));
        if ($sub && !in_array($sub, ['www', 'admin', 'app', 'api'], true)) {
            $slug = $sub;
        }
    }
    // Fallback for local testing without wildcard DNS
    if (!$slug && !empty($_GET['store'])) $slug = preg_replace('~[^a-z0-9\-]~', '', strtolower($_GET['store']));

    if (!$slug) return null;
    $st = db()->prepare('SELECT * FROM vendors WHERE slug = ? AND is_active = 1 LIMIT 1');
    $st->execute([$slug]);
    $v = $st->fetch();
    return $v ?: null;
}

function is_main_domain(): bool {
    $apex = cfg('apex_domain');
    $raw  = $_SERVER['HTTP_X_ORIGINAL_HOST'] ?? $_SERVER['HTTP_HOST'] ?? '';
    $host = preg_replace('~:\d+$~', '', $raw);
    return $host === $apex || $host === 'www.' . $apex || $host === '' || $host === 'localhost';
}

function redirect(string $url): void { header('Location: ' . $url); exit; }

// Render the shared image placeholder used in grids / detail (matches design stripes).
function stripe_bg(string $color, int $deg = 45): string {
    return "background: {$color}; background-image: repeating-linear-gradient({$deg}deg,transparent,transparent 10px,rgba(255,255,255,.18) 10px,rgba(255,255,255,.18) 20px);";
}

// Save uploaded image file; return its public relative URL, or null on fail.
function save_upload(array $file, string $subdir): ?string {
    if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) return null;
    $max = (int)cfg('max_upload_mb') * 1024 * 1024;
    if ($file['size'] > $max) return null;
    $info = @getimagesize($file['tmp_name']);
    if (!$info) return null;
    $ext = match($info['mime']) {
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
        default      => null,
    };
    if (!$ext) return null;
    $dir = rtrim(cfg('upload_dir'), '/\\') . '/' . trim($subdir, '/');
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $name = bin2hex(random_bytes(8)) . '.' . $ext;
    $dest = $dir . '/' . $name;
    if (!move_uploaded_file($file['tmp_name'], $dest)) return null;
    return cfg('upload_url') . '/' . trim($subdir, '/') . '/' . $name;
}

function first_image_or_placeholder(array $product): string {
    if (!empty($product['images'][0]['path'])) return $product['images'][0]['path'];
    return ''; // caller will show stripe placeholder
}

function vendor_url(array $vendor): string {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    return $scheme . '://' . $vendor['slug'] . '.' . cfg('apex_domain');
}

// Return a path under /assets/ with a ?v=<mtime> query string so browsers
// pick up new deploys without requiring a hard refresh.
function asset(string $path): string {
    $path = '/' . ltrim($path, '/');
    $abs  = __DIR__ . '/..' . $path;
    $v    = is_file($abs) ? filemtime($abs) : time();
    return $path . '?v=' . $v;
}
