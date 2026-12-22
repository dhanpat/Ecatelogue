<?php
// ─── Ecatalogue — Tenant-scoped repository ──────────────────────
// EVERY query that touches a tenant table (products, categories, images,
// variants, orders, order_items, coupons, store_views)
// MUST live in this file (or includes/auth.php for vendor identity).
// Page files in business/ and store/ MUST go through these helpers.
// The guard at tools/check-tenant-isolation.php enforces this.
//
// Convention: every function takes $vendorId as the first argument and
// applies it in the WHERE clause, even when an inner FK chain would also
// scope it. Defense in depth — never trust a forged $productId.
declare(strict_types=1);
require_once __DIR__ . '/db.php';

// ── Vendor reads ───────────────────────────────────────────────

function vendor_get(int $vendorId): ?array {
    $st = db()->prepare('SELECT * FROM vendors WHERE id = ? LIMIT 1');
    $st->execute([$vendorId]);
    return $st->fetch() ?: null;
}

// ── Vendor self-updates (current vendor mutates own row) ───────

// Columns a vendor may change on their own row. Anything else in $f is ignored.
const VENDOR_EDITABLE = [
    'name', 'tagline', 'phone', 'address', 'accent_color', 'city', 'about',
    'dispatch_note', 'returns_note', 'instagram', 'upi_id', 'upi_name', 'delivery_fee',
    'free_delivery_above', 'min_order', 'cod_enabled', 'is_paused', 'pause_note',
];

function vendor_update_profile(int $vendorId, array $f): void {
    $f = array_intersect_key($f, array_flip(VENDOR_EDITABLE));
    if (!$f) return;
    $set = implode(', ', array_map(fn($c) => "`$c` = ?", array_keys($f)));
    db()->prepare("UPDATE vendors SET $set WHERE id = ?")
        ->execute([...array_values($f), $vendorId]);
}

function vendor_update_password(int $vendorId, string $newHash): void {
    db()->prepare('UPDATE vendors SET password_hash = ? WHERE id = ?')
        ->execute([$newHash, $vendorId]);
}

function vendor_update_logo(int $vendorId, string $logoPath): void {
    db()->prepare('UPDATE vendors SET logo_path = ? WHERE id = ?')
        ->execute([$logoPath, $vendorId]);
}

// ── Categories ─────────────────────────────────────────────────

function vendor_categories(int $vendorId): array {
    $st = db()->prepare(
        'SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS product_count
           FROM categories c
          WHERE c.vendor_id = ?
          ORDER BY c.sort_order, c.name'
    );
    $st->execute([$vendorId]);
    return $st->fetchAll();
}

function vendor_category_create(int $vendorId, string $name): int {
    $q = db()->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM categories WHERE vendor_id = ?');
    $q->execute([$vendorId]);
    $order = (int)$q->fetchColumn();
    db()->prepare('INSERT INTO categories (vendor_id, name, sort_order) VALUES (?,?,?)')
        ->execute([$vendorId, $name, $order]);
    return (int)db()->lastInsertId();
}

function vendor_category_delete(int $vendorId, int $categoryId): void {
    db()->prepare('DELETE FROM categories WHERE id = ? AND vendor_id = ?')
        ->execute([$categoryId, $vendorId]);
}

// ── Products ───────────────────────────────────────────────────

