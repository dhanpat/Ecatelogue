<?php
// ─── Ecatalogue — Root router ───────────────────────────────────
require __DIR__ . '/includes/helpers.php';
require __DIR__ . '/includes/icons.php';

// If it's a vendor subdomain, render the storefront.
$vendor = detect_vendor();
if ($vendor) {
    $GLOBALS['vendor'] = $vendor;
    require __DIR__ . '/store/index.php';
    return;
}

// Subdomain request but no matching vendor → "Store not found" 404,
// not the apex marketing landing. (Behind Cloudflare's host rewrite,
// requests to <slug>.ecatelogue.in arrive here with the apex Host header
// because .htaccess can no longer route on the subdomain.)
if (!is_main_domain()) {
    require __DIR__ . '/store/index.php';
    return;
}

// Otherwise → marketing landing page
$page_title = 'ecatalogue — Your shop catalogue, on WhatsApp';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($page_title) ?></title>
<link rel="icon" type="image/png" href="<?= asset('/assets/img/favicon.png') ?>">
<link rel="apple-touch-icon" href="<?= asset('/assets/img/favicon.png') ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset('/assets/css/style.css') ?>">
</head>
<body>
<nav class="land-nav">
  <a href="/" class="brand brand-link" aria-label="ecatalogue home">
    <img src="<?= asset('/assets/img/logo.png') ?>" alt="ecatalogue" class="brand-logo-img">
  </a>
  <div class="flex items-center gap-3">
    <a href="/login" class="btn btn-ghost btn-sm btn-auto">Log in</a>
    <a href="/register" class="btn btn-primary btn-sm btn-auto">Create store</a>
  </div>
</nav>

<section class="land-hero">
  <h1>Your shop catalogue, <span class="accent">on WhatsApp</span></h1>
  <p>Build a digital storefront in minutes. Share one link, take orders over WhatsApp — no apps, no commissions, no hassle.</p>
  <div class="ctas">
    <a href="/register" class="btn btn-primary btn-auto">Create your store — it's free</a>
    <a href="/login" class="btn btn-ghost btn-auto">I already have an account</a>
  </div>
  <div style="margin-top:28px;display:inline-flex;gap:20px;color:var(--text-muted);font-size:13px;">
    <span class="flex items-center gap-2" style="gap:6px;"><?= ico('check', 14, 'var(--green)') ?> Free to start</span>
    <span class="flex items-center gap-2" style="gap:6px;"><?= ico('check', 14, 'var(--green)') ?> WhatsApp orders</span>
    <span class="flex items-center gap-2" style="gap:6px;"><?= ico('check', 14, 'var(--green)') ?> Your own subdomain</span>
  </div>
</section>

<section class="land-feats">
  <div class="land-feat">
    <div class="ring"><?= ico('grid', 24, 'var(--accent)') ?></div>
    <h3>Add products in seconds</h3>
    <p>Upload photos, set price and sizes, organise by category. Update stock anytime from your phone.</p>
  </div>
  <div class="land-feat">
    <div class="ring"><?= ico('link', 24, 'var(--accent)') ?></div>
    <h3>Your own subdomain</h3>
    <p>Get a clean link like <code>yourshop.<?= h(cfg('apex_domain')) ?></code> to share with customers, print on visiting cards, or put in your WhatsApp bio.</p>
  </div>
  <div class="land-feat">
    <div class="ring"><?= ico('chat', 24, 'var(--accent)') ?></div>
    <h3>Orders on WhatsApp</h3>
    <p>Customers browse your catalogue, add to cart, and send the full order to your WhatsApp with one tap. You reply and confirm.</p>
  </div>
</section>

<footer style="padding:24px 40px;border-top:1px solid var(--border);color:var(--text-muted);font-size:13px;display:flex;justify-content:space-between;flex-wrap:wrap;gap:10px;">
  <span>© <?= date('Y') ?> ecatalogue</span>
  <span>Built for small shops in India.</span>
</footer>
</body>
</html>
