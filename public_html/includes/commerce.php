<?php
// ─── Ecatalogue — Cart pricing, delivery, coupons, UPI, messages ─
// Pure business rules. Database access goes through includes/repo.php.
declare(strict_types=1);
require_once __DIR__ . '/helpers.php';

const MAX_QTY = 99;

// Digits for wa.me. Indian 10-digit numbers get the 91 prefix; numbers saved
// as 0XXXXXXXXXX, 91XXXXXXXXXX or +91… also work.
function wa_number(?string $phone): string {
    $d = ltrim(preg_replace('~\D~', '', (string)$phone), '0');
    return strlen($d) === 10 ? '91' . $d : $d;
}
function wa_link(?string $phone, string $text): string {
    return 'https://wa.me/' . wa_number($phone) . '?text=' . rawurlencode($text);
}

function option_label(?string $size, ?string $type): string {
    $bits = array_filter([$size !== 'Free Size' ? $size : '', $type], fn($x) => (string)$x !== '');
    return implode(' / ', $bits);
}

// Price and availability of one product + option right now.
// Returns ['price','mrp'] or null when it can't be ordered.
function resolve_offer(array $product, string $size, string $type): ?array {
    if (!$product['in_stock']) return null;
    if (empty($product['variants'])) {
        if (!in_array($size, $product['sizes'], true)) return null;
        if ($product['types'] ? !in_array($type, $product['types'], true) : $type !== '') return null;
        return ['price' => (float)$product['price'], 'mrp' => (float)$product['mrp']];
    }
    foreach ($product['variants'] as $v) {
        if ((string)$v['size'] === $size && (string)$v['type'] === $type && $v['in_stock']) {
            return ['price' => (float)$v['price'], 'mrp' => (float)($v['mrp'] ?? 0)];
        }
    }
    return null;
}

// Cart in session: "pid|size|type" => qty. Prices are always read fresh, so a
// price change or a sold-out item shows up before the customer orders.
// Returns [lines, notices, cleaned cart].
function price_cart(int $vendorId, array $cart): array {
    $lines = []; $notices = []; $clean = [];
    foreach ($cart as $key => $qty) {
        [$pid, $size, $type] = array_pad(explode('|', (string)$key, 3), 3, '');
        $p     = vendor_product_get($vendorId, (int)$pid);
        $offer = $p ? resolve_offer($p, $size, $type) : null;
        if (!$offer) {
            $notices[] = ($p['name'] ?? 'An item') . ' is no longer available, so we removed it from your bag.';
            continue;
        }
        $qty = max(1, min(MAX_QTY, (int)$qty));
        $clean[$key] = $qty;
        $lines[] = [
            'key' => $key, 'product_id' => (int)$p['id'], 'name' => $p['name'], 'size' => $size === 'Free Size' ? '' : $size,
            'type' => $type, 'price' => $offer['price'], 'qty' => $qty,
            'image' => $p['images'][0]['path'] ?? '', 'color' => $p['placeholder_color'],
        ];
    }
    return [$lines, $notices, $clean];
}

// Why a coupon can't be used, or null when it can.
function coupon_problem(?array $c, float $subtotal): ?string {
    if (!$c) return 'That code isn\'t valid for this store.';
    if ($c['expires_on'] && $c['expires_on'] < date('Y-m-d')) return 'That code has expired.';
    if ($c['use_limit'] !== null && $c['used_count'] >= $c['use_limit']) return 'That code has been fully used.';
    if ($subtotal < (float)$c['min_order']) return 'Add ' . fmt_inr($c['min_order'] - $subtotal) . ' more to use ' . $c['code'] . '.';
    return null;
}

function order_totals(array $vendor, float $subtotal, ?array $coupon = null): array {
    $discount = 0.0;
    if ($coupon && !coupon_problem($coupon, $subtotal)) {
        $discount = $coupon['kind'] === 'flat' ? (float)$coupon['value'] : $subtotal * $coupon['value'] / 100;
        if ($coupon['max_discount'] !== null) $discount = min($discount, (float)$coupon['max_discount']);
        $discount = (float)min($subtotal, floor($discount));
    }
    $after = $subtotal - $discount;
    $free  = $vendor['free_delivery_above'] !== null ? (float)$vendor['free_delivery_above'] : null;
    // null = the seller has not set a charge, so nothing may be promised.
    $fee   = $vendor['delivery_fee'] === null ? null : (float)$vendor['delivery_fee'];
    if ($fee !== null && $free !== null && $after >= $free) $fee = 0.0;
    return [
        'subtotal'     => $subtotal,
        'discount'     => $discount,
        'delivery_fee' => $fee,
        'total'        => $after + (float)$fee,
        'to_free'      => $free !== null && $fee > 0 ? $free - $after : 0.0,
        'short_of_min' => max(0.0, (float)$vendor['min_order'] - $subtotal),
    ];
}

// One delivery charge in words: a set amount, free, or not set by the shop.
function fee_text($fee): string {
    return $fee === null ? 'The shop will confirm' : ($fee > 0 ? fmt_inr($fee) : 'Free');
}

// The shop's delivery rule in words.
function delivery_text(array $vendor): string {
    $t = fee_text($vendor['delivery_fee']);
    if ($vendor['delivery_fee'] > 0) {
        $t .= ' per order';
        if ($vendor['free_delivery_above'] !== null) $t .= ', free above ' . fmt_inr($vendor['free_delivery_above']);
    }
    return $t;
}

