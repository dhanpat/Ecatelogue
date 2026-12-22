<?php
require __DIR__ . '/../includes/layout-dashboard.php';
$v = require_login();

// Handle delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    csrf_check();
    $pid   = (int)($_POST['id'] ?? 0);
    $paths = vendor_product_delete((int)$v['id'], $pid);
    if ($paths !== null) {
        foreach ($paths as $url) {
            $abs = __DIR__ . '/..' . $url;
            if (is_file($abs)) @unlink($abs);
        }
        $_SESSION['flash'] = 'Product deleted.';
    }
    redirect('/business/products.php');
}

$products = vendor_products((int)$v['id']);

$action = '<a class="btn btn-primary btn-sm btn-auto" href="/business/product-edit.php">' . ico('plus', 15, '#fff') . ' Add Product</a>';
dashboard_layout_start('products', 'Products (' . count($products) . ')', $action);
?>

<?php if (!$products): ?>
  <div class="card card-pad-lg" style="text-align:center;padding:60px 24px;">
    <div style="margin-bottom:10px;"><?= ico('grid', 48, 'var(--sand)') ?></div>
    <h3 style="margin-bottom:4px;">No products yet</h3>
    <p class="text-muted" style="margin-bottom:14px;">Add your first product and it'll show up on your storefront right away.</p>
    <a href="/business/product-edit.php" class="btn btn-primary btn-auto">Add your first product</a>
  </div>
<?php else: ?>
  <div class="prod-grid">
    <?php foreach ($products as $p):
      $img = $p['images'][0]['path'] ?? null; ?>
      <div class="prod-card">
        <div class="thumb" style="<?= $img ? '' : stripe_bg($p['placeholder_color']) ?>">
          <?php if ($img): ?><img src="<?= h($img) ?>" alt="<?= h($p['name']) ?>">
          <?php else: ?><span style="font-family:monospace;font-size:10px;color:rgba(0,0,0,.22);"><?= h($p['category_name'] ?? '') ?></span><?php endif; ?>
        </div>
        <div class="body">
          <div class="name"><?= h($p['name']) ?></div>
          <div class="row">
            <div class="price"><?= fmt_inr($p['price']) ?>
              <?php if ($p['mrp'] > $p['price']): ?><span class="mrp"><?= fmt_inr($p['mrp']) ?></span><?php endif; ?>
            </div>
            <span class="badge <?= $p['in_stock'] ? 'badge-in' : 'badge-out' ?>" style="margin-left:auto;"><?= $p['in_stock'] ? 'In stock' : 'Out' ?></span>
          </div>
          <div class="actions">
            <a href="/business/product-edit.php?id=<?= (int)$p['id'] ?>" class="btn btn-secondary btn-sm"><?= ico('edit', 14, 'var(--accent)') ?> Edit</a>
            <form method="post" onsubmit="return confirm('Delete this product?');" style="display:inline;">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
              <button class="btn btn-danger btn-sm icon-only" aria-label="Delete"><?= ico('trash', 14, 'var(--danger)') ?></button>
            </form>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
    <a class="add-tile" href="/business/product-edit.php">
      <div class="ring"><?= ico('plus', 22, 'var(--accent)') ?></div>
      Add Product
    </a>
  </div>
<?php endif; ?>

<?php dashboard_layout_end(); ?>
