<?php
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/icons.php';

$err = '';
$old = ['name'=>mb_substr(trim((string)($_GET['name'] ?? '')), 0, 80),'email'=>'','phone'=>'','tagline'=>'','kind'=>''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $old = array_merge($old, array_map(fn($x) => trim((string)$x), array_intersect_key($_POST, $old)));
    $pw  = $_POST['password'] ?? '';
    try {
        if (strlen($pw) < 6) throw new RuntimeException('Password must be at least 6 characters.');
        if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Please enter a valid email.');
        if (strlen(preg_replace('~\D~', '', $old['phone'])) !== 10) throw new RuntimeException('Please enter your 10-digit WhatsApp number, without 0 or +91.');
        if (strlen($old['name']) < 2) throw new RuntimeException('Please enter your store name.');
        create_vendor($old['name'], $old['email'], $old['phone'], $pw, $old['tagline'], '', $old['kind']);
        redirect('/business/?welcome=1');
    } catch (Throwable $e) {
        $err = $e instanceof PDOException ? 'We could not create the store just now. Please try again.' : $e->getMessage();
    }
}
if (current_vendor()) redirect('/business/');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Create store · ecatalogue</title>
<link rel="icon" type="image/png" href="<?= asset('/assets/img/favicon.png') ?>">
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset('/assets/css/style.css') ?>">
</head>
<body>
<div class="auth-wrap">
  <aside class="auth-side">
    <a href="/" style="color:#fff;display:inline-flex;align-items:center;gap:10px;font-weight:800;">
      <span style="width:34px;height:34px;border-radius:10px;background:rgba(255,255,255,.15);display:flex;align-items:center;justify-content:center;">
        <svg width="18" height="18" viewBox="0 0 20 20" fill="none">
          <rect x="2" y="4" width="8" height="2.2" rx="1.1" fill="#fff"/>
          <rect x="2" y="8.5" width="16" height="2.2" rx="1.1" fill="rgba(255,255,255,.75)"/>
          <rect x="2" y="13" width="12" height="2.2" rx="1.1" fill="rgba(255,255,255,.5)"/>
        </svg>
      </span>
      <span>ecatalogue</span>
    </a>
    <div>
      <h2>Create your shop catalogue in minutes.</h2>
      <p>Your products, your prices, your customers. Share one link and take orders directly.</p>
      <ul>
        <li><?= ico('check', 18, '#fff') ?> Free to start, no card required</li>
        <li><?= ico('check', 18, '#fff') ?> You get <strong>yourshop.<?= h(cfg('apex_domain')) ?></strong></li>
        <li><?= ico('check', 18, '#fff') ?> Orders reach your dashboard and your WhatsApp</li>
      </ul>
    </div>
    <div style="color:rgba(255,255,255,.5);font-size:12px;">© <?= date('Y') ?> ecatalogue</div>
  </aside>
  <main class="auth-main">
    <h1>Create your store</h1>
    <p>A few quick details and you'll be in your dashboard.</p>
    <?php if ($err): ?><div class="alert alert-err"><?= h($err) ?></div><?php endif; ?>
    <form method="post" novalidate>
      <?= csrf_field() ?>
      <div class="field">
        <label>Store name</label>
        <input type="text" name="name" required placeholder="e.g. Priya Fashion" value="<?= h($old['name']) ?>">
      </div>
      <div class="field">
        <label>What do you sell?</label>
        <select name="kind"><?php foreach (SHOP_KINDS as $k => [$l]): ?><option value="<?= $k ?>" <?= $old['kind'] === $k ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select>
      </div>
      <div class="field">
        <label>Tagline (optional)</label>
        <input type="text" name="tagline" placeholder="Kurtis • Dupattas • Accessories" value="<?= h($old['tagline']) ?>">
      </div>
      <div class="field">
        <label>Email</label>
        <input type="email" name="email" required placeholder="you@shop.com" value="<?= h($old['email']) ?>">
      </div>
      <div class="field">
        <label>WhatsApp number</label>
        <input type="tel" name="phone" required placeholder="10-digit mobile number" value="<?= h($old['phone']) ?>">
      </div>
      <div class="field">
        <label>Password</label>
        <input type="password" name="password" required minlength="6" placeholder="At least 6 characters">
      </div>
      <button type="submit" class="btn btn-primary">Launch my store</button>
    </form>
    <div class="switch">Already have an account? <a href="/login">Log in</a></div>
  </main>
</div>
</body>
</html>
