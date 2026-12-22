<?php if (!isset($vendor, $order)) exit;
$o = $order; $new = isset($_GET['new']); $steps = ['new' => 'Placed', 'confirmed' => 'Confirmed', 'packed' => 'Packed', 'shipped' => 'Shipped', 'delivered' => 'Delivered'];
$at  = array_search($o['status'], array_keys($steps), true);
$wa  = wa_link($vendor['phone'], customer_order_text($vendor, $o));
$tbc = $o['delivery_fee'] === null; // delivery not agreed yet, so there is no exact amount to pay
$pay = $vendor['upi_id'] && !$tbc && $o['pay_method'] !== 'cod' && $o['pay_status'] !== 'paid' && $o['status'] !== 'cancelled';
$upi = $is_sample ? 'Sample store. No payment is needed.' : ($pay ? upi_link($vendor, (float)$o['total'], "Order {$o['number']}") : '');
?>
<div class="orderpage">
  <header>
    <h1><?= $o['status'] === 'cancelled' ? 'This order was cancelled' : ($new ? 'Thank you, ' . h(explode(' ', $o['cust_name'])[0]) : 'Your order') ?></h1>
    <p>Order <b>#<?= (int)$o['number'] ?></b> · <?= h(date('j M Y, g:i a', strtotime($o['created_at']))) ?></p>
  </header>

  <?php if ($o['status'] !== 'cancelled'): ?>
  <ol class="track"><?php foreach (array_values($steps) as $i => $s): ?><li class="<?= $i <= $at ? 'done' : '' ?>" <?= $i === $at ? 'aria-current="step"' : '' ?>><?= $s ?></li><?php endforeach; ?></ol>
  <?php if ($o['status'] === 'shipped' && ($o['courier'] || $o['tracking_no'])): ?><p class="ship">Sent by <b><?= h($o['courier'] ?: 'courier') ?></b><?php if ($o['tracking_no']): ?>, tracking number <b><?= h($o['tracking_no']) ?></b> <button type="button" data-copy="<?= h($o['tracking_no']) ?>">Copy</button><?php endif; ?></p><?php endif; ?>
  <?php endif; ?>

  <?php if ($o['status'] === 'new'): ?>
  <section class="panel send">
    <h2><?= $new ? 'Now send it to the shop' : 'Waiting for the shop to confirm' ?></h2>
    <p><?= h($vendor['name']) ?> has your order. Send the WhatsApp message as well, so the shop can reply to you with stock and delivery.</p>
    <a class="btn wa wide" href="<?= h($wa) ?>" target="_blank" rel="noopener"><?= ico('chat', 19, '#fff') ?> Send order on WhatsApp</a>
  </section>
  <?php endif; ?>

  <?php if ($pay): ?>
  <section class="panel pay" id="pay">
    <?php if ($o['pay_status'] === 'claimed'): ?>
      <h2>Thank you, the shop will check your payment</h2><p>You told us you paid <?= fmt_inr($o['total']) ?><?= $o['pay_ref'] ? ' (reference ' . h($o['pay_ref']) . ')' : '' ?>. This page changes to “Paid” once the shop has seen it.</p>
    <?php else: ?>
      <h2>Pay <?= fmt_inr($o['total']) ?> by UPI</h2>
      <div class="pay-in">
        <div class="qr" data-qr="<?= h($upi) ?>"></div>
        <div>
          <?php if ($is_sample): ?><p><b>Do not pay.</b> This is a sample store, so the code does not ask for money. On a real store it opens the customer's UPI app with the amount filled in.</p>
          <?php else: ?><p>Scan with any UPI app. The amount is filled in for you. Check that the name shown is <b><?= h($vendor['upi_name'] ?: $vendor['name']) ?></b>.</p>
          <p class="copyrow"><span><?= h($vendor['upi_id']) ?></span><button type="button" data-copy="<?= h($vendor['upi_id']) ?>">Copy UPI ID</button></p>
          <a class="btn line-btn only-phone" href="<?= h($upi) ?>">Open my UPI app</a><?php endif; ?>
        </div>
      </div>
      <form method="post" action="/"><?= csrf_field() ?><input type="hidden" name="op" value="paid"><input type="hidden" name="token" value="<?= h($o['token']) ?>">
        <label for="ref">Paid? Add the UPI reference number if you have it</label><div><input id="ref" name="ref" maxlength="40" inputmode="numeric" placeholder="12 digits (optional)"><button>I have paid</button></div></form>
      <p class="fine">Never share your UPI PIN. You do not need a PIN to receive money or a refund.</p>
    <?php endif; ?>
  </section>
  <?php elseif ($o['pay_status'] === 'paid'): ?><p class="paid">Payment of <?= fmt_inr($o['total']) ?> received.</p>
  <?php elseif ($o['pay_method'] === 'cod' && $o['status'] !== 'cancelled'): ?><p class="paid">Please keep <?= fmt_inr($o['total']) ?> ready in cash when the parcel arrives.</p><?php endif; ?>

  <section class="memo">
    <h2>What you ordered</h2>
    <table><tbody>
      <?php foreach ($o['items'] as $i): ?><tr><td class="pic"><?php if ($i['image']): ?><img src="<?= h(thumb($i['image'])) ?>" alt=""><?php endif; ?></td><td><b><?= h($i['name']) ?></b><?= option_label($i['size'], $i['type']) ? '<br>' . h(option_label($i['size'], $i['type'])) : '' ?><br><?= (int)$i['qty'] ?> × <?= fmt_inr($i['price']) ?></td><td><?= fmt_inr($i['price'] * $i['qty']) ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <dl class="sum">
      <?php if ($o['discount'] > 0): ?><dt>Discount (<?= h($o['coupon_code']) ?>)</dt><dd>-<?= fmt_inr($o['discount']) ?></dd><?php endif; ?>
      <dt>Delivery</dt><dd><?= fee_text($o['delivery_fee']) ?></dd><dt class="t"><?= $tbc ? 'Total before delivery' : 'Total' ?></dt><dd class="t"><?= fmt_inr($o['total']) ?></dd></dl>
    <h2>Delivery address</h2>
    <p><?= h($o['cust_name']) ?><br><?= nl2br(h($o['cust_address'])) ?><br><?= h($o['cust_city']) ?> - <?= h($o['cust_pin']) ?><br><?= h($o['cust_phone']) ?></p>
  </section>
  <p class="fine">Save this page to follow your order. Anyone with this link can see it, so share it only with people you trust. <a href="/">Back to the shop</a></p>
</div>
<script src="<?= asset('/assets/js/qr.js') ?>"></script>