function valid_upi_id(string $s): bool { return (bool)preg_match('~^[a-zA-Z0-9._-]{2,64}@[a-zA-Z][a-zA-Z0-9]{1,63}$~', $s); }

// Standard UPI deep link: any UPI app that scans it fills payee and amount.
function upi_link(array $vendor, float $amount, string $note): string {
    return 'upi://pay?' . http_build_query([
        'pa' => $vendor['upi_id'], 'pn' => $vendor['upi_name'] ?: $vendor['name'],
        'am' => number_format($amount, 2, '.', ''), 'cu' => 'INR', 'tn' => $note,
    ], '', '&', PHP_QUERY_RFC3986);
}

function order_url(array $vendor, array $order): string { return vendor_url($vendor) . '/?o=' . $order['token']; }

function order_lines_text(array $order): string {
    return implode("\n", array_map(function ($i) {
        $opt = option_label($i['size'], $i['type']);
        return "{$i['qty']} x {$i['name']}" . ($opt ? " ($opt)" : '') . ' - ' . fmt_inr($i['price'] * $i['qty']);
    }, $order['items']));
}

// What the customer sends to the shop.
function customer_order_text(array $vendor, array $order): string {
    $t  = "Hello {$vendor['name']}, I have placed order *#{$order['number']}*:\n\n" . order_lines_text($order) . "\n\n";
    if ($order['discount'] > 0) $t .= "Discount ({$order['coupon_code']}): -" . fmt_inr($order['discount']) . "\n";
    $t .= 'Delivery: ' . ($order['delivery_fee'] === null ? 'please confirm' : fee_text($order['delivery_fee'])) . "\n";
    $t .= ($order['delivery_fee'] === null ? '*Total before delivery: ' : '*Total: ') . fmt_inr($order['total']) . "*\n\n";
    $t .= "*Deliver to*\n{$order['cust_name']}\n{$order['cust_address']}\n{$order['cust_city']} - {$order['cust_pin']}\nPhone: {$order['cust_phone']}\n";
    if ($order['cust_note']) $t .= "Note: {$order['cust_note']}\n";
    return $t . "\nOrder page: " . order_url($vendor, $order);
}

// Ready-to-send replies for the shop, by order status.
function seller_reply_text(array $vendor, array $order, string $status): string {
    $first = explode(' ', trim($order['cust_name']))[0];
    $hi    = "Hello $first, this is {$vendor['name']}. ";
    $no    = "*#{$order['number']}*";
    $link  = "\n\nOrder details: " . order_url($vendor, $order);
    $owe   = $order['pay_status'] !== 'paid' && $vendor['upi_id'] && $order['pay_method'] !== 'cod' && $order['delivery_fee'] !== null;
    return match ($status) {
        'confirmed' => $hi . "Your order $no for " . fmt_inr($order['total']) . ($order['delivery_fee'] === null ? ' (before delivery)' : '') . ' is confirmed.'
                     . ($owe ? "\n\nYou can pay by UPI from the order page below. We pack as soon as we see the payment." : '')
                     . ($vendor['dispatch_note'] ? "\n\n{$vendor['dispatch_note']}" : '') . $link,
        'packed'    => $hi . "Your order $no is packed and will leave our shop soon." . $link,
        'shipped'   => $hi . "Your order $no is on its way."
                     . ($order['courier'] || $order['tracking_no'] ? "\n\nCourier: " . trim("{$order['courier']} {$order['tracking_no']}") : '') . $link,
        'delivered' => $hi . "Your order $no shows as delivered. Is everything as you expected? If anything is wrong, just reply here.",
        'cancelled' => $hi . "Your order $no has been cancelled. If this is a surprise, please reply here and we will sort it out.",
        'payment'   => $hi . "A gentle reminder that " . fmt_inr($order['total']) . " is due for order $no. You can scan the UPI code on this page:" . $link,
        default     => $hi . "We have received your order $no and are checking stock. We will confirm shortly." . $link,
    };
}

// Count a real visitor once per day per page; skip link-preview bots and the owner.
function record_view(array $vendor, int $productId = 0): void {
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    if ($ua === '' || preg_match('~bot|crawl|spider|preview|whatsapp/|facebookexternalhit|curl|wget|python|headless~i', $ua)) return;
    if ((int)($_SESSION['vendor_id'] ?? 0) === (int)$vendor['id']) return;
    $key = date('ymd') . ":{$vendor['id']}:$productId";
    if (isset($_SESSION['seen'][$key])) return;
    $_SESSION['seen'] = array_slice($_SESSION['seen'] ?? [], -80, null, true) + [$key => 1];
    vendor_view_record((int)$vendor['id'], $productId);
}

// Ways to pay this shop accepts, first one preselected.
function pay_ways(array $vendor): array {
    $w = [];
    if ($vendor['upi_id'])      $w['upi'] = ['UPI', 'Scan a code after you place the order. GPay, PhonePe, Paytm and others work.'];
    if ($vendor['cod_enabled']) $w['cod'] = ['Cash on delivery', 'Pay when the parcel reaches you.'];
    return $w ?: ['later' => ['Decide with the shop', 'The shop will tell you how to pay on WhatsApp.']];
}
