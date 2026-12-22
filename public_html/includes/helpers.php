<?php
// ─── Ecatalogue — Shared helpers ────────────────────────────────
// Generic utilities only — escaping, formatting, CSRF, slug, uploads,
// vendor-from-host routing. NO tenant data CRUD here. All vendor-scoped
// queries live in includes/repo.php; vendor identity in includes/auth.php.
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/repo.php';

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
// Indian digit grouping: 1,50,000
function fmt_inr($n): string {
    $s = number_format((float)$n, 0, '.', '');
    return '₹' . preg_replace('~\B(?=(\d\d)*\d{3}$)~', ',', $s);
}
// Link to the showcase store, or null when it has not been created here.
function sample_store_url(): ?string {
    static $url = false;
    if ($url === false) {
        $st = db()->prepare('SELECT * FROM vendors WHERE slug = ? AND is_active = 1');
        $st->execute([SAMPLE_STORE]);
        $url = ($v = $st->fetch()) ? vendor_url($v) . '/' : null;
    }
    return $url;
}
// 10 digits, or null. Accepts +91, 91 and a leading 0; refuses numbers that can't exist.
function clean_phone(?string $s): ?string {
    $d = preg_replace('~\D~', '', (string)$s);
    if (strlen($d) === 12 && str_starts_with($d, '91')) $d = substr($d, 2);
    if (strlen($d) === 11 && $d[0] === '0') $d = substr($d, 1);
    return preg_match('~^[1-9]\d{9}$~', $d) && !preg_match('~^(\d)\1{9}$~', $d) ? $d : null;
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_field(): string {
    return '<input type="hidden" name="_csrf" value="' . csrf_token() . '">';
}
function csrf_ok(): bool {
    $want = (string)($_SESSION['csrf'] ?? '');
    return $want !== '' && hash_equals($want, (string)($_POST['_csrf'] ?? ''));
}
function csrf_check(): void {
    if (csrf_ok()) return;
    // PHP empties $_POST when the body is over post_max_size. Say that,
    // instead of blaming the session.
    $too_big = !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
    http_response_code($too_big ? 413 : 419);
    exit($too_big
        ? 'Those files are too large to send together. Go back and add fewer photos at a time.'
        : 'This page was open for a long time and has expired. Go back, reload it and try again.');
}

// Only ever redirect to a path on this site.
function safe_next(?string $url, string $fallback = '/'): string {
    return ($url && preg_match('~^/(?![/\\\\])[^\r\n]*$~', $url)) ? $url : $fallback;
}

// The showcase store. It is labelled as a sample and never shows a real UPI code.
const SAMPLE_STORE = 'neelbagh';
const RESERVED_SLUGS = ['www', 'admin', 'app', 'api', 'mail', 'ftp', 'webmail', 'cpanel', 'smtp', 'imap', 'pop', 'ns1', 'ns2'];

function slugify(string $s): string {
    $s = strtolower(trim($s));
    $s = preg_replace('~[^a-z0-9]+~', '-', $s);
    return trim(substr(trim($s, '-'), 0, 50), '-') ?: 'store';
}

function unique_slug(string $base): string {
    $base = slugify($base);
    $slug = $base; $i = 1;
    // These hosts are never routed to a store.
    if (in_array($base, RESERVED_SLUGS, true)) { $base .= '-store'; $slug = $base; }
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

// ── Images ─────────────────────────────────────────────────────

const PHOTO_EDGE = 1600;  // longest side of a stored photo
const THUMB_EDGE = 560;   // longest side of its "_t" thumbnail

// Validate, straighten, shrink and store one uploaded image, plus a thumbnail.
// Returns its public URL. Throws RuntimeException with a message that can be
// shown to the seller - an upload must never fail silently.
function store_image(array $file, string $subdir): string {
    $label = '"' . mb_strimwidth(basename((string)($file['name'] ?? 'photo')), 0, 40, '…') . '"';
    $err   = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) throw new RuntimeException("$label is too large for the server.");
    if ($err === UPLOAD_ERR_PARTIAL) throw new RuntimeException("$label only arrived partly. Check your connection and try again.");
    if ($err !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) throw new RuntimeException("$label could not be uploaded. Please try again.");

    $max = (int)cfg('max_upload_mb');
    if ($file['size'] > $max * 1048576) throw new RuntimeException("$label is over {$max} MB. Please choose a smaller photo.");

    $head = (string)file_get_contents($file['tmp_name'], false, null, 0, 32);
    if (preg_match('~ftyp(heic|heix|hevc|mif1|msf1)~', $head)) {
        throw new RuntimeException("$label is an iPhone HEIC photo. On the iPhone choose Settings > Camera > Formats > Most Compatible, or send it to yourself on WhatsApp and upload that copy.");
    }
    $info = @getimagesize($file['tmp_name']);
    $load = [
        'image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng',
        'image/webp' => 'imagecreatefromwebp', 'image/gif' => 'imagecreatefromgif',
    ][$info['mime'] ?? ''] ?? null;
    if (!$load) throw new RuntimeException("$label is not a photo we can read. Use JPG, PNG or WEBP.");
    if ($info[0] * $info[1] > 60000000) throw new RuntimeException("$label has too many megapixels. Please choose a smaller photo.");

    $im = @$load($file['tmp_name']);
    if (!$im) throw new RuntimeException("$label seems to be damaged. Please try another photo.");

    // Phones store portrait shots sideways with a rotation flag.
    if ($info['mime'] === 'image/jpeg' && function_exists('exif_read_data')) {
        $turn = [3 => 180, 6 => -90, 8 => 90][@exif_read_data($file['tmp_name'])['Orientation'] ?? 0] ?? 0;
        if ($turn) $im = imagerotate($im, $turn, 0);
    }

    $dir = rtrim(cfg('upload_dir'), '/\\') . '/' . trim($subdir, '/');
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) throw new RuntimeException('The photo folder is not writable. Please contact support.');
    $name = bin2hex(random_bytes(8));
    $im = fit_image($im, PHOTO_EDGE);
    if (!imagejpeg($im, "$dir/$name.jpg", 84) || !imagejpeg(fit_image($im, THUMB_EDGE), "$dir/{$name}_t.jpg", 78)) {
        @unlink("$dir/$name.jpg");
        throw new RuntimeException("$label could not be saved. Please try again.");
    }
    return cfg('upload_url') . '/' . trim($subdir, '/') . "/$name.jpg";
}

