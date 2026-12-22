<?php
require __DIR__ . '/../includes/layout-dashboard.php';
require_once __DIR__ . '/../includes/commerce.php';
$v = require_login();
$vid = (int)$v['id'];
$err = ''; $old = ['kind' => 'percent'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'toggle') { vendor_coupon_toggle($vid, (int)$_POST['id']); redirect('/business/offers.php'); }
    if ($action === 'delete') { vendor_coupon_delete($vid, (int)$_POST['id']); $_SESSION['flash'] = 'Coupon deleted.'; redirect('/business/offers.php'); }
    $old = $_POST;
    try {
        $code = strtoupper(trim($_POST['code'] ?? ''));
        $kind = ($_POST['kind'] ?? '') === 'flat' ? 'flat' : 'percent';
        $val  = (float)($_POST['value'] ?? 0);
        $exp  = trim($_POST['expires_on'] ?? '');
        if (!preg_match('~^[A-Z0-9]{3,20}$~', $code)) throw new RuntimeException('Use 3 to 20 letters or numbers for the code, with no spaces.');
        if ($val <= 0 || ($kind === 'percent' && $val > 90)) throw new RuntimeException($kind === 'percent' ? 'Enter a percentage between 1 and 90.' : 'Enter the amount to take off.');
        if ($exp !== '' && (!($d = DateTime::createFromFormat('Y-m-d', $exp)) || $exp < date('Y-m-d'))) throw new RuntimeException('The last date must be today or later.');
        foreach (vendor_coupons($vid) as $c) if ($c['code'] === $code) throw new RuntimeException("You already have a coupon called $code.");
        vendor_coupon_create($vid, [
            'code' => $code, 'kind' => $kind, 'value' => $val,
            'max_discount' => $kind === 'percent' && (float)($_POST['max_discount'] ?? 0) > 0 ? (float)$_POST['max_discount'] : null,
            'min_order' => max(0, (float)($_POST['min_order'] ?? 0)), 'expires_on' => $exp ?: null,
            'use_limit' => (int)($_POST['use_limit'] ?? 0) > 0 ? (int)$_POST['use_limit'] : null,
        ]);
        $_SESSION['flash'] = "$code is live.";
        redirect('/business/offers.php');
    } catch (RuntimeException $e) { $err = $e->getMessage(); }
}

$coupons = vendor_coupons($vid);
$describe = function (array $c): string {
    $t = $c['kind'] === 'flat' ? fmt_inr($c['value']) . ' off' : (float)$c['value'] . '% off';
    if ($c['max_discount'] !== null) $t .= ', up to ' . fmt_inr($c['max_discount']);
    if ($c['min_order'] > 0) $t .= ' on orders over ' . fmt_inr($c['min_order']);
    return $t;
};
dashboard_layout_start('offers', 'Offers');
?>
<div class="two-col">
  <section>
    <div class="section-title">Your coupons</div>
    <?php if (!$coupons): ?><div class="card card-pad-lg text-muted" style="line-height:1.6;">No coupons yet. A code is an easy way to thank repeat customers, or to see which WhatsApp group or Instagram post brought an order: give each one its own code.</div><?php endif; ?>
    <?php foreach ($coupons as $c): $problem = coupon_problem($c, 1e9); ?>
      <div class="card coupon <?= $c['is_active'] && !$problem ? '' : 'is-off' ?>">
        <div><strong><?= h($c['code']) ?></strong><p><?= h($describe($c)) ?></p>
          <p class="text-muted">Used <?= (int)$c['used_count'] ?><?= $c['use_limit'] ? ' of ' . (int)$c['use_limit'] : '' ?> time<?= $c['used_count'] == 1 ? '' : 's' ?><?= $c['expires_on'] ? ' · until ' . date('j M Y', strtotime($c['expires_on'])) : '' ?><?= !$c['is_active'] ? ' · paused' : ($problem ? ' · ended' : '') ?></p></div>
        <div class="coupon-act">
          <?php if ($c['is_active'] && !$problem): ?><a class="btn btn-secondary btn-sm" target="_blank" rel="noopener" href="https://wa.me/?text=<?= rawurlencode($describe($c) . " at {$v['name']} with code *{$c['code']}*" . ($c['expires_on'] ? ' until ' . date('j M', strtotime($c['expires_on'])) : '') . ".\n" . vendor_url($v)) ?>">Share</a><?php endif; ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn btn-ghost btn-sm" name="action" value="toggle"><?= $c['is_active'] ? 'Pause' : 'Resume' ?></button></form>
          <form method="post" onsubmit="return confirm('Delete <?= h($c['code']) ?>?');"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn btn-danger btn-sm" name="action" value="delete" aria-label="Delete"><?= ico('trash', 14, 'var(--danger)') ?></button></form>
        </div>
      </div>
    <?php endforeach; ?>
  </section>
  <section>
    <div class="section-title">Make a coupon</div>
    <form method="post" class="card card-pad-lg stack">
      <?= csrf_field() ?><input type="hidden" name="action" value="add">
      <?php if ($err): ?><div class="alert alert-err" style="margin:0;"><?= h($err) ?></div><?php endif; ?>
      <div class="field"><label>Code</label><input name="code" required maxlength="20" placeholder="DIWALI10" style="text-transform:uppercase;" value="<?= h($old['code'] ?? '') ?>"></div>
      <div class="pair">
        <div class="field"><label>Type</label><select name="kind"><option value="percent">Percent off</option><option value="flat" <?= $old['kind'] === 'flat' ? 'selected' : '' ?>>Rupees off</option></select></div>
        <div class="field"><label>Value</label><input type="number" name="value" required min="1" step="1" placeholder="10" value="<?= h($old['value'] ?? '') ?>"></div>
      </div>
      <div class="pair">
        <div class="field"><label>Minimum order (₹)</label><input type="number" name="min_order" min="0" placeholder="None" value="<?= h($old['min_order'] ?? '') ?>"></div>
        <div class="field"><label>Most it can take off (₹)</label><input type="number" name="max_discount" min="0" placeholder="No cap" value="<?= h($old['max_discount'] ?? '') ?>"></div>
      </div>
      <div class="pair">
        <div class="field"><label>Last date</label><input type="date" name="expires_on" min="<?= date('Y-m-d') ?>" value="<?= h($old['expires_on'] ?? '') ?>"></div>
        <div class="field"><label>Total uses</label><input type="number" name="use_limit" min="0" placeholder="No limit" value="<?= h($old['use_limit'] ?? '') ?>"></div>
      </div>
      <button class="btn btn-primary">Create coupon</button>
    </form>
  </section>
</div>
<?php dashboard_layout_end(); ?>
