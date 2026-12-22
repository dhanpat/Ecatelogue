<?php
require __DIR__ . '/../includes/layout-dashboard.php';
$v   = require_login();
$vid = (int)$v['id'];
$products  = vendor_products($vid);
$counts    = vendor_order_counts($vid);
$nums      = vendor_numbers($vid, 30);
$recent    = vendor_orders($vid, '', '', 6);
$top       = vendor_top_products($vid, 30, 5);
$new       = (int)($counts['new'] ?? 0);
$to_send   = (int)($counts['confirmed'] ?? 0) + (int)($counts['packed'] ?? 0);
$store_url = vendor_url($v);
$no_photo  = count(array_filter($products, fn($p) => !$p['images']));

// What still stands between this store and its first order.
$steps = [
    ['Add at least 5 products', count($products) >= 5, '/business/product-edit.php'],
    ['Give every product a photo', $products && !$no_photo, '/business/products.php'],
    ['Add your UPI ID so customers can pay you', (bool)$v['upi_id'], '/business/settings.php#payments'],
    ['Set your delivery charge and dispatch time', $v['delivery_fee'] > 0 || $v['dispatch_note'], '/business/settings.php#delivery'],
    ['Write two lines about your shop', (bool)$v['about'], '/business/settings.php'],
];
$left = array_filter($steps, fn($s) => !$s[1]);

dashboard_layout_start('home', 'Namaste, ' . $v['name'], '<a class="btn btn-secondary btn-sm btn-auto" href="' . h($store_url) . '" target="_blank" rel="noopener">View store</a>');
?>
<?php if ($v['is_paused']): ?><div class="alert alert-err">Your store is paused and is not taking orders. <a href="/business/settings.php#pause">Open it again</a></div><?php endif; ?>

<div class="todo">
  <a href="/business/orders.php?status=new" class="<?= $new ? 'is-hot' : '' ?>"><b><?= $new ?></b><span>new order<?= $new === 1 ? '' : 's' ?> to confirm</span></a>
  <a href="/business/orders.php?status=<?= ($counts['confirmed'] ?? 0) ? 'confirmed' : 'packed' ?>"><b><?= $to_send ?></b><span>to pack or send</span></a>
</div>

<div class="section-title">Last 30 days</div>
<div class="nums card">
  <div><b><?= number_format($nums['visits']) ?></b><span>store visits</span></div>
  <div><b><?= (int)$nums['orders'] ?></b><span>orders</span></div>
  <div><b><?= fmt_inr($nums['sales']) ?></b><span>order value</span></div>
  <div><b><?= (int)$nums['customers'] ?></b><span>customers</span></div>
</div>

<div class="two-col">
  <section>
    <div class="section-row"><span class="section-title" style="margin:0;">Latest orders</span><?php if ($recent): ?><a href="/business/orders.php">All orders</a><?php endif; ?></div>
    <?php if (!$recent): ?>
      <div class="card card-pad-lg text-muted" style="line-height:1.6;">No orders yet. Share your link with ten regular customers first and ask them to place one real order. It is the quickest way to find what is missing. <a href="/business/share.php">Share now</a></div>
    <?php else: ?>
      <div class="card ord-list">
        <?php foreach ($recent as $o): ?>
          <a class="ord-row" href="/business/order.php?id=<?= (int)$o['id'] ?>">
            <span class="ord-img"><?php if ($o['first_image']): ?><img src="<?= h(thumb($o['first_image'])) ?>" alt="" loading="lazy"><?php endif; ?></span>
            <span class="ord-main"><strong>#<?= (int)$o['number'] ?> · <?= h($o['cust_name']) ?></strong><span><?= h($o['cust_city']) ?> · <?= h(date('j M, g:i a', strtotime($o['created_at']))) ?></span></span>
            <span class="ord-end"><strong><?= fmt_inr($o['total']) ?></strong><span class="st st-<?= h($o['status']) ?>"><?= ORDER_STATUSES[$o['status']] ?></span></span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
  <section>
    <?php if ($left): ?>
      <div class="section-title">Get your store ready (<?= count($steps) - count($left) ?> of <?= count($steps) ?>)</div>
      <div class="card steps" style="margin-bottom:24px;">
        <?php foreach ($steps as [$t, $done, $href]): ?><a href="<?= $href ?>" class="<?= $done ? 'is-done' : '' ?>"><i><?= $done ? ico('check', 14, '#fff', 3) : '' ?></i><?= h($t) ?></a><?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php if ($top): ?>
      <div class="section-title">What people look at (30 days)</div>
      <table class="card top-table"><thead><tr><th>Product</th><th>Views</th><th>Ordered</th></tr></thead><tbody>
        <?php foreach ($top as $t): ?><tr><td><a href="/business/product-edit.php?id=<?= (int)$t['id'] ?>"><?= h($t['name']) ?></a></td><td><?= (int)$t['views'] ?></td><td><?= (int)$t['sold'] ?></td></tr><?php endforeach; ?>
      </tbody></table>
      <p class="text-muted" style="font-size:13px;margin-top:8px;line-height:1.5;">Many views but no orders usually means the price, the photos or a missing size needs a second look.</p>
    <?php endif; ?>
  </section>
</div>
<?php dashboard_layout_end(); ?>
