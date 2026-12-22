<?php
require __DIR__ . '/../includes/layout-dashboard.php';
$v = require_login();
$vid = (int)$v['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $pid = (int)($_POST['id'] ?? 0);
    if (($_POST['action'] ?? '') === 'delete') {
        $paths = vendor_product_delete($vid, $pid);
        if ($paths !== null) {
            foreach ($paths as $url) delete_upload($url);
            $_SESSION['flash'] = 'Product deleted.';
        }
    } elseif (($_POST['action'] ?? '') === 'stock') {
        vendor_product_set_stock($vid, $pid, !empty($_POST['in_stock']));
        if (!empty($_POST['ajax'])) { http_response_code(204); exit; }
    }
    redirect(safe_next($_POST['next'] ?? '', '/business/products.php'));
}

$q        = trim((string)($_GET['q'] ?? ''));
$products = vendor_products($vid, null, ['q' => $q]);
$store    = vendor_url($v);

$action = '<a class="btn btn-primary btn-sm btn-auto" href="/business/product-edit.php">' . ico('plus', 15, '#fff') . ' Add product</a>';
dashboard_layout_start('products', 'Products (' . count($products) . ')', $action);
?>

<?php if (!$products && $q === ''): ?>
  <div class="card card-pad-lg" style="text-align:center;padding:60px 24px;">
    <h3 style="margin-bottom:4px;">No products yet</h3>
    <p class="text-muted" style="margin-bottom:14px;">Add your first product and it shows up on your store right away.</p>
    <a href="/business/product-edit.php" class="btn btn-primary btn-auto">Add your first product</a>
  </div>
<?php else: ?>
  <form method="get" class="ord-search"><input class="input" type="search" name="q" value="<?= h($q) ?>" placeholder="Search your products" aria-label="Search your products"></form>
  <?php if (!$products): ?><p class="text-muted">Nothing matches “<?= h($q) ?>”. <a href="/business/products.php">Show all products</a></p><?php endif; ?>
  <div class="prod-grid">
    <?php foreach ($products as $p):
      $img = $p['images'][0]['path'] ?? null; $link = $store . '/?p=' . (int)$p['id']; ?>
      <div class="prod-card">
        <a class="thumb" href="/business/product-edit.php?id=<?= (int)$p['id'] ?>" style="<?= $img ? '' : stripe_bg($p['placeholder_color']) ?>">
          <?php if ($img): ?><img src="<?= h(thumb($img)) ?>" alt="<?= h($p['name']) ?>" loading="lazy">
          <?php else: ?><span style="font-size:12px;color:rgba(0,0,0,.45);">No photo yet</span><?php endif; ?>
          <?php if (count($p['images']) > 1): ?><span class="n-photos"><?= count($p['images']) ?> photos</span><?php endif; ?>
        </a>
        <div class="body">
          <div class="name"><?= h($p['name']) ?></div>
          <div class="row">
            <div class="price"><?= $p['price_varies'] ? '<small>from</small> ' : '' ?><?= fmt_inr($p['min_price']) ?>
              <?php if (!$p['has_variants'] && $p['mrp'] > $p['price']): ?><span class="mrp"><?= fmt_inr($p['mrp']) ?></span><?php endif; ?>
            </div>
            <form method="post" class="js-stock" style="margin-left:auto;">
              <?= csrf_field() ?><input type="hidden" name="action" value="stock"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
              <label class="switch"><input type="checkbox" name="in_stock" value="1" <?= $p['in_stock'] ? 'checked' : '' ?>><i></i><span><?= $p['in_stock'] ? 'In stock' : 'Sold out' ?></span></label>
              <noscript><button>Save</button></noscript>
            </form>
          </div>
          <div class="actions">
            <a href="/business/product-edit.php?id=<?= (int)$p['id'] ?>" class="btn btn-secondary btn-sm"><?= ico('edit', 14, 'var(--accent)') ?> Edit</a>
            <a href="https://wa.me/?text=<?= rawurlencode("*{$p['name']}* - " . ($p['price_varies'] ? 'from ' : '') . fmt_inr($p['min_price']) . "\n$link") ?>" target="_blank" rel="noopener" class="btn btn-secondary btn-sm"><?= ico('share', 14, 'var(--accent)') ?> Share</a>
            <form method="post" onsubmit="return confirm('Delete this product? Its photos are deleted too.');" style="display:contents;">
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
<script>
document.querySelectorAll('.js-stock input[type=checkbox]').forEach(c => c.addEventListener('change', async () => {
  const f = c.form, t = f.querySelector('.switch span'), fd = new FormData(f); fd.append('ajax', '1');
  t.textContent = 'Saving…';
  try { const r = await fetch(location.pathname, { method: 'POST', body: fd }); if (!r.ok) throw 0; }
  catch (e) { c.checked = !c.checked; alert('Could not save. Check your connection and try again.'); }
  t.textContent = c.checked ? 'In stock' : 'Sold out';
}));
</script>
<?php dashboard_layout_end(); ?>
