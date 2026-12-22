<?php if (!isset($vendor, $view)) exit;
$accent = preg_match('~^#[0-9A-Fa-f]{6}$~', $vendor['accent_color'] ?? '') ? $vendor['accent_color'] : '#4F76D8';
$abs = fn(?string $p) => $p ? vendor_url($vendor) . thumb($p) : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($meta['title']) ?></title>
<meta name="description" content="<?= h($meta['desc']) ?>">
<?php if (!$meta['index']): ?><meta name="robots" content="noindex"><?php else: ?><link rel="canonical" href="<?= h($meta['url']) ?>"><?php endif; ?>
<meta property="og:site_name" content="<?= h($vendor['name']) ?>">
<meta property="og:type" content="<?= $view === 'product' ? 'product' : 'website' ?>">
<meta property="og:title" content="<?= h($meta['title']) ?>">
<meta property="og:description" content="<?= h($meta['desc']) ?>">
<meta property="og:url" content="<?= h($meta['url']) ?>">
<?php if ($meta['image']): ?><meta property="og:image" content="<?= h($abs($meta['image'])) ?>"><meta name="twitter:card" content="summary_large_image"><?php endif; ?>
<meta name="theme-color" content="<?= $accent ?>">
<link rel="icon" href="<?= !empty($vendor['logo_path']) ? h(thumb($vendor['logo_path'])) : asset('/assets/img/favicon.png') ?>">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=DM+Serif+Display&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset('/assets/css/store.css') ?>">
<style>:root{--accent:<?= $accent ?>}</style>
</head>
<body class="v-<?= $view ?>">
<a class="skip" href="#main">Skip to products</a>
<?php if ($is_sample): ?><div class="sample">Sample store by ecatalogue. Try everything, even an order: nothing is charged or sent. <a href="<?= h(apex_url()) ?>/register">Make your own</a></div><?php endif; ?>
<?php if ($vendor['is_paused']): ?><div class="paused"><?= h($vendor['pause_note'] ?: 'We are taking a short break. You can look around, but orders are closed.') ?></div><?php endif; ?>
<header class="top">
  <a class="brand" href="/">
    <?php if (!empty($vendor['logo_path'])): ?><img src="<?= h(thumb($vendor['logo_path'])) ?>" alt=""><?php endif; ?>
    <span><?= h($vendor['name']) ?></span>
  </a>
  <form class="find" action="/" role="search"><?= ico('search', 17, 'currentColor') ?><input type="search" name="q" value="<?= h($q ?? '') ?>" placeholder="Search" aria-label="Search this shop"></form>
  <a href="/?cart=1" class="bag" aria-label="Bag, <?= $cart_count ?> item<?= $cart_count === 1 ? '' : 's' ?>"><?= ico('bag', 20, 'currentColor') ?><?php if ($cart_count): ?><b><?= $cart_count ?></b><?php endif; ?></a>
</header>

<?php if ($flash): ?>
  <div class="toast" role="status"><span><?= h($flash['msg']) ?></span><?php if (!empty($flash['bag'])): ?><a href="/?cart=1">Open bag</a><?php endif; ?></div>
  <script>setTimeout(() => document.querySelector('.toast')?.remove(), 6000);</script>
<?php endif; ?>

<main id="main"><?php require __DIR__ . "/$view.php"; ?></main>

<?php if ($cart_count && in_array($view, ['home', 'product'], true)): ?>
  <a href="/?cart=1" class="bagbar"><span><?= $cart_count ?> item<?= $cart_count === 1 ? '' : 's' ?> · <?= fmt_inr($subtotal) ?></span><strong>Open bag</strong></a>
<?php endif; ?>

<footer class="foot">
  <div class="foot-in">
    <div class="foot-about">
      <h2><?= h($vendor['name']) ?></h2>
      <?php if ($vendor['about']): ?><p><?= nl2br(h($vendor['about'])) ?></p><?php endif; ?>
    </div>
    <dl>
      <?php $fee = $vendor['delivery_fee'] > 0 ? fmt_inr($vendor['delivery_fee']) . ' per order' : 'Free';
      if ($vendor['delivery_fee'] > 0 && $vendor['free_delivery_above'] !== null) $fee .= ', free above ' . fmt_inr($vendor['free_delivery_above']); ?>
      <dt>Delivery</dt><dd><?= $fee ?>. <?= h($vendor['dispatch_note'] ?? '') ?></dd>
      <?php if ($vendor['returns_note']): ?><dt>Returns</dt><dd><?= nl2br(h($vendor['returns_note'])) ?></dd><?php endif; ?>
      <?php if ($vendor['address']): ?><dt>Shop</dt><dd><?= nl2br(h($vendor['address'])) ?></dd><?php endif; ?>
      <dt>Talk to us</dt><dd><a href="<?= h(wa_link($vendor['phone'], "Hello {$vendor['name']}, I have a question.")) ?>" target="_blank" rel="noopener">WhatsApp</a><?php if ($vendor['instagram']): ?>, <a href="https://instagram.com/<?= h($vendor['instagram']) ?>" target="_blank" rel="noopener">Instagram</a><?php endif; ?></dd>
    </dl>
  </div>
  <p class="made"><?php if ($is_sample): ?>The shop, its people and its pictures are made up to show how a store works. <?php endif; ?>Made with <a href="<?= h(apex_url()) ?>">ecatalogue</a></p>
</footer>
<script src="<?= asset('/assets/js/app.js') ?>"></script>
</body>
</html>
