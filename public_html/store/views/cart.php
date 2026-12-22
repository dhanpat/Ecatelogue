<?php if (!isset($vendor, $lines)) exit;
$cd  = $_SESSION[$cust_key] ?? [];
$err = $_SESSION['checkout_errors'] ?? []; unset($_SESSION['checkout_errors']);
$code    = $cd['coupon'] ?? '';
$coupon  = $code !== '' ? vendor_coupon_by_code($vid, $code) : null;
$problem = $code !== '' ? coupon_problem($coupon, $subtotal) : null;
$sum     = order_totals($vendor, $subtotal, $coupon);
$ways    = pay_ways($vendor);
$way     = isset($ways[$cd['pay_method'] ?? '']) ? $cd['pay_method'] : array_key_first($ways);
$field = function (string $name, string $label, string $attrs, bool $area = false) use ($cd, $err) {
    $val = h($cd[$name] ?? ''); $bad = $err[$name] ?? null;
    $a = "id=\"$name\" name=\"$name\" $attrs" . ($bad ? " aria-invalid=\"true\" aria-describedby=\"e-$name\"" : '');
    echo "<div class=\"f\"><label for=\"$name\">$label</label>" . ($area ? "<textarea rows=\"3\" $a>$val</textarea>" : "<input value=\"$val\" $a>") . ($bad ? "<small id=\"e-$name\">" . h($bad) . '</small>' : '') . '</div>';
};
if (!$lines): ?>
  <div class="empty"><h1>Your bag is empty</h1><?php foreach ($notices as $n): ?><p><?= h($n) ?></p><?php endforeach; ?><p>Pick something you like and it will wait for you here.</p><a class="btn" href="/">Look around the shop</a></div>
<?php return; endif; ?>

<div class="bagpage">
  <section>
    <h1 class="shop-h">Your bag</h1>
    <?php foreach ($notices as $n): ?><p class="warn"><?= h($n) ?></p><?php endforeach; ?>
    <?php foreach ($lines as $l): ?>
      <div class="line">
        <a class="pic" href="/?p=<?= $l['product_id'] ?>" style="<?= $l['image'] ? '' : stripe_bg($l['color']) ?>"><?php if ($l['image']): ?><img src="<?= h(thumb($l['image'])) ?>" alt=""><?php endif; ?></a>
        <div class="line-t"><strong><a href="/?p=<?= $l['product_id'] ?>"><?= h($l['name']) ?></a></strong>
          <?php if ($o = option_label($l['size'], $l['type'])): ?><span><?= h($o) ?></span><?php endif; ?>
          <span><?= fmt_inr($l['price']) ?> each</span>
          <form method="post" action="/" class="qty"><?= csrf_field() ?><input type="hidden" name="key" value="<?= h($l['key']) ?>"><input type="hidden" name="next" value="/?cart=1">
            <button name="op" value="dec" aria-label="One less">−</button><b><?= $l['qty'] ?></b><button name="op" value="inc" aria-label="One more">+</button></form>
        </div>
        <div class="line-a"><b><?= fmt_inr($l['price'] * $l['qty']) ?></b>
          <form method="post" action="/"><?= csrf_field() ?><input type="hidden" name="key" value="<?= h($l['key']) ?>"><input type="hidden" name="next" value="/?cart=1"><button class="rm" name="op" value="remove">Remove</button></form></div>
      </div>
    <?php endforeach; ?>

    <form method="post" action="/" class="coupon" id="coupon"><?= csrf_field() ?><input type="hidden" name="op" value="coupon">
      <label for="cpn">Have a coupon code?</label><div><input id="cpn" name="coupon" value="<?= h($code) ?>" maxlength="20" autocapitalize="characters" autocomplete="off"><button><?= $code !== '' && !$problem ? 'Change' : 'Apply' ?></button></div>
      <?php if ($problem): ?><small class="bad"><?= h($problem) ?></small><?php elseif ($sum['discount'] > 0): ?><small class="good"><?= h($code) ?> takes off <?= fmt_inr($sum['discount']) ?>.</small><?php endif; ?></form>

    <dl class="sum">
      <dt>Items</dt><dd><?= fmt_inr($sum['subtotal']) ?></dd>
      <?php if ($sum['discount'] > 0): ?><dt>Discount</dt><dd>-<?= fmt_inr($sum['discount']) ?></dd><?php endif; ?>
      <dt>Delivery</dt><dd><?= fee_text($sum['delivery_fee']) ?></dd>
      <dt class="t"><?= $sum['delivery_fee'] === null ? 'Total before delivery' : 'To pay' ?></dt><dd class="t"><?= fmt_inr($sum['total']) ?></dd>
    </dl>
    <?php if ($sum['to_free'] > 0): ?><p class="nudge">Add <?= fmt_inr($sum['to_free']) ?> more and delivery is free. <a href="/">Keep looking</a></p><?php endif; ?>
  </section>

  <section id="checkout">
    <h2 class="shop-h">Where should we send it?</h2>
    <?php if (!empty($err['bag'])): ?><p class="warn"><?= h($err['bag']) ?></p><?php elseif ($err): ?><p class="warn">Please check the fields marked below.</p><?php endif; ?>
    <?php if ($vendor['is_paused']): ?><p class="warn"><?= h($vendor['pause_note'] ?: 'Orders are paused right now.') ?></p>
    <?php elseif ($sum['short_of_min'] > 0): ?><p class="warn">The smallest order here is <?= fmt_inr($vendor['min_order']) ?>. Please add <?= fmt_inr($sum['short_of_min']) ?> more. <a href="/">Keep looking</a></p>
    <?php else: ?>
    <form method="post" action="/" class="co" id="coForm">
      <?= csrf_field() ?><input type="hidden" name="op" value="checkout">
      <?php
        $field('cust_name', 'Full name', 'required maxlength="120" autocomplete="name"');
        $field('cust_phone', 'Mobile number (WhatsApp if you have it)', 'required type="tel" inputmode="tel" maxlength="16" autocomplete="tel-national"');
        $field('cust_address', 'House number, street and area', 'required maxlength="500" autocomplete="street-address"', true);
      ?>
      <div class="two"><?php $field('cust_pin', 'PIN code', 'required inputmode="numeric" maxlength="6" autocomplete="postal-code"'); $field('cust_city', 'City', 'required maxlength="80" autocomplete="address-level2"'); ?></div>
      <?php $field('cust_email', 'Email (optional)', 'type="email" maxlength="150" autocomplete="email"'); $field('cust_note', 'Note for the shop (optional)', 'maxlength="500"'); ?>
      <input class="hp" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
      <fieldset class="ways"><legend>How will you pay?</legend>
        <?php foreach ($ways as $k => [$t, $d]): ?><label><input type="radio" name="pay_method" value="<?= $k ?>" <?= $k === $way ? 'checked' : '' ?>><span><b><?= $t ?></b><?= $d ?></span></label><?php endforeach; ?></fieldset>
      <button class="btn wide">Place order for <?= fmt_inr($sum['total']) ?></button>
      <p class="fine">Next, you send the order to the shop on WhatsApp. The shop uses your address only to deliver it.</p>
    </form>
    <script>document.getElementById('coForm').addEventListener('submit', e => { const b = e.target.querySelector('.btn'); if (b.disabled) e.preventDefault(); b.disabled = true; b.textContent = 'Placing your order…'; }); window.addEventListener('pageshow', e => { if (e.persisted) location.reload(); });</script>
    <?php endif; ?>
  </section>
</div>
