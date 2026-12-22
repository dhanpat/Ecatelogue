<?php
// Storefront POST handler. Included by store/index.php after csrf_check().
if (!isset($vendor, $cart)) exit;

$op   = $_POST['op'] ?? '';
$next = safe_next($_POST['next'] ?? '', '/');
$key  = (string)($_POST['key'] ?? '');

if ($op === 'add') {
    $pid  = (int)($_POST['id'] ?? 0);
    $size = trim((string)($_POST['size'] ?? ''));
    $type = trim((string)($_POST['type'] ?? ''));
    $qty  = max(1, min(MAX_QTY, (int)($_POST['qty'] ?? 1)));
    $p    = vendor_product_get($vid, $pid);
    if ($vendor['is_paused']) {
        $_SESSION['storefront_flash'] = ['msg' => 'The shop is not taking orders right now.'];
    } elseif ($p && resolve_offer($p, $size, $type) && count($cart) < 60) {
        $k = "$pid|$size|$type";
        $cart[$k] = min(MAX_QTY, ($cart[$k] ?? 0) + $qty);
        $_SESSION['storefront_flash'] = ['msg' => $p['name'] . ' is in your bag', 'bag' => true];
    } else {
        $_SESSION['storefront_flash'] = ['msg' => 'That option is sold out. Please choose another.'];
    }
} elseif (isset($cart[$key]) && in_array($op, ['inc', 'dec', 'remove'], true)) {
    if ($op === 'inc') $cart[$key] = min(MAX_QTY, $cart[$key] + 1);
    if ($op === 'dec') $cart[$key]--;
    if ($op === 'remove' || $cart[$key] <= 0) unset($cart[$key]);
} elseif ($op === 'coupon') {
    $_SESSION[$cust_key] = array_merge($_SESSION[$cust_key] ?? [], ['coupon' => strtoupper(mb_substr(trim((string)($_POST['coupon'] ?? '')), 0, 20))]);
    $next = '/?cart=1#coupon';
} elseif ($op === 'paid') {
    $o = vendor_order_by_token($vid, (string)($_POST['token'] ?? ''));
    if ($o && $o['pay_status'] === 'unpaid' && $o['status'] !== 'cancelled') {
        vendor_order_set_payment($vid, (int)$o['id'], 'claimed', mb_substr(preg_replace('~[^A-Za-z0-9-]~', '', (string)($_POST['ref'] ?? '')), 0, 40));
    }
    redirect($o ? '/?o=' . $o['token'] . '#pay' : '/');
} elseif ($op === 'checkout') {
    $f = fn(string $k, int $max) => mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max);
    $phone = preg_replace('~\D~', '', $f('cust_phone', 20));
    if (strlen($phone) === 12 && str_starts_with($phone, '91')) $phone = substr($phone, 2);
    if (strlen($phone) === 11 && $phone[0] === '0') $phone = substr($phone, 1);
    $c = [
        'cust_name' => $f('cust_name', 120), 'cust_phone' => $phone, 'cust_email' => $f('cust_email', 150),
        'cust_address' => $f('cust_address', 500), 'cust_city' => $f('cust_city', 80), 'cust_pin' => $f('cust_pin', 6),
        'cust_note' => $f('cust_note', 500), 'pay_method' => $f('pay_method', 8),
    ];
    $_SESSION[$cust_key] = $c + ($_SESSION[$cust_key] ?? []);
    $_SESSION[$cust_key] = array_merge($_SESSION[$cust_key], $c);

    // Double tap or refresh after success: show the order that was just made.
    $last = $_SESSION['last_order_' . $vid] ?? null;
    if (!$cart && $last && $last['at'] > time() - 600) redirect('/?o=' . $last['token']);

    [$lines, $notices, $clean] = price_cart($vid, $cart);
    $subtotal = (float)array_sum(array_map(fn($l) => $l['price'] * $l['qty'], $lines));
    $code     = $_SESSION[$cust_key]['coupon'] ?? '';
    $coupon   = $code !== '' ? vendor_coupon_by_code($vid, $code) : null;
    $sum      = order_totals($vendor, $subtotal, $coupon);

    $errors = [];
    if (!$lines) $errors['bag'] = 'Your bag is empty.';
    if ($notices) $errors['bag'] = implode(' ', $notices) . ' Please check your new total.';
    if ($vendor['is_paused']) $errors['bag'] = $vendor['pause_note'] ?: 'The shop is not taking orders right now.';
    if ($sum['short_of_min'] > 0) $errors['bag'] = 'The smallest order is ' . fmt_inr($vendor['min_order']) . '. Please add ' . fmt_inr($sum['short_of_min']) . ' more.';
    if (mb_strlen($c['cust_name']) < 2)    $errors['cust_name'] = 'Please enter your name.';
    if (!preg_match('~^[6-9]\d{9}$~', $phone)) $errors['cust_phone'] = 'Please enter a 10-digit mobile number.';
    if (mb_strlen($c['cust_address']) < 8) $errors['cust_address'] = 'Please enter the full address with house number and area.';
    if (mb_strlen($c['cust_city']) < 2)    $errors['cust_city'] = 'Please enter your city.';
    if (!preg_match('~^[1-9]\d{5}$~', $c['cust_pin'])) $errors['cust_pin'] = 'The PIN code has 6 digits.';
    if ($c['cust_email'] !== '' && !filter_var($c['cust_email'], FILTER_VALIDATE_EMAIL)) $errors['cust_email'] = 'That email does not look right.';
    $ways = array_keys(pay_ways($vendor));
    if (!in_array($c['pay_method'], $ways, true)) $c['pay_method'] = $ways[0];

    // Slow down scripts: a hidden field people never see, and a per-visitor cap.
    $recent = array_filter($_SESSION['order_times'] ?? [], fn($t) => $t > time() - 900);
    if (!empty($_POST['website']) || count($recent) >= 6) $errors['bag'] = 'Too many orders in a short time. Please message the shop on WhatsApp.';

    if (!$errors) {
        try {
            $new = vendor_order_create($vid, [
                'subtotal' => $sum['subtotal'], 'discount' => $sum['discount'], 'coupon_code' => $sum['discount'] > 0 ? $coupon['code'] : null,
                'delivery_fee' => $sum['delivery_fee'], 'total' => $sum['total'],
                'cust_email' => $c['cust_email'] ?: null, 'cust_note' => $c['cust_note'] ?: null,
            ] + $c, $lines);
            $_SESSION['order_times'] = [...$recent, time()];
            $_SESSION['last_order_' . $vid] = ['token' => $new['token'], 'at' => time()];
            unset($_SESSION[$cart_key], $_SESSION['checkout_errors'], $_SESSION[$cust_key]['coupon'], $_SESSION[$cust_key]['cust_note']);
            redirect('/?o=' . $new['token'] . '&new=1');
        } catch (Throwable $e) {
            if (!$e instanceof RuntimeException || $e instanceof PDOException) error_log('checkout: ' . $e->getMessage());
            $errors['bag'] = $e instanceof PDOException ? 'We could not place your order just now. Please try again.' : $e->getMessage();
        }
    }
    $_SESSION['checkout_errors'] = $errors;
    redirect('/?cart=1#checkout');
}

$_SESSION[$cart_key] = $cart;
redirect($next);
