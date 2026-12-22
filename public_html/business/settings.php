<?php
require __DIR__ . '/../includes/layout-dashboard.php';
require_once __DIR__ . '/../includes/commerce.php';
$v = require_login();

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $name    = trim($_POST['name'] ?? '');
        $tagline = trim($_POST['tagline'] ?? '');
        $phone   = clean_phone($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $color   = preg_match('~^#[0-9A-Fa-f]{6}$~', $_POST['accent_color'] ?? '') ? $_POST['accent_color'] : '#4F76D8';
        $text    = fn(string $k, int $max) => mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max);
        $money   = fn(string $k) => min(999999, max(0, (float)($_POST[$k] ?? 0)));
        $upi     = $text('upi_id', 100);
        // Blank means "not set"; free delivery has to be typed as 0.
        $fee  = trim((string)($_POST['delivery_fee'] ?? '')) === '' ? null : $money('delivery_fee');
        $free = trim((string)($_POST['free_delivery_above'] ?? '')) === '' ? null : $money('free_delivery_above');
        if (strlen($name) < 2) throw new RuntimeException('Store name is required.');
        if (!$phone) throw new RuntimeException('Please check your WhatsApp number. It should have 10 digits.');
        if ($upi !== '' && !valid_upi_id($upi)) throw new RuntimeException('That UPI ID does not look right. It should be like name@okhdfcbank. You will find it in your UPI app under your profile.');
        if ($fee === null && ($upi !== '' || !empty($_POST['cod_enabled']) || $free !== null)) throw new RuntimeException('Please enter your delivery charge, so customers see the full amount to pay. Type 0 if delivery is free.');

        // Password change (optional)
        if (!empty($_POST['new_password'])) {
            if (strlen($_POST['new_password']) < 6) throw new RuntimeException('New password must be at least 6 characters.');
            if (!password_verify($_POST['current_password'] ?? '', $v['password_hash'])) throw new RuntimeException('Current password is incorrect.');
            vendor_update_password((int)$v['id'], password_hash($_POST['new_password'], PASSWORD_DEFAULT));
        }

        // Logo upload
        if (!empty($_FILES['logo']['name'])) {
            $url = store_image($_FILES['logo'], 'logos');
            vendor_update_logo((int)$v['id'], $url);
            if (!empty($v['logo_path'])) delete_upload($v['logo_path']);
        }

        vendor_update_profile((int)$v['id'], [
            'name'         => $name,
            'tagline'      => $tagline,
            'phone'        => $phone,
            'address'      => $address,
            'accent_color' => $color,
            'city'         => $text('city', 80),
            'about'        => $text('about', 1200),
            'instagram'    => ltrim(preg_replace('~^(https?://)?(www\.)?instagram\.com/|[^A-Za-z0-9._@].*$~i', '', $text('instagram', 100)), '@'),
            'upi_id'       => $upi,
            'upi_name'     => $text('upi_name', 100),
            'cod_enabled'  => empty($_POST['cod_enabled']) ? 0 : 1,
            'delivery_fee' => $fee,
            'free_delivery_above' => $free,
            'min_order'    => $money('min_order'),
            'dispatch_note'=> $text('dispatch_note', 160),
            'returns_note' => $text('returns_note', 300),
            'is_paused'    => empty($_POST['is_paused']) ? 0 : 1,
            'pause_note'   => $text('pause_note', 160),
        ]);

        $_SESSION['flash'] = 'Settings saved.';
        redirect('/business/settings.php');
    } catch (Throwable $e) {
        $err = $e instanceof PDOException ? 'We could not save your settings. Please try again.' : $e->getMessage();
        // Show what they typed, not the saved values.
        foreach (VENDOR_EDITABLE as $k) if (isset($_POST[$k]) && is_string($_POST[$k])) $v[$k] = $_POST[$k];
        foreach (['cod_enabled', 'is_paused'] as $k) $v[$k] = !empty($_POST[$k]);
    }
}
$store_url = vendor_url($v);
dashboard_layout_start('settings', 'Store Settings');
?>