// $opts: 'q' => search text, 'sort' => new|low|high|off, 'in_stock' => bool
function vendor_products(int $vendorId, ?int $categoryId = null, array $opts = []): array {
    $sql  = 'SELECT p.*, c.name AS category_name
               FROM products p
          LEFT JOIN categories c ON c.id = p.category_id
              WHERE p.vendor_id = ?';
    $args = [$vendorId];
    if ($categoryId) { $sql .= ' AND p.category_id = ?'; $args[] = $categoryId; }
    foreach (preg_split('~\s+~u', trim((string)($opts['q'] ?? '')), 6, PREG_SPLIT_NO_EMPTY) as $word) {
        $like = '%' . addcslashes($word, '%_\\') . '%';
        $sql .= ' AND (p.name LIKE ? OR p.description LIKE ? OR c.name LIKE ? OR p.types_csv LIKE ?)';
        array_push($args, $like, $like, $like, $like);
    }
    if (!empty($opts['in_stock'])) $sql .= ' AND p.in_stock = 1';
    $sql .= ' ORDER BY p.created_at DESC, p.id DESC';

    $st = db()->prepare($sql); $st->execute($args);
    $rows = $st->fetchAll();
    if (!$rows) return [];

    // Hydrate images in one batch
    $ids = array_column($rows, 'id');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $im  = db()->prepare(
        "SELECT product_id, path FROM product_images
          WHERE product_id IN ($in) ORDER BY sort_order, id"
    );
    $im->execute($ids);
    $imgMap = [];
    foreach ($im->fetchAll() as $row) $imgMap[$row['product_id']][] = $row;

    // Cheap variant aggregate for catalog grid: min price + has_variants flag.
    // Avoids loading every variant row when listing many products.
    $aggIn = db()->prepare(
        "SELECT pv.product_id, MIN(pv.price) AS min_price, MAX(pv.price) AS max_price,
                MAX(pv.in_stock) AS any_stock, COUNT(*) AS n
           FROM product_variants pv
           JOIN products p ON p.id = pv.product_id
          WHERE pv.product_id IN ($in) AND p.vendor_id = ?
          GROUP BY pv.product_id"
    );
    $aggIn->execute([...$ids, $vendorId]);
    $varAgg = [];
    foreach ($aggIn->fetchAll() as $row) $varAgg[$row['product_id']] = $row;

    foreach ($rows as &$p) {
        $p['images']       = $imgMap[$p['id']] ?? [];
        $p['sizes']        = csv_options($p['sizes_csv'] ?? '', 'Free Size');
        $p['types']        = csv_options($p['types_csv'] ?? '');
        $p['has_variants'] = isset($varAgg[$p['id']]);
        $p['min_price']    = $p['has_variants'] ? (float)$varAgg[$p['id']]['min_price'] : (float)$p['price'];
        $p['price_varies'] = $p['has_variants']
            && (float)$varAgg[$p['id']]['min_price'] !== (float)$varAgg[$p['id']]['max_price'];
        // Every size/type sold out means the product is sold out.
        if ($p['has_variants'] && !$varAgg[$p['id']]['any_stock']) $p['in_stock'] = 0;
    }
    unset($p);
    $sort = $opts['sort'] ?? 'new';
    $off  = fn($p) => $p['mrp'] > 0 ? 1 - $p['min_price'] / $p['mrp'] : 0;
    if ($sort === 'low')  usort($rows, fn($a, $b) => $a['min_price'] <=> $b['min_price']);
    if ($sort === 'high') usort($rows, fn($a, $b) => $b['min_price'] <=> $a['min_price']);
    if ($sort === 'off')  usort($rows, fn($a, $b) => $off($b) <=> $off($a));
    return $rows;
}

// Parse a comma-separated option list (sizes_csv or types_csv).
// Returns trimmed non-empty values; if empty and $fallback given, returns [$fallback].
function csv_options(string $csv, ?string $fallback = null): array {
    $out = array_values(array_filter(array_map('trim', explode(',', $csv)), fn($x) => $x !== ''));
    if (!$out && $fallback !== null) return [$fallback];
    return $out;
}

// Load a single product, but only if it belongs to $vendorId. Returns null
// if not found OR not owned — collapses ownership-check + load into one path
// so every caller is forced to pass vendor_id.
//
// Also hydrates: images[], sizes[], types[], variants[] (may be empty).
function vendor_product_get(int $vendorId, int $productId): ?array {
    $p = db()->prepare(
        'SELECT p.*, c.name AS category_name
           FROM products p
      LEFT JOIN categories c ON c.id = p.category_id
          WHERE p.id = ? AND p.vendor_id = ?
          LIMIT 1'
    );
    $p->execute([$productId, $vendorId]);
    $prod = $p->fetch();
    if (!$prod) return null;

    $im = db()->prepare(
        'SELECT id, path FROM product_images WHERE product_id = ? ORDER BY sort_order, id'
    );
    $im->execute([$productId]);
    $prod['images']   = $im->fetchAll();
    $prod['sizes']    = csv_options($prod['sizes_csv'] ?? '', 'Free Size');
    $prod['types']    = csv_options($prod['types_csv'] ?? '');
    $prod['variants'] = vendor_product_variants_get($vendorId, $productId);
    return $prod;
}

