<?php
// ─── Ecatalogue — Tenant-scoped repository ──────────────────────
// EVERY query that touches `products`, `categories`, or `product_images`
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

function vendor_update_profile(int $vendorId, array $f): void {
    db()->prepare(
        'UPDATE vendors SET name=?, tagline=?, phone=?, address=?, accent_color=? WHERE id=?'
    )->execute([
        $f['name'], $f['tagline'] ?? '', $f['phone'] ?? '',
        $f['address'] ?? '', $f['accent_color'] ?? '#4F76D8',
        $vendorId,
    ]);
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

function vendor_products(int $vendorId, ?int $categoryId = null): array {
    $sql  = 'SELECT p.*, c.name AS category_name
               FROM products p
          LEFT JOIN categories c ON c.id = p.category_id
              WHERE p.vendor_id = ?';
    $args = [$vendorId];
    if ($categoryId) { $sql .= ' AND p.category_id = ?'; $args[] = $categoryId; }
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
        "SELECT pv.product_id, MIN(pv.price) AS min_price, COUNT(*) AS n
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
    }
    return $rows;
}

// Parse a comma-separated option list (sizes_csv or types_csv).
// Returns trimmed non-empty values; if empty and $fallback given, returns [$fallback].
function csv_options(string $csv, ?string $fallback = null): array {
    $out = array_values(array_filter(array_map('trim', explode(',', $csv))));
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

function vendor_product_image_max_order(int $vendorId, int $productId): int {
    $q = db()->prepare(
        'SELECT COALESCE(MAX(pi.sort_order), -1)
           FROM product_images pi
           JOIN products p ON p.id = pi.product_id
          WHERE pi.product_id = ? AND p.vendor_id = ?'
    );
    $q->execute([$productId, $vendorId]);
    return (int)$q->fetchColumn();
}

function vendor_product_image_add(int $vendorId, int $productId, string $url, int $sortOrder): void {
    // Re-verify ownership before inserting (cheap; defense in depth).
    $own = db()->prepare('SELECT 1 FROM products WHERE id = ? AND vendor_id = ? LIMIT 1');
    $own->execute([$productId, $vendorId]);
    if (!$own->fetchColumn()) return;

    db()->prepare('INSERT INTO product_images (product_id, path, sort_order) VALUES (?,?,?)')
        ->execute([$productId, $url, $sortOrder]);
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
