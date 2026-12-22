<?php
require __DIR__ . '/../includes/layout-dashboard.php';
require_once __DIR__ . '/../includes/commerce.php';
$v   = require_login();
$vid = (int)$v['id'];
$id  = (int)($_GET['id'] ?? 0);
$o   = vendor_order_get($vid, $id);
if (!$o) redirect('/business/orders.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'status') {
        $s = (string)($_POST['status'] ?? '');
        $ship = $s === 'shipped';
        vendor_order_set_status($vid, $id, $s,
            $ship ? mb_substr(trim($_POST['courier'] ?? ''), 0, 60) : null,
            $ship ? mb_substr(trim($_POST['tracking_no'] ?? ''), 0, 60) : null);
        $_SESSION['flash'] = 'Order marked ' . strtolower(ORDER_STATUSES[$s] ?? $s) . '. Now let the customer know.';
    } elseif ($action === 'pay') {
        vendor_order_set_payment($vid, $id, ($_POST['pay_status'] ?? '') === 'paid' ? 'paid' : 'unpaid');
        $_SESSION['flash'] = 'Payment updated.';
    }
    redirect('/business/order.php?id=' . $id);
}

// Packing slip: a plain page that prints on one sheet.
if (isset($_GET['slip'])): ?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Order <?= (int)$o['number'] ?></title>
<style>
  body{font:14px/1.5 system-ui,sans-serif;color:#111;max-width:680px;margin:24px auto;padding:0 20px}
  h1{font-size:20px;margin:0}table{width:100%;border-collapse:collapse;margin:18px 0}
  th,td{border-bottom:1px solid #bbb;padding:7px 4px;text-align:left;vertical-align:top}th{font-size:12px}td:last-child,th:last-child,td:nth-child(3),th:nth-child(3){text-align:right}
  .addr{border:2px solid #111;padding:14px 16px;margin:22px 0;font-size:17px;line-height:1.45}.addr small{display:block;font-size:12px}
  .top{display:flex;justify-content:space-between;gap:20px}button{font:inherit;padding:8px 14px}@media print{button{display:none}}
</style></head><body>
<div class="top"><div><h1><?= h($v['name']) ?></h1><?= nl2br(h($v['address'] ?? '')) ?></div>
<div style="text-align:right">Order <strong>#<?= (int)$o['number'] ?></strong><br><?= h(date('j M Y', strtotime($o['created_at']))) ?><br><button onclick="print()">Print</button></div></div>
<div class="addr"><small>Deliver to</small><strong><?= h($o['cust_name']) ?></strong><br><?= nl2br(h($o['cust_address'])) ?><br><?= h($o['cust_city']) ?> - <strong><?= h($o['cust_pin']) ?></strong><br>Phone: <?= h($o['cust_phone']) ?></div>
<table><thead><tr><th>S.No.</th><th>Item</th><th>Qty</th><th>Amount</th></tr></thead><tbody>
<?php foreach ($o['items'] as $n => $i): ?><tr><td><?= $n + 1 ?></td><td><?= h($i['name']) ?><?= option_label($i['size'], $i['type']) ? '<br>' . h(option_label($i['size'], $i['type'])) : '' ?></td><td><?= (int)$i['qty'] ?></td><td><?= fmt_inr($i['price'] * $i['qty']) ?></td></tr><?php endforeach; ?>
<?php if ($o['discount'] > 0): ?><tr><td></td><td>Discount (<?= h($o['coupon_code']) ?>)</td><td></td><td>-<?= fmt_inr($o['discount']) ?></td></tr><?php endif; ?>
<tr><td></td><td>Delivery</td><td></td><td><?= $o['delivery_fee'] === null ? 'To be agreed' : fee_text($o['delivery_fee']) ?></td></tr>
<tr><td></td><td><strong>Total</strong></td><td></td><td><strong><?= fmt_inr($o['total']) ?></strong></td></tr></tbody></table>
<p><?= $o['pay_status'] === 'paid' ? 'Payment received.' : ($o['pay_method'] === 'cod' ? 'Cash on delivery: collect ' . fmt_inr($o['total']) . '.' : 'Payment pending.') ?></p>
<?php if ($o['cust_note']): ?><p>Customer note: <?= h($o['cust_note']) ?></p><?php endif; ?>
</body></html>
<?php exit; endif;

$flow = ['new' => 'confirmed', 'confirmed' => 'packed', 'packed' => 'shipped', 'shipped' => 'delivered'];
$next = $flow[$o['status']] ?? null;
$verb = ['confirmed' => 'Confirm order', 'packed' => 'Mark packed', 'shipped' => 'Mark shipped', 'delivered' => 'Mark delivered'];
$repeat = count(array_filter(vendor_orders($vid, '', $o['cust_phone'], 50), fn($x) => $x['cust_phone'] === $o['cust_phone'] && $x['id'] != $o['id'] && $x['status'] !== 'cancelled'));

$action = '<a class="btn btn-secondary btn-sm btn-auto" href="/business/orders.php">All orders</a>';
dashboard_layout_start('orders', 'Order #' . $o['number'], $action);
?>
<div class="od">
  <div class="od-main">
    <div class="card card-pad-lg">
      <div class="od-top">
        <div><span class="st st-<?= h($o['status']) ?>"><?= ORDER_STATUSES[$o['status']] ?></span>
          <span class="text-muted" style="font-size:13px;margin-left:8px;"><?= h(date('D j M Y, g:i a', strtotime($o['created_at']))) ?></span></div>
        <a href="?id=<?= $id ?>&amp;slip=1" target="_blank" class="btn btn-ghost btn-sm btn-auto">Print packing slip</a>
      </div>
      <table class="od-items">
        <?php foreach ($o['items'] as $i): ?>
          <tr>
            <td class="pic"><?php if ($i['image']): ?><img src="<?= h(thumb($i['image'])) ?>" alt=""><?php endif; ?></td>
            <td><strong><?= h($i['name']) ?></strong><?php if ($l = option_label($i['size'], $i['type'])): ?><span><?= h($l) ?></span><?php endif; ?><span><?= (int)$i['qty'] ?> × <?= fmt_inr($i['price']) ?></span></td>
            <td class="amt"><?= fmt_inr($i['price'] * $i['qty']) ?></td>
          </tr>
        <?php endforeach; ?>
      </table>
      <dl class="od-sum">
        <dt>Items</dt><dd><?= fmt_inr($o['subtotal']) ?></dd>
        <?php if ($o['discount'] > 0): ?><dt>Discount (<?= h($o['coupon_code']) ?>)</dt><dd>-<?= fmt_inr($o['discount']) ?></dd><?php endif; ?>
        <dt>Delivery</dt><dd><?= $o['delivery_fee'] === null ? 'To be agreed' : fee_text($o['delivery_fee']) ?></dd>
        <dt class="t"><?= $o['delivery_fee'] === null ? 'Total before delivery' : 'Total' ?></dt><dd class="t"><?= fmt_inr($o['total']) ?></dd>
      </dl>
    </div>

    <div class="card card-pad-lg">
      <div class="od-top"><h3>Payment</h3><span class="st pay-<?= h($o['pay_status']) ?>"><?= PAY_STATUSES[$o['pay_status']] ?></span></div>
      <p class="text-muted" style="font-size:14px;line-height:1.6;margin:8px 0 12px;">
        <?php if ($o['pay_status'] === 'claimed'): ?>
          The customer says they have paid<?= $o['pay_ref'] ? ' (reference <strong>' . h($o['pay_ref']) . '</strong>)' : '' ?>. Check that <?= fmt_inr($o['total']) ?> reached your bank or UPI app before you mark it paid.
        <?php elseif ($o['pay_status'] === 'paid'): ?>You marked this order as paid.<?= $o['pay_ref'] ? ' Reference ' . h($o['pay_ref']) . '.' : '' ?>
        <?php elseif ($o['pay_method'] === 'cod'): ?>Cash on delivery. Collect <?= fmt_inr($o['total']) ?>.
        <?php elseif ($o['delivery_fee'] === null): ?>Not paid yet. You had no delivery charge set when this order came in, so agree delivery and payment with the customer. <a href="/business/settings.php#delivery">Set your terms</a> for the next orders.
        <?php elseif ($v['upi_id']): ?>Not paid yet. The customer's order page shows your UPI code with the exact amount.
        <?php else: ?>Not paid yet. <a href="/business/settings.php#payments">Add your UPI ID</a> and customers will see a code with the exact amount.<?php endif; ?>
      </p>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="pay">
        <?php if ($o['pay_status'] !== 'paid'): ?>
          <button class="btn btn-secondary btn-sm btn-auto" name="pay_status" value="paid">Mark as paid</button>
          <?php if ($o['pay_method'] !== 'cod' && $o['pay_status'] === 'unpaid' && $v['upi_id'] && $o['delivery_fee'] !== null && !in_array($o['status'], ['cancelled'], true)): ?>
            <a class="btn btn-ghost btn-sm btn-auto" target="_blank" rel="noopener" href="<?= h(wa_link($o['cust_phone'], seller_reply_text($v, $o, 'payment'))) ?>">Remind on WhatsApp</a>
          <?php endif; ?>
        <?php else: ?><button class="btn btn-ghost btn-sm btn-auto" name="pay_status" value="unpaid">Undo</button><?php endif; ?>
      </form>
    </div>
  </div>

  <aside class="od-side">
    <div class="card card-pad-lg">
      <h3>Next step</h3>
      <?php if ($next): ?>
        <form method="post" style="margin-top:12px;display:flex;flex-direction:column;gap:10px;">
          <?= csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="status" value="<?= $next ?>">
          <?php if ($next === 'shipped'): ?>
            <div class="field"><label>Courier (optional)</label><input name="courier" maxlength="60" list="couriers" placeholder="India Post"></div>
            <div class="field"><label>Tracking number (optional)</label><input name="tracking_no" maxlength="60"></div>
            <datalist id="couriers"><option>India Post</option><option>DTDC</option><option>Delhivery</option><option>Blue Dart</option><option>Shree Maruti</option></datalist>
          <?php endif; ?>
          <button class="btn btn-primary"><?= $verb[$next] ?></button>
        </form>
      <?php endif; ?>
      <a class="btn btn-green" style="margin-top:10px;" target="_blank" rel="noopener" href="<?= h(wa_link($o['cust_phone'], seller_reply_text($v, $o, $o['status']))) ?>"><?= ico('chat', 17, '#fff') ?> Send “<?= $o['status'] === 'new' ? 'received' : strtolower(ORDER_STATUSES[$o['status']]) ?>” message</a>
      <details style="margin-top:12px;"><summary style="cursor:pointer;font-size:13px;color:var(--text-muted);">See the message</summary>
        <pre class="msg"><?= h(seller_reply_text($v, $o, $o['status'])) ?></pre></details>
      <?php if (!in_array($o['status'], ['cancelled', 'delivered'], true)): ?>
        <form method="post" onsubmit="return confirm('Cancel order #<?= (int)$o['number'] ?>?');" style="margin-top:12px;"><?= csrf_field() ?><input type="hidden" name="action" value="status"><button class="linkish" name="status" value="cancelled">Cancel this order</button></form>
      <?php elseif ($o['status'] === 'cancelled'): ?>
        <form method="post" style="margin-top:12px;"><?= csrf_field() ?><input type="hidden" name="action" value="status"><button class="linkish" name="status" value="new">Reopen this order</button></form>
      <?php endif; ?>
    </div>
    <div class="card card-pad-lg">
      <h3>Customer</h3>
      <p style="margin-top:8px;line-height:1.65;font-size:15px;"><strong><?= h($o['cust_name']) ?></strong><br><?= nl2br(h($o['cust_address'])) ?><br><?= h($o['cust_city']) ?> - <?= h($o['cust_pin']) ?><br><a href="tel:<?= h($o['cust_phone']) ?>"><?= h($o['cust_phone']) ?></a><?= $o['cust_email'] ? '<br>' . h($o['cust_email']) : '' ?></p>
      <?php if ($repeat): ?><p style="margin-top:10px;font-size:13px;color:var(--green);font-weight:600;">Repeat customer: <?= $repeat ?> other order<?= $repeat > 1 ? 's' : '' ?></p><?php endif; ?>
      <?php if ($o['cust_note']): ?><p class="note-box"><?= nl2br(h($o['cust_note'])) ?></p><?php endif; ?>
      <?php if ($o['courier'] || $o['tracking_no']): ?><p style="margin-top:10px;font-size:14px;">Sent by <?= h(trim($o['courier'] . ' ' . $o['tracking_no'])) ?></p><?php endif; ?>
    </div>
  </aside>
</div>
<?php dashboard_layout_end(); ?>
