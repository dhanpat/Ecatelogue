<?php
require __DIR__ . '/../includes/layout-dashboard.php';
$v = require_login();

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $name    = trim($_POST['name'] ?? '');
        $tagline = trim($_POST['tagline'] ?? '');
        $phone   = preg_replace('~\D~', '', $_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $color   = preg_match('~^#[0-9A-Fa-f]{6}$~', $_POST['accent_color'] ?? '') ? $_POST['accent_color'] : '#4F76D8';
        if (strlen($name) < 2) throw new RuntimeException('Store name is required.');

        // Password change (optional)
        if (!empty($_POST['new_password'])) {
            if (strlen($_POST['new_password']) < 6) throw new RuntimeException('New password must be at least 6 characters.');
            if (!password_verify($_POST['current_password'] ?? '', $v['password_hash'])) throw new RuntimeException('Current password is incorrect.');
            vendor_update_password((int)$v['id'], password_hash($_POST['new_password'], PASSWORD_DEFAULT));
        }

        // Logo upload
        if (!empty($_FILES['logo']['name'])) {
            $url = save_upload($_FILES['logo'], 'logos');
            if ($url) vendor_update_logo((int)$v['id'], $url);
        }

        vendor_update_profile((int)$v['id'], [
            'name'         => $name,
            'tagline'      => $tagline,
            'phone'        => $phone,
            'address'      => $address,
            'accent_color' => $color,
        ]);

        $_SESSION['flash'] = 'Settings saved.';
        redirect('/business/settings.php');
    } catch (Throwable $e) {
        $err = $e->getMessage();
    }
}

// reload after possible update
$v = require_login();
$store_url = vendor_url($v);
dashboard_layout_start('settings', 'Store Settings');
?>

<?php if ($err): ?><div class="alert alert-err"><?= h($err) ?></div><?php endif; ?>

<form method="post" enctype="multipart/form-data" style="max-width:760px;">
  <?= csrf_field() ?>

  <div class="section-title">Store details</div>
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:20px;" class="form-grid">
    <div class="field"><label>Store name</label><input type="text" name="name" value="<?= h($v['name']) ?>" required></div>
    <div class="field"><label>Tagline</label><input type="text" name="tagline" value="<?= h($v['tagline'] ?? '') ?>" placeholder="Kurtis • Dupattas • Accessories"></div>
    <div class="field"><label>WhatsApp number (10-digit)</label><input type="tel" name="phone" value="<?= h($v['phone'] ?? '') ?>" placeholder="9876543210"></div>
    <div class="field"><label>Store email</label><input type="email" value="<?= h($v['email']) ?>" disabled style="background:var(--bg);"></div>
    <div class="field" style="grid-column:1/-1;"><label>Store address</label><textarea name="address" rows="2"><?= h($v['address'] ?? '') ?></textarea></div>
  </div>

  <div class="section-title">Brand colour</div>
  <div style="display:flex;gap:10px;margin-bottom:20px;">
    <?php foreach (['#4F76D8','#B85C38','#3D7A4F','#8B5AC4'] as $c): ?>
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

  <button type="submit" class="btn btn-primary btn-auto" style="min-width:200px;">Save Settings</button>
</form>

<style>@media(max-width:899px){.form-grid{grid-template-columns:1fr!important;}}</style>
<?php dashboard_layout_end(); ?>