function vendor_product_set_stock(int $vendorId, int $productId, bool $inStock): void {
    db()->prepare('UPDATE products SET in_stock = ? WHERE id = ? AND vendor_id = ?')
        ->execute([$inStock ? 1 : 0, $productId, $vendorId]);
}

// A category id only counts if this vendor owns it.
function vendor_owns_category(int $vendorId, int $categoryId): bool {
    $q = db()->prepare('SELECT 1 FROM categories WHERE id = ? AND vendor_id = ?');
    $q->execute([$categoryId, $vendorId]);
    return (bool)$q->fetchColumn();
}

function vendor_product_create(int $vendorId, array $f): int {
    db()->prepare(
        'INSERT INTO products
            (vendor_id, category_id, name, description, price, mrp, sizes_csv, types_csv, in_stock, placeholder_color)
         VALUES (?,?,?,?,?,?,?,?,?,?)'
    )->execute([
        $vendorId, $f['category_id'], $f['name'], $f['description'],
        $f['price'], $f['mrp'], $f['sizes_csv'], $f['types_csv'] ?? null,
        $f['in_stock'], $f['placeholder_color'],
    ]);
    return (int)db()->lastInsertId();
}

function vendor_product_update(int $vendorId, int $productId, array $f): void {
    db()->prepare(
        'UPDATE products
            SET category_id=?, name=?, description=?, price=?, mrp=?,
                sizes_csv=?, types_csv=?, in_stock=?, placeholder_color=?
          WHERE id=? AND vendor_id=?'
    )->execute([
        $f['category_id'], $f['name'], $f['description'], $f['price'], $f['mrp'],
        $f['sizes_csv'], $f['types_csv'] ?? null,
        $f['in_stock'], $f['placeholder_color'],
        $productId, $vendorId,
    ]);
}

// Returns the list of image paths that were attached, so the caller can
// unlink the files from disk (FK cascade handles the DB rows).
// Returns null if the product didn't exist or wasn't owned by $vendorId,
// so callers can distinguish "deleted with 0 images" from "nothing happened".
function vendor_product_delete(int $vendorId, int $productId): ?array {
    $own = db()->prepare('SELECT 1 FROM products WHERE id = ? AND vendor_id = ? LIMIT 1');
    $own->execute([$productId, $vendorId]);
    if (!$own->fetchColumn()) return null;

    $imgs = db()->prepare('SELECT path FROM product_images WHERE product_id = ?');
    $imgs->execute([$productId]);
    $paths = $imgs->fetchAll(PDO::FETCH_COLUMN) ?: [];

    db()->prepare('DELETE FROM products WHERE id = ? AND vendor_id = ?')
        ->execute([$productId, $vendorId]);

    return $paths;
}

// ── Product images ─────────────────────────────────────────────

function vendor_product_image_add(int $vendorId, int $productId, string $url, int $sortOrder): void {
    // Re-verify ownership before inserting (cheap; defense in depth).
    $own = db()->prepare('SELECT 1 FROM products WHERE id = ? AND vendor_id = ? LIMIT 1');
    $own->execute([$productId, $vendorId]);
    if (!$own->fetchColumn()) return;

    db()->prepare('INSERT INTO product_images (product_id, path, sort_order) VALUES (?,?,?)')
        ->execute([$productId, $url, $sortOrder]);
}

// Position 0 is the cover photo.
function vendor_product_image_position(int $vendorId, int $productId, int $imageId, int $position): void {
    db()->prepare(
        'UPDATE product_images pi JOIN products p ON p.id = pi.product_id
            SET pi.sort_order = ?
          WHERE pi.id = ? AND pi.product_id = ? AND p.vendor_id = ?'
    )->execute([$position, $imageId, $productId, $vendorId]);
}

// Deletes the given image rows iff they belong to a product owned by
// $vendorId. Returns the deleted paths so the caller can unlink files.
function vendor_product_images_delete(int $vendorId, int $productId, array $imageIds): array {
    $imageIds = array_values(array_unique(array_map('intval', $imageIds)));
    if (!$imageIds) return [];

    $in = implode(',', array_fill(0, count($imageIds), '?'));
    $args = [...$imageIds, $productId, $vendorId];

    $q = db()->prepare(
        "SELECT pi.path
           FROM product_images pi
           JOIN products p ON p.id = pi.product_id
          WHERE pi.id IN ($in)
            AND pi.product_id = ?
            AND p.vendor_id   = ?"
    );
    $q->execute($args);
    $paths = $q->fetchAll(PDO::FETCH_COLUMN) ?: [];

    if ($paths) {
        $d = db()->prepare(
            "DELETE pi FROM product_images pi
               JOIN products p ON p.id = pi.product_id
              WHERE pi.id IN ($in)
                AND pi.product_id = ?
                AND p.vendor_id   = ?"
        );
        $d->execute($args);
    }
    return $paths;
}

