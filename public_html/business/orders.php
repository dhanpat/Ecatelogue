<?php
require __DIR__ . '/../includes/layout-dashboard.php';
require_once __DIR__ . '/../includes/commerce.php';
$v = require_login();
$vid = (int)$v['id'];

const PER_PAGE = 40;
$status = isset(ORDER_STATUSES[$_GET['status'] ?? '']) ? $_GET['status'] : '';
$q      = trim((string)($_GET['q'] ?? ''));
$page   = max(1, (int)($_GET['page'] ?? 1));
$rows   = vendor_orders($vid, $status, $q, PER_PAGE + 1, ($page - 1) * PER_PAGE);
$more   = count($rows) > PER_PAGE;
$rows   = array_slice($rows, 0, PER_PAGE);
$counts = vendor_order_counts($vid);
$link   = fn(array $over) => '/business/orders.php?' . http_build_query(array_filter(array_merge(['status' => $status, 'q' => $q], $over), fn($x) => $x !== ''));

dashboard_layout_start('orders', 'Orders');
?>
<form class="ord-search" method="get">
  <?php if ($status): ?><input type="hidden" name="status" value="<?= h($status) ?>"><?php endif; ?>
  <input class="input" type="search" name="q" value="<?= h($q) ?>" placeholder="Search by order number, name, phone or city" aria-label="Search orders">
</form>
<nav class="ord-tabs" aria-label="Order status">
  <a href="<?= h($link(['status' => ''])) ?>" class="<?= $status === '' ? 'is-active' : '' ?>">All <b><?= array_sum($counts) ?></b></a>
  <?php foreach (ORDER_STATUSES as $k => $label): ?>
    <a href="<?= h($link(['status' => $k])) ?>" class="<?= $status === $k ? 'is-active' : '' ?>"><?= $label ?> <b><?= (int)($counts[$k] ?? 0) ?></b></a>
  <?php endforeach; ?>
</nav>

<?php if (!$rows): ?>
  <div class="card card-pad-lg" style="text-align:center;padding:52px 24px;">
    <?php if ($q !== '' || $status): ?>
      <h3>No orders match</h3>
      <p class="text-muted" style="margin-top:6px;"><a href="/business/orders.php">Show all orders</a></p>
    <?php else: ?>
      <h3>Your order book is empty</h3>
      <p class="text-muted" style="margin:6px auto 16px;max-width:420px;line-height:1.6;">Every order placed on your store is written down here with the items, address and total, even if the customer forgets to press send on WhatsApp.</p>
      <a href="/business/share.php" class="btn btn-primary btn-auto">Share your store link</a>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="card ord-list">
    <?php foreach ($rows as $o): ?>
      <a class="ord-row" href="/business/order.php?id=<?= (int)$o['id'] ?>">
        <span class="ord-img"><?php if ($o['first_image']): ?><img src="<?= h(thumb($o['first_image'])) ?>" alt="" loading="lazy"><?php endif; ?></span>
        <span class="ord-main">
          <strong>#<?= (int)$o['number'] ?> · <?= h($o['cust_name']) ?></strong>
          <span><?= h($o['first_item']) ?><?= $o['line_count'] > 1 ? ' and ' . ($o['line_count'] - 1) . ' more' : '' ?></span>
          <span><?= h($o['cust_city']) ?> · <?= h(date('j M, g:i a', strtotime($o['created_at']))) ?></span>
        </span>
        <span class="ord-end">
          <strong><?= fmt_inr($o['total']) ?></strong>
          <span class="st st-<?= h($o['status']) ?>"><?= ORDER_STATUSES[$o['status']] ?></span>
          <?php if ($o['pay_status'] !== 'unpaid'): ?><span class="st pay-<?= h($o['pay_status']) ?>"><?= $o['pay_status'] === 'paid' ? 'Paid' : 'Check payment' ?></span><?php endif; ?>
        </span>
      </a>
    <?php endforeach; ?>
  </div>
  <div style="display:flex;justify-content:space-between;margin-top:14px;">
    <?= $page > 1 ? '<a class="btn btn-ghost btn-sm btn-auto" href="' . h($link(['page' => $page - 1])) . '">Newer</a>' : '<span></span>' ?>
    <?= $more ? '<a class="btn btn-ghost btn-sm btn-auto" href="' . h($link(['page' => $page + 1])) . '">Older</a>' : '' ?>
  </div>
<?php endif; ?>
<?php dashboard_layout_end(); ?>
