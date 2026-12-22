<?php
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/icons.php';

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = $_POST['email'] ?? '';
    $pass  = $_POST['password'] ?? '';
    if (login_vendor($email, $pass)) {
        redirect(safe_next($_GET['next'] ?? '', '/business/'));
    }
    $err = 'Invalid email or password. Please try again.';
}
if (current_vendor()) redirect('/business/');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Log in · ecatalogue</title>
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
      <h2>Welcome back — your store is one tap away.</h2>
      <p>Manage your catalogue, update stock, and share your latest collection with customers on WhatsApp.</p>
      <ul>
        <li><?= ico('check', 18, '#fff') ?> Update products in seconds</li>
        <li><?= ico('check', 18, '#fff') ?> Share your store link anywhere</li>
        <li><?= ico('check', 18, '#fff') ?> Take orders right on WhatsApp</li>
      </ul>
    </div>
    <div style="color:rgba(255,255,255,.5);font-size:12px;">© <?= date('Y') ?> ecatalogue</div>
  </aside>
  <main class="auth-main">
    <h1>Log in</h1>
    <p>Enter your email and password to open your dashboard.</p>
    <?php if ($err): ?><div class="alert alert-err"><?= h($err) ?></div><?php endif; ?>
    <form method="post" novalidate>
      <?= csrf_field() ?>
      <div class="field">
        <label>Email</label>
        <input type="email" name="email" required autofocus value="<?= h($_POST['email'] ?? '') ?>" placeholder="you@shop.com">
      </div>
      <div class="field">
        <label>Password</label>
        <input type="password" name="password" required placeholder="Your password">
      </div>
      <button type="submit" class="btn btn-primary">Log in to dashboard</button>
    </form>
    <div class="switch">Don't have a store yet? <a href="/register">Create one free</a></div>
  </main>
</div>
</body>
</html>