// Scale down to fit $edge and flatten transparency onto white.
function fit_image(GdImage $im, int $edge): GdImage {
    $w = imagesx($im); $h = imagesy($im);
    $k = min(1, $edge / max($w, $h));
    $nw = max(1, (int)round($w * $k)); $nh = max(1, (int)round($h * $k));
    $out = imagecreatetruecolor($nw, $nh);
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    if ($k === 1) imagecopy($out, $im, 0, 0, 0, 0, $w, $h);
    else imagecopyresampled($out, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imageinterlace($out, true);
    return $out;
}

// Photos are uploaded one at a time to uploads/tmp while the seller is still
// filling the form, and only move into place when the product is saved.
function claim_tmp_photo(string $url): ?string {
    if (!isset($_SESSION['tmp_photos'][$url])) return null; // not uploaded by this session
    unset($_SESSION['tmp_photos'][$url]);
    $from = upload_file($url);
    $to   = str_replace('/tmp/', '/products/', $url);
    if (!$from || !is_file($from)) return null;
    @mkdir(dirname(rtrim(cfg('upload_dir'), '/\\') . '/products/x'), 0755, true);
    $dest = str_replace('/tmp/', '/products/', $from);
    if (!@rename($from, $dest)) return null;
    @rename(thumb_name($from), thumb_name($dest));
    return $to;
}

function sweep_tmp_photos(): void {
    foreach (glob(rtrim(cfg('upload_dir'), '/\\') . '/tmp/*.jpg') ?: [] as $f) {
        if (filemtime($f) < time() - 86400) @unlink($f);
    }
}

// Absolute path for a stored upload URL, or null if it isn't one.
function upload_file(string $url): ?string {
    $base = cfg('upload_url') . '/';
    if (!str_starts_with($url, $base) || str_contains($url, '..')) return null;
    return str_replace('\\', '/', rtrim(cfg('upload_dir'), '/\\')) . '/' . substr($url, strlen($base));
}

function delete_upload(string $url): void {
    $f = upload_file($url);
    if (!$f) return;
    if (is_file($f)) @unlink($f);
    if (is_file(thumb_name($f))) @unlink(thumb_name($f));
}

function thumb_name(string $path): string { return preg_replace('~\.(\w+)$~', '_t.jpg', $path); }

// Small version for grids. Photos uploaded before thumbnails existed fall
// back to the full file.
function thumb(?string $url): string {
    if (!$url) return '';
    $t = thumb_name($url);
    $f = upload_file($t);
    return $f && is_file($f) ? $t : $url;
}

function vendor_url(array $vendor): string {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    return $scheme . '://' . $vendor['slug'] . '.' . cfg('apex_domain') . dev_port();
}

function apex_url(): string {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    return $scheme . '://' . cfg('apex_domain') . dev_port();
}

// ":8099" when developing on a non-standard port, otherwise ''.
function dev_port(): string {
    return preg_match('~:\d+$~', $_SERVER['HTTP_HOST'] ?? '', $m) && !in_array($m[0], [':80', ':443'], true) ? $m[0] : '';
}

// Return a path under /assets/ with a ?v=<mtime> query string so browsers
// pick up new deploys without requiring a hard refresh.
function asset(string $path): string {
    $path = '/' . ltrim($path, '/');
    $abs  = __DIR__ . '/..' . $path;
    $v    = is_file($abs) ? filemtime($abs) : time();
    return $path . '?v=' . $v;
}