<?php if ($err): ?><div class="alert alert-err"><?= h($err) ?></div><?php endif; ?>

<form method="post" enctype="multipart/form-data" style="max-width:760px;">
  <?= csrf_field() ?>

  <div class="section-title">Store details</div>
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:20px;" class="form-grid">
    <div class="field"><label>Store name</label><input type="text" name="name" value="<?= h($v['name']) ?>" required></div>
    <div class="field"><label>Tagline</label><input type="text" name="tagline" value="<?= h($v['tagline'] ?? '') ?>" placeholder="Hand block printed cotton for the home"></div>
    <div class="field"><label>WhatsApp number (10-digit)</label><input type="tel" name="phone" value="<?= h($v['phone'] ?? '') ?>" placeholder="9876543210"></div>
    <div class="field"><label>Store email</label><input type="email" value="<?= h($v['email']) ?>" disabled style="background:var(--bg);"></div>
    <div class="field"><label>City</label><input type="text" name="city" maxlength="80" value="<?= h($v['city'] ?? '') ?>" placeholder="Jaipur"></div>
    <div class="field"><label>Instagram (optional)</label><input type="text" name="instagram" maxlength="100" value="<?= h($v['instagram'] ?? '') ?>" placeholder="yourshop"></div>
    <div class="field" style="grid-column:1/-1;"><label>About your shop</label><textarea name="about" rows="4" maxlength="1200" placeholder="Who makes the products, how long you have been selling, what you are known for. New customers read this before they trust you."><?= h($v['about'] ?? '') ?></textarea></div>
    <div class="field" style="grid-column:1/-1;"><label>Shop address</label><textarea name="address" rows="2"><?= h($v['address'] ?? '') ?></textarea></div>
  </div>

  <div class="section-title" id="payments">Payments</div>
  <div class="card card-pad-lg stack" style="margin-bottom:24px;">
    <p class="text-muted" style="font-size:14px;line-height:1.6;">Customers scan a UPI code that already has your ID and the exact order amount. The money goes from their bank to yours. We never hold it.</p>
    <div class="pair">
      <div class="field"><label>UPI ID</label><input type="text" name="upi_id" value="<?= h($v['upi_id'] ?? '') ?>" placeholder="yourname@okhdfcbank" autocapitalize="off" spellcheck="false"></div>
      <div class="field"><label>Name on that UPI account</label><input type="text" name="upi_name" maxlength="100" value="<?= h($v['upi_name'] ?? '') ?>" placeholder="As your bank shows it"></div>
    </div>
    <label class="check"><input type="checkbox" name="cod_enabled" value="1" <?= $v['cod_enabled'] ? 'checked' : '' ?>> Offer cash on delivery</label>
  </div>

  <div class="section-title" id="delivery">Delivery</div>
  <div class="card card-pad-lg stack" style="margin-bottom:24px;">
    <p class="text-muted" style="font-size:14px;line-height:1.6;">Type 0 if you deliver free. If you leave the charge empty, customers see “The shop will confirm” and you agree it with them on WhatsApp.</p>
    <div class="triple">
      <div class="field"><label>Delivery charge (₹)</label><input type="number" min="0" step="1" name="delivery_fee" value="<?= $v['delivery_fee'] !== null && $v['delivery_fee'] !== '' ? (float)$v['delivery_fee'] : '' ?>" placeholder="Not set"></div>
      <div class="field"><label>Free delivery above (₹)</label><input type="number" min="0" step="1" name="free_delivery_above" value="<?= $v['free_delivery_above'] !== null && $v['free_delivery_above'] !== '' ? (float)$v['free_delivery_above'] : '' ?>" placeholder="Never free"></div>
      <div class="field"><label>Smallest order (₹)</label><input type="number" min="0" step="1" name="min_order" value="<?= (float)$v['min_order'] ?: '' ?>" placeholder="Any amount"></div>
    </div>
    <div class="field"><label>Dispatch time</label><input type="text" name="dispatch_note" maxlength="160" value="<?= h($v['dispatch_note'] ?? '') ?>" placeholder="We dispatch in 2 working days. Delivery takes 4 to 6 days."></div>
    <div class="field"><label>Returns and exchange</label><textarea name="returns_note" rows="2" maxlength="300" placeholder="Exchange within 7 days if unused. Send us an opening video for damaged parcels."><?= h($v['returns_note'] ?? '') ?></textarea></div>
  </div>

  <div class="section-title" id="pause">Holiday or stock-taking</div>
  <div class="card card-pad-lg stack" style="margin-bottom:24px;">
    <label class="check"><input type="checkbox" name="is_paused" value="1" <?= $v['is_paused'] ? 'checked' : '' ?>> Pause orders. Customers can still look around.</label>
    <div class="field"><label>Message to show while paused</label><input type="text" name="pause_note" maxlength="160" value="<?= h($v['pause_note'] ?? '') ?>" placeholder="Closed for Diwali. Orders open again on 5 November."></div>
  </div>

  <div class="section-title">Brand colour</div>
  <div style="display:flex;gap:10px;margin-bottom:20px;flex-wrap:wrap;">
    <?php foreach (['#4F76D8','#B85C38','#3D7A4F','#8B5AC4','#2B4A6F','#A8324A','#1F6F78','#4A4038'] as $c): ?>
      <label style="cursor:pointer;">
        <input type="radio" name="accent_color" value="<?= $c ?>" <?= ($v['accent_color']??'')===$c?'checked':'' ?> style="display:none;" onchange="this.closest('div').querySelectorAll('span').forEach(s=>s.style.outline='');this.closest('label').querySelector('span').style.outline='3px solid '+this.value;">
        <span style="display:block;width:38px;height:38px;border-radius:11px;background:<?= $c ?>;outline:<?= ($v['accent_color']??'')===$c?'3px solid '.$c:'none' ?>;outline-offset:2px;"></span>
      </label>
    <?php endforeach; ?>
  </div>

  <div class="section-title">Logo (optional)</div>
  <div style="display:flex;align-items:center;gap:14px;margin-bottom:20px;">
    <?php if (!empty($v['logo_path'])): ?>
      <img src="<?= h($v['logo_path']) ?>" alt="" style="width:56px;height:56px;border-radius:12px;object-fit:cover;border:1px solid var(--border);">
    <?php else: ?>
      <div style="width:56px;height:56px;border-radius:12px;background:var(--accent-light);display:flex;align-items:center;justify-content:center;"><?= ico('share', 22, 'var(--accent)') ?></div>
    <?php endif; ?>
    <input type="file" name="logo" accept="image/*" class="input" style="padding:8px;flex:1;">
  </div>

  <!-- Store link card -->
  <div class="card" style="background:var(--accent-light);padding:18px;margin-bottom:20px;">
    <div class="flex items-center gap-2 mb-3" style="gap:8px;">
      <?= ico('link', 15, 'var(--accent)') ?>
      <span style="font-size:14px;color:var(--accent);font-weight:600;word-break:break-all;"><?= h($store_url) ?></span>
    </div>
    <div style="display:flex;gap:8px;">
      <a href="<?= h($store_url) ?>" target="_blank" class="btn btn-secondary btn-sm"><?= ico('eye',14,'var(--accent)') ?> Preview</a>
      <a href="/business/share.php" class="btn btn-secondary btn-sm"><?= ico('share',14,'var(--accent)') ?> Share</a>
    </div>
  </div>

  <div class="section-title">Change password (optional)</div>
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:20px;" class="form-grid">
    <div class="field"><label>Current password</label><input type="password" name="current_password" autocomplete="current-password"></div>
    <div class="field"><label>New password</label><input type="password" name="new_password" autocomplete="new-password" minlength="6"></div>
  </div>

  <div class="save-bar"><button type="submit" class="btn btn-primary btn-auto" style="min-width:200px;">Save settings</button></div>
</form>

<style>@media(max-width:899px){.form-grid{grid-template-columns:1fr!important;}}</style>
<?php dashboard_layout_end(); ?>
