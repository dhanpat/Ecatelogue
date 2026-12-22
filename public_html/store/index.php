<?php
// ─── Ecatalogue — Public storefront (vendor subdomain entry) ───
// Routes (always "/" because the CDN rewrites the host, see DEPLOY.md):
//   /            catalogue        ?c= category, ?q= search, ?sort=
//   /?p=ID       product          /?cart=1   bag + checkout
//   /?o=TOKEN    customer's own order page
require_once __DIR__ . '/../includes/commerce.php';
require_once __DIR__ . '/../includes/icons.php';

$vendor = $GLOBALS['vendor'] ?? detect_vendor();
if (!$vendor) {
    http_response_code(404);
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Store not found</title><link rel="stylesheet" href="' . asset('/assets/css/style.css') . '"><div style="padding:80px 24px;text-align:center;">
      <h1 style="font-size:28px;margin-bottom:8px;">There is no store at this address</h1>
      <p style="color:var(--text-muted);margin-bottom:24px;">Check the spelling of the link, or ask the shop to send it again.</p>
      <a class="btn btn-primary btn-auto" href="' . h(apex_url()) . '">Go to ecatalogue</a></div></html>';
    return;
}
$vid      = (int)$vendor['id'];
$is_sample = $vendor['slug'] === SAMPLE_STORE;
$cart_key = 'cart_' . $vid;
$cart     = array_map(fn($x) => is_array($x) ? (int)($x['qty'] ?? 1) : (int)$x, $_SESSION[$cart_key] ?? []);
$cust_key = 'checkout_' . $vid;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    require __DIR__ . '/actions.php'; // always redirects
}

[$lines, $notices, $clean] = $cart ? price_cart($vid, $cart) : [[], [], []];
if ($clean !== $cart) { $cart = $clean; $_SESSION[$cart_key] = $clean; }
$subtotal   = (float)array_sum(array_map(fn($l) => $l['price'] * $l['qty'], $lines));
$cart_count = array_sum($cart);

// ── Route ──────────────────────────────────────────────────────
$view = 'home'; $product = $order = null;
$meta = ['title' => $vendor['name'], 'desc' => $vendor['tagline'] ?: 'Browse our catalogue and order on WhatsApp.', 'image' => null, 'index' => true, 'url' => vendor_url($vendor) . '/'];

if (isset($_GET['o'])) {
    $view  = 'order';
    $order = vendor_order_by_token($vid, (string)$_GET['o']);
    if (!$order) { $view = 'missing'; http_response_code(404); }
    else $meta['title'] = 'Order #' . $order['number'] . ' · ' . $vendor['name'];
    $meta['index'] = false;
} elseif (isset($_GET['cart']) || ($_GET['view'] ?? '') === 'cart') {
    $view = 'cart'; $meta['title'] = 'Your bag · ' . $vendor['name']; $meta['index'] = false;
} elseif (!empty($_GET['p'])) {
    $product = vendor_product_get($vid, (int)$_GET['p']);
    if (!$product) { $view = 'missing'; http_response_code(404); }
    else {
        $view = 'product';
        record_view($vendor, (int)$product['id']);
        $live  = array_filter($product['variants'], fn($x) => $x['in_stock']);
        $start = $live ? min(array_column($live, 'price')) : $product['price'];
        $meta  = [
            'title' => $product['name'] . ' · ' . $vendor['name'],
            'desc'  => (count($live) > 1 ? 'From ' : '') . fmt_inr($start) . ($product['in_stock'] ? '' : ' (sold out)') . '. ' . mb_strimwidth(trim(preg_replace('~\s+~', ' ', (string)$product['description'])), 0, 150, '…'),
            'image' => $product['images'][0]['path'] ?? null, 'index' => true,
            'url'   => vendor_url($vendor) . '/?p=' . $product['id'],
        ];
    }
}

$categories = array_values(array_filter(vendor_categories($vid), fn($c) => $c['product_count'] > 0));
if ($view === 'home') {
    record_view($vendor);
    $active_cat = (int)($_GET['c'] ?? 0);
    $cat_name   = array_column($categories, 'name', 'id')[$active_cat] ?? null;
    if (!$cat_name) $active_cat = 0;
    $q       = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80);
    $sort    = in_array($_GET['sort'] ?? '', ['low', 'high', 'off'], true) ? $_GET['sort'] : 'new';
    $products = vendor_products($vid, $active_cat ?: null, ['q' => $q, 'sort' => $sort]);
    $meta['image'] = $products[0]['images'][0]['path'] ?? null;
    if ($cat_name) $meta['title'] = $cat_name . ' · ' . $vendor['name'];
    if ($q !== '') $meta['index'] = false;
}

$flash = $_SESSION['storefront_flash'] ?? null;
unset($_SESSION['storefront_flash']);
if (!$cart_count && $view === 'order') $flash = null;

require __DIR__ . '/views/layout.php';
