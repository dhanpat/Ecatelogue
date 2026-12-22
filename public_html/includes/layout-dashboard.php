<?php
// ─── Ecatalogue — Dashboard layout (header + sidebar + outlet) ─
// Usage:
//   $active  = 'home'|'products'|'categories'|'settings'|'share';
//   $title   = 'Dashboard';
//   $action  = optional right-side header HTML
//   require dashboard_layout_start($active, $title, $action);
//   // ... screen content
//   require dashboard_layout_end();

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/icons.php';

function dashboard_layout_start(string $active, string $title, string $action_html = ''): void {
    $v = require_login();
    $store_url = vendor_url($v);
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    $welcome = !empty($_GET['welcome']);
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?> · ecatalogue</title>
<link rel="icon" type="image/png" href="<?= asset('/assets/img/favicon.png') ?>">
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset('/assets/css/style.css') ?>">
</head>
<body>
<?php if ($welcome): ?>
  <div class="flash-sticky">Welcome to ecatalogue — your store is live!</div>
  <script>setTimeout(()=>document.querySelector('.flash-sticky')?.remove(), 3500);</script>
<?php elseif ($flash): ?>
  <div class="flash-sticky"><?= h($flash) ?></div>
  <script>setTimeout(()=>document.querySelector('.flash-sticky')?.remove(), 2800);</script>
<?php endif; ?>
<div class="dash">
  <aside class="dash-side" id="dashSide">
    <div class="brand">
      <div class="brand-logo">
        <svg width="20" height="20" viewBox="0 0 20 20" fill="none">
          <rect x="2" y="4" width="9" height="2.5" rx="1.2" fill="rgba(255,255,255,0.95)"/>
          <rect x="2" y="8.5" width="16" height="2.5" rx="1.2" fill="rgba(255,255,255,0.7)"/>
          <rect x="2" y="13" width="13" height="2.5" rx="1.2" fill="rgba(255,255,255,0.45)"/>
        </svg>
      </div>
      <div>
        <div class="brand-name">ecatalogue</div>
        <div class="brand-sub"><?= h($v['name']) ?></div>
      </div>
    </div>
    <nav class="dash-nav">
      <a href="/business/"                class="<?= $active==='home' ? 'is-active' : '' ?>">        <?= ico('home', 18, $active==='home'?'#fff':'rgba(255,255,255,0.5)') ?> Dashboard</a>
      <a href="/business/products.php"    class="<?= $active==='products' ? 'is-active' : '' ?>">    <?= ico('grid', 18, $active==='products'?'#fff':'rgba(255,255,255,0.5)') ?> Products</a>
      <a href="/business/categories.php"  class="<?= $active==='categories' ? 'is-active' : '' ?>">  <?= ico('tag', 18, $active==='categories'?'#fff':'rgba(255,255,255,0.5)') ?> Categories</a>
      <a href="/business/settings.php"    class="<?= $active==='settings' ? 'is-active' : '' ?>">    <?= ico('gear', 18, $active==='settings'?'#fff':'rgba(255,255,255,0.5)') ?> Settings</a>
    </nav>
    <div class="dash-foot">
      <a href="<?= h($store_url) ?>" target="_blank" rel="noopener"><?= ico('eye', 15, 'rgba(255,255,255,.92)') ?> Preview Store</a>
      <a href="/business/share.php" class="share"><?= ico('share', 15, 'var(--accent)') ?> Share Store</a>
      <a href="/logout" style="background:transparent;border:1px solid rgba(255,255,255,.12);color:rgba(255,255,255,.7);"><?= ico('logout', 15, 'rgba(255,255,255,.7)') ?> Log out</a>
    </div>
  </aside>
  <div class="side-scrim" onclick="toggleSide()" style="display:none;"></div>
  <main class="dash-main">
    <header class="dash-head">
      <div style="display:flex;align-items:center;gap:12px;">
        <button class="mob-menu-btn" onclick="toggleSide()" aria-label="Menu"><?= ico('menu', 22, 'var(--text)') ?></button>
        <h1><?= h($title) ?></h1>
      </div>
      <div><?= $action_html ?></div>
    </header>
    <section class="dash-body">
<?php
}

function dashboard_layout_end(): void {
    ?>
    </section>
    <nav class="mob-tabs">
      <?php $uri = $_SERVER['REQUEST_URI']; ?>
      <a href="/business/"                class="<?= str_contains($uri,'/business/') && !preg_match('~(products|settings|categories|share)~',$uri) ? 'is-active':'' ?>">
        <?= ico('home', 22) ?> Home
      </a>
      <a href="/business/products.php"    class="<?= str_contains($uri,'products')   ? 'is-active':'' ?>"><?= ico('grid', 22) ?> Products</a>
      <a href="/business/settings.php"    class="<?= str_contains($uri,'settings')   ? 'is-active':'' ?>"><?= ico('gear', 22) ?> Settings</a>
    </nav>
  </main>
</div>
<script>
  function toggleSide(){
    const s = document.getElementById('dashSide');
    const sc = document.querySelector('.side-scrim');
    s.classList.toggle('is-open');
    sc.style.display = s.classList.contains('is-open') ? 'block' : 'none';
  }
</script>
<script src="<?= asset('/assets/js/app.js') ?>"></script>
</body>
</html>
<?php
}