// ── Product variants (size × type pricing matrix) ──────────────

function vendor_product_variants_get(int $vendorId, int $productId): array {
    $q = db()->prepare(
        'SELECT pv.id, pv.size, pv.type, pv.price, pv.mrp, pv.in_stock, pv.sort_order
           FROM product_variants pv
           JOIN products p ON p.id = pv.product_id
          WHERE pv.product_id = ? AND p.vendor_id = ?
          ORDER BY pv.sort_order, pv.id'
    );
    $q->execute([$productId, $vendorId]);
    return $q->fetchAll();
}

// Replace the entire variant set for a product. Each $variants row:
//   ['size' => string, 'type' => string, 'price' => float,
//    'mrp' => ?float, 'in_stock' => 0|1]
// Rows with price <= 0 are skipped. Duplicates on (size, type) collapse —
// last write wins. Verifies vendor ownership before touching anything.
function vendor_product_variants_replace(int $vendorId, int $productId, array $variants): void {
    $own = db()->prepare('SELECT 1 FROM products WHERE id = ? AND vendor_id = ? LIMIT 1');
    $own->execute([$productId, $vendorId]);
    if (!$own->fetchColumn()) return;

    db()->prepare('DELETE FROM product_variants WHERE product_id = ?')
        ->execute([$productId]);

    $ins = db()->prepare(
        'INSERT INTO product_variants
            (product_id, size, type, price, mrp, in_stock, sort_order)
         VALUES (?,?,?,?,?,?,?)'
    );
    $seen = [];
    $order = 0;
    foreach ($variants as $v) {
        $price = (float)($v['price'] ?? 0);
        if ($price <= 0) continue;
        $size = trim((string)($v['size'] ?? ''));
        $type = trim((string)($v['type'] ?? ''));
        $key  = $size . "\x1F" . $type;
        if (isset($seen[$key])) continue;
        $seen[$key] = true;

        $mrp      = isset($v['mrp']) && $v['mrp'] !== '' ? (float)$v['mrp'] : null;
        $in_stock = !empty($v['in_stock']) ? 1 : 0;
        $ins->execute([$productId, $size, $type, $price, $mrp, $in_stock, $order++]);
    }
}

// ── Orders ─────────────────────────────────────────────────────

const ORDER_STATUSES = [
    'new'       => 'New',
    'confirmed' => 'Confirmed',
    'packed'    => 'Packed',
    'shipped'   => 'Shipped',
    'delivered' => 'Delivered',
    'cancelled' => 'Cancelled',
];
const PAY_STATUSES = ['unpaid' => 'Unpaid', 'claimed' => 'Customer says paid', 'paid' => 'Paid'];

