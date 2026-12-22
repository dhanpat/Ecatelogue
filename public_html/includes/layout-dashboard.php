<?php
// ─── Ecatalogue — Dashboard layout (header + sidebar + outlet) ─
// Usage:
//   $active  = a key of DASH_NAV;
//   $title   = 'Dashboard';
//   $action  = optional right-side header HTML
//   require dashboard_layout_start($active, $title, $action);
//   // ... screen content
//   require dashboard_layout_end();

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/icons.php';

// key => [label, icon, link]
const DASH_NAV = [
    'home'       => ['Home', 'home', '/business/'],
    'orders'     => ['Orders', 'bag', '/business/orders.php'],
    'products'   => ['Products', 'grid', '/business/products.php'],
    'categories' => ['Categories', 'menu', '/business/categories.php'],
    'offers'     => ['Offers', 'tag', '/business/offers.php'],
    'share'      => ['Share', 'share', '/business/share.php'],
    'settings'   => ['Settings', 'gear', '/business/settings.php'],
];

function dashboard_layout_start(string $active, string $title, string $action_html = ''): void {
    $v = require_login();
    $store_url = vendor_url($v);
    $new_orders = (int)(vendor_order_counts((int)$v['id'])['new'] ?? 0);
    $GLOBALS['dash_active'] = $active; $GLOBALS['dash_new_orders'] = $new_orders;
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
      <?php foreach (DASH_NAV as $key => [$label, $icon, $href]): $on = $active === $key; ?>
        <a href="<?= $href ?>" class="<?= $on ? 'is-active' : '' ?>"><?= ico($icon, 18, $on ? '#fff' : 'rgba(255,255,255,0.5)') ?> <?= $label ?><?php if ($key === 'orders' && $new_orders): ?><b class="nav-n"><?= $new_orders ?></b><?php endif; ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="dash-foot">
      <a href="<?= h($store_url) ?>" target="_blank" rel="noopener"><?= ico('eye', 15, 'rgba(255,255,255,.92)') ?> View store</a>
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
      <?php $active = $GLOBALS['dash_active']; $n = $GLOBALS['dash_new_orders'];
      foreach (['home', 'orders', 'products', 'share'] as $key): [$label, $icon, $href] = DASH_NAV[$key]; ?>
        <a href="<?= $href ?>" class="<?= $active === $key ? 'is-active' : '' ?>"><?= ico($icon, 22) ?> <?= $label ?><?php if ($key === 'orders' && $n): ?><b class="nav-n"><?= $n ?></b><?php endif; ?></a>
      <?php endforeach; ?>
      <a href="#" onclick="toggleSide();return false;"><?= ico('menu', 22) ?> More</a>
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
