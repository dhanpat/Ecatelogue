<?php
// ─── Ecatalogue — Auth helpers ──────────────────────────────────
declare(strict_types=1);
require_once __DIR__ . '/helpers.php';

function current_vendor(): ?array {
    if (empty($_SESSION['vendor_id'])) return null;
    static $cache = null;
    if ($cache && $cache['id'] == $_SESSION['vendor_id']) return $cache;
    $st = db()->prepare('SELECT * FROM vendors WHERE id = ? LIMIT 1');
    $st->execute([(int)$_SESSION['vendor_id']]);
    $cache = $st->fetch() ?: null;
    return $cache;
}

function require_login(): array {
    $v = current_vendor();
    if (!$v) {
        $next = $_SERVER['REQUEST_URI'] ?? '/business/';
        redirect('/login.php?next=' . urlencode($next));
    }
    return $v;
}

function login_vendor(string $email, string $password): ?array {
    $st = db()->prepare('SELECT * FROM vendors WHERE email = ? AND is_active = 1 LIMIT 1');
    $st->execute([trim(strtolower($email))]);
    $v = $st->fetch();
    if (!$v) return null;
    if (!password_verify($password, $v['password_hash'])) return null;
    session_regenerate_id(true);
    $_SESSION['vendor_id'] = (int)$v['id'];
    return $v;
}

function logout_vendor(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

// What the shop sells => starter categories (all editable later).
const SHOP_KINDS = [
    'clothing'  => ['Clothing and boutique', ['Kurtis', 'Sarees', 'Dress Material', 'Dupattas']],
    'jewellery' => ['Jewellery and accessories', ['Earrings', 'Necklaces', 'Bangles', 'Hair Accessories']],
    'home'      => ['Home and furnishing', ['Bedsheets', 'Cushion Covers', 'Table Linen', 'Decor']],
    'food'      => ['Food, bakery and pickles', ['Pickles', 'Snacks', 'Sweets', 'Gift Boxes']],
    'handmade'  => ['Handmade and gifts', ['Gifts', 'Decor', 'Stationery']],
    'other'     => ['Something else', ['New Arrivals']],
];

function create_vendor(string $name, string $email, string $phone, string $password, string $tagline = '', string $address = '', string $kind = 'other'): array {
    $email = trim(strtolower($email));
    $check = db()->prepare('SELECT 1 FROM vendors WHERE email = ?');
    $check->execute([$email]);
    if ($check->fetchColumn()) {
        throw new RuntimeException('An account with this email already exists.');
    }
    $slug = unique_slug($name);
    $st = db()->prepare('INSERT INTO vendors (slug, name, tagline, email, phone, password_hash, address) VALUES (?,?,?,?,?,?,?)');
    $st->execute([$slug, trim($name), trim($tagline), $email, preg_replace('~\D~', '', $phone), password_hash($password, PASSWORD_DEFAULT), trim($address)]);
    $id = (int)db()->lastInsertId();

    foreach ((SHOP_KINDS[$kind] ?? SHOP_KINDS['other'])[1] as $c) {
        vendor_category_create($id, $c);
    }

    session_regenerate_id(true);
    $_SESSION['vendor_id'] = $id;
    $g = db()->prepare('SELECT * FROM vendors WHERE id = ?'); $g->execute([$id]);
    return $g->fetch();
}