// Create an order with its lines. $o holds the customer and money columns;
// $items is a list of [product_id, name, size, type, price, qty, image].
// Returns [id, number, token].
function vendor_order_create(int $vendorId, array $o, array $items): array {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        // Per-store running number. The row lock keeps it gap-free and unique.
        $pdo->prepare('UPDATE vendors SET order_seq = order_seq + 1 WHERE id = ?')->execute([$vendorId]);
        $q = $pdo->prepare('SELECT order_seq FROM vendors WHERE id = ?');
        $q->execute([$vendorId]);
        $number = 1000 + (int)$q->fetchColumn();
        $token  = bin2hex(random_bytes(12));

        // Spend the coupon inside the same transaction so a limit can't be beaten.
        if (!empty($o['coupon_code'])) {
            $c = $pdo->prepare('UPDATE coupons SET used_count = used_count + 1
                                 WHERE vendor_id = ? AND code = ? AND is_active = 1
                                   AND (use_limit IS NULL OR used_count < use_limit)');
            $c->execute([$vendorId, $o['coupon_code']]);
            if (!$c->rowCount()) throw new RuntimeException('That coupon has just been used up. Please review your total and try again.');
        }

        $cols = ['cust_name','cust_phone','cust_email','cust_address','cust_city','cust_pin','cust_note',
                 'pay_method','subtotal','discount','coupon_code','delivery_fee','total'];
        $pdo->prepare('INSERT INTO orders (vendor_id, number, token, ' . implode(', ', $cols) . ')
                       VALUES (?, ?, ?' . str_repeat(', ?', count($cols)) . ')')
            ->execute([$vendorId, $number, $token, ...array_map(fn($c) => $o[$c] ?? null, $cols)]);
        $id = (int)$pdo->lastInsertId();

        $li = $pdo->prepare('INSERT INTO order_items (order_id, product_id, name, size, type, price, qty, image)
                             VALUES (?,?,?,?,?,?,?,?)');
        foreach ($items as $i) {
            $li->execute([$id, $i['product_id'], $i['name'], $i['size'], $i['type'], $i['price'], $i['qty'], $i['image']]);
        }
        $pdo->commit();
        return ['id' => $id, 'number' => $number, 'token' => $token];
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function vendor_order_items(int $vendorId, int $orderId): array {
    $q = db()->prepare('SELECT oi.* FROM order_items oi JOIN orders o ON o.id = oi.order_id
                         WHERE oi.order_id = ? AND o.vendor_id = ? ORDER BY oi.id');
    $q->execute([$orderId, $vendorId]);
    return $q->fetchAll();
}

function vendor_order_get(int $vendorId, int $orderId): ?array {
    $q = db()->prepare('SELECT * FROM orders WHERE id = ? AND vendor_id = ?');
    $q->execute([$orderId, $vendorId]);
    $o = $q->fetch();
    if (!$o) return null;
    $o['items'] = vendor_order_items($vendorId, $orderId);
    return $o;
}

// The token is the customer's key to their own order page.
function vendor_order_by_token(int $vendorId, string $token): ?array {
    if (!preg_match('~^[0-9a-f]{24}$~', $token)) return null;
    $q = db()->prepare('SELECT id FROM orders WHERE token = ? AND vendor_id = ?');
    $q->execute([$token, $vendorId]);
    $id = (int)$q->fetchColumn();
    return $id ? vendor_order_get($vendorId, $id) : null;
}

function vendor_orders(int $vendorId, string $status = '', string $q = '', int $limit = 60, int $offset = 0): array {
    $sql  = 'SELECT o.*, (SELECT COALESCE(SUM(qty),0) FROM order_items oi WHERE oi.order_id = o.id) AS pieces,
                    (SELECT oi.name FROM order_items oi WHERE oi.order_id = o.id ORDER BY oi.id LIMIT 1) AS first_item,
                    (SELECT oi.image FROM order_items oi WHERE oi.order_id = o.id ORDER BY oi.id LIMIT 1) AS first_image,
                    (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.id) AS line_count
               FROM orders o WHERE o.vendor_id = ?';
    $args = [$vendorId];
    if (isset(ORDER_STATUSES[$status])) { $sql .= ' AND o.status = ?'; $args[] = $status; }
    $q = trim($q);
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $sql .= ' AND (o.number = ? OR o.cust_name LIKE ? OR o.cust_phone LIKE ? OR o.cust_city LIKE ?)';
        array_push($args, (int)preg_replace('~\D~', '', $q), $like, $like, $like);
    }
    $sql .= ' ORDER BY o.id DESC LIMIT ' . max(1, min(500, $limit)) . ' OFFSET ' . max(0, $offset);
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st->fetchAll();
}

function vendor_order_counts(int $vendorId): array {
    $q = db()->prepare('SELECT status, COUNT(*) FROM orders WHERE vendor_id = ? GROUP BY status');
    $q->execute([$vendorId]);
    return $q->fetchAll(PDO::FETCH_KEY_PAIR);
}

function vendor_order_set_status(int $vendorId, int $orderId, string $status, ?string $courier = null, ?string $tracking = null): bool {
    if (!isset(ORDER_STATUSES[$status])) return false;
    $sql = 'UPDATE orders SET status = ?'; $args = [$status];
    if ($courier !== null)  { $sql .= ', courier = ?';     $args[] = $courier  !== '' ? $courier  : null; }
    if ($tracking !== null) { $sql .= ', tracking_no = ?'; $args[] = $tracking !== '' ? $tracking : null; }
    db()->prepare($sql . ' WHERE id = ? AND vendor_id = ?')->execute([...$args, $orderId, $vendorId]);
    return true;
}

function vendor_order_set_payment(int $vendorId, int $orderId, string $payStatus, ?string $ref = null): void {
    if (!isset(PAY_STATUSES[$payStatus])) return;
    $sql = 'UPDATE orders SET pay_status = ?'; $args = [$payStatus];
    if ($ref !== null) { $sql .= ', pay_ref = ?'; $args[] = $ref !== '' ? $ref : null; }
    db()->prepare($sql . ' WHERE id = ? AND vendor_id = ?')->execute([...$args, $orderId, $vendorId]);
}

// ── Coupons ────────────────────────────────────────────────────

function vendor_coupons(int $vendorId): array {
    $q = db()->prepare('SELECT * FROM coupons WHERE vendor_id = ? ORDER BY is_active DESC, id DESC');
    $q->execute([$vendorId]);
    return $q->fetchAll();
}

function vendor_coupon_by_code(int $vendorId, string $code): ?array {
    $q = db()->prepare('SELECT * FROM coupons WHERE vendor_id = ? AND code = ? AND is_active = 1');
    $q->execute([$vendorId, strtoupper(trim($code))]);
    return $q->fetch() ?: null;
}

function vendor_coupon_create(int $vendorId, array $c): void {
    db()->prepare('INSERT INTO coupons (vendor_id, code, kind, value, max_discount, min_order, expires_on, use_limit)
                   VALUES (?,?,?,?,?,?,?,?)')
        ->execute([$vendorId, $c['code'], $c['kind'], $c['value'], $c['max_discount'],
                   $c['min_order'], $c['expires_on'], $c['use_limit']]);
}

function vendor_coupon_toggle(int $vendorId, int $couponId): void {
    db()->prepare('UPDATE coupons SET is_active = 1 - is_active WHERE id = ? AND vendor_id = ?')
        ->execute([$couponId, $vendorId]);
}

function vendor_coupon_delete(int $vendorId, int $couponId): void {
    db()->prepare('DELETE FROM coupons WHERE id = ? AND vendor_id = ?')->execute([$couponId, $vendorId]);
}

// ── Views & numbers ────────────────────────────────────────────

function vendor_view_record(int $vendorId, int $productId = 0): void {
    db()->prepare('INSERT INTO store_views (vendor_id, day, product_id, views) VALUES (?, CURDATE(), ?, 1)
                   ON DUPLICATE KEY UPDATE views = views + 1')->execute([$vendorId, $productId]);
}

// Totals for the last $days days, today included.
function vendor_numbers(int $vendorId, int $days = 30): array {
    $since = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
    $v = db()->prepare('SELECT COALESCE(SUM(views),0) FROM store_views WHERE vendor_id = ? AND product_id = 0 AND day >= ?');
    $v->execute([$vendorId, $since]);
    $o = db()->prepare("SELECT COUNT(*) AS orders, COALESCE(SUM(total),0) AS sales,
                               COUNT(DISTINCT cust_phone) AS customers
                          FROM orders WHERE vendor_id = ? AND status <> 'cancelled' AND created_at >= ?");
    $o->execute([$vendorId, $since]);
    return ['visits' => (int)$v->fetchColumn()] + $o->fetch();
}

// Most-viewed products next to how many pieces were actually ordered.
function vendor_top_products(int $vendorId, int $days = 30, int $limit = 5): array {
    $since = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
    $q = db()->prepare("SELECT p.id, p.name, SUM(sv.views) AS views,
             (SELECT COALESCE(SUM(oi.qty),0) FROM order_items oi JOIN orders o ON o.id = oi.order_id
               WHERE oi.product_id = p.id AND o.vendor_id = p.vendor_id AND o.status <> 'cancelled' AND o.created_at >= ?) AS sold
        FROM store_views sv JOIN products p ON p.id = sv.product_id AND p.vendor_id = sv.vendor_id
       WHERE sv.vendor_id = ? AND sv.day >= ?
       GROUP BY p.id, p.name, p.vendor_id ORDER BY views DESC LIMIT " . max(1, $limit));
    $q->execute([$since, $vendorId, $since]);
    return $q->fetchAll();
}
