<?php
require __DIR__ . '/../includes/layout-dashboard.php';
$v = require_login();
$products = vendor_products((int)$v['id']);
$in_stock = array_sum(array_map(fn($p) => $p['in_stock'] ? 1 : 0, $products));
$cats     = vendor_categories((int)$v['id']);
$store_url = vendor_url($v);

dashboard_layout_start('home', 'Dashboard');
?>

<!-- Mobile hero (only visible on mobile via CSS below) -->
<div class="mob-hero">
  <div class="lbl">Your Store</div>
  <div class="name"><?= h($v['name']) ?></div>
  <div class="tag"><?= h($v['tagline'] ?? '') ?></div>
  <a href="<?= h($store_url) ?>" target="_blank" class="preview"><?= ico('eye',14,'#fff') ?> Preview store</a>
</div>
<style>
  .mob-hero { display: none; }
  @media (max-width: 899px) { .mob-hero { display: block; margin: -20px -16px 16px; } }
</style>

<!-- Stats -->
<div class="stats">
  <div class="stat"><div class="val"><?= count($products) ?></div><div class="lbl">Total Products</div></div>
  <div class="stat"><div class="val"><?= $in_stock ?></div><div class="lbl">In Stock</div></div>
  <div class="stat"><div class="val"><?= count($cats) ?></div><div class="lbl">Categories</div></div>
  <div class="stat"><div class="val"><?= count($products) - $in_stock ?></div><div class="lbl">Out of Stock</div></div>
</div>

<!-- Quick actions -->
<div style="margin-bottom:28px;">
  <div class="section-title">Quick Actions</div>
  <div class="quick-grid">
    <a class="quick-btn" href="/business/product-edit.php">
      <div class="icn"><?= ico('plus', 19, 'var(--accent)') ?></div>
      <div><div class="lbl">Add Product</div><div class="sub">Add to catalogue</div></div>
    </a>
    <a class="quick-btn" href="/business/share.php">
      <div class="icn"><?= ico('share', 19, 'var(--accent)') ?></div>
      <div><div class="lbl">Share Store</div><div class="sub">Send store link</div></div>
    </a>
    <a class="quick-btn" href="/business/categories.php">
      <div class="icn"><?= ico('tag', 19, 'var(--accent)') ?></div>
      <div><div class="lbl">Categories</div><div class="sub">Manage categories</div></div>
    </a>
    <a class="quick-btn" href="/business/settings.php">
      <div class="icn"><?= ico('gear', 19, 'var(--accent)') ?></div>
      <div><div class="lbl">Settings</div><div class="sub">Edit store details</div></div>
    </a>
  </div>
</div>

<!-- Recent products -->
<div>
  <div class="section-row">
    <span class="section-title" style="margin:0;">Recent Products</span>
    <a href="/business/products.php">See all →</a>
  </div>
  <?php if (!$products): ?>
    <div class="card card-pad-lg" style="text-align:center;">
      <div class="text-muted" style="margin-bottom:12px;">No products yet. Add your first product to get started.</div>
      <a href="/business/product-edit.php" class="btn btn-primary btn-sm btn-auto">Add Product</a>
    </div>
  <?php else: ?>
    <div class="prod-grid">
      <?php foreach (array_slice($products, 0, 6) as $p):
        $img = $p['images'][0]['path'] ?? null; ?>
        <div class="prod-card">
          <div class="thumb" style="<?= $img ? '' : stripe_bg($p['placeholder_color']) ?>">
            <?php if ($img): ?><img src="<?= h($img) ?>" alt="<?= h($p['name']) ?>"><?php else: ?>
              <span style="font-family:monospace;font-size:10px;color:rgba(0,0,0,.22);"><?= h($p['category_name'] ?? '') ?></span>
            <?php endif; ?>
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
              <form method="post" action="/business/products.php" onsubmit="return confirm('Delete this product?');" style="display:inline;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                <button class="btn btn-danger btn-sm icon-only" aria-label="Delete"><?= ico('trash', 14, 'var(--danger)') ?></button>
              </form>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php dashboard_layout_end(); ?>
