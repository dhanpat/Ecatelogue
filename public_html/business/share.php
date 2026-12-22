<?php
require __DIR__ . '/../includes/layout-dashboard.php';
$v = require_login();
$store_url = vendor_url($v);
$short = preg_replace('~^https?://~', '', $store_url);

// Shop-counter poster, one A4 page.
if (isset($_GET['poster'])): $accent = preg_match('~^#[0-9A-Fa-f]{6}$~', $v['accent_color'] ?? '') ? $v['accent_color'] : '#4F76D8'; ?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title><?= h($v['name']) ?> poster</title>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@500;700&family=DM+Serif+Display&display=swap" rel="stylesheet">
<style>@page{size:A4;margin:0}*{box-sizing:border-box;margin:0}body{font-family:'DM Sans',sans-serif;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.p{width:210mm;height:296mm;margin:0 auto;background:<?= $accent ?>;color:#fff;padding:22mm 20mm;display:flex;flex-direction:column;align-items:center;text-align:center}
h1{font:400 21mm/1 'DM Serif Display',serif}.t{font-size:6mm;margin-top:5mm;opacity:.9}.q{background:#fff;padding:7mm;width:112mm;margin:auto;border-radius:4mm}.q svg{display:block;width:100%}
.s{font-size:10mm;font-weight:700;line-height:1.2}.u{font-size:6.4mm;margin-top:4mm;word-break:break-all}button{position:fixed;top:14px;right:14px;font:700 15px sans-serif;padding:10px 18px}@media print{button{display:none}}</style></head>
<body><button onclick="print()">Print</button><div class="p"><h1><?= h($v['name']) ?></h1><div class="t"><?= h($v['tagline'] ?? '') ?></div>
<div class="q" data-qr="<?= h($store_url) ?>"></div><div class="s">Scan to see everything in stock.<br>Order on WhatsApp.</div><div class="u"><?= h($short) ?></div></div>
<script src="<?= asset('/assets/js/qr.js') ?>"></script></body></html>
<?php exit; endif;

$messages = [
    'For your WhatsApp status' => "All our latest pieces with prices and sizes are here:\n$store_url",
    'For a customer who asks “price?”' => "Hello! You can see all photos, sizes and prices here, and add what you like to your bag:\n$store_url\n\nYour order comes straight to me on WhatsApp.",
    'For your Instagram bio' => "Prices, sizes and orders: $short",
];
dashboard_layout_start('share', 'Share your store');
?>
<div class="two-col">
  <section class="card card-pad-lg" style="text-align:center;">
    <div class="qr-box" style="width:220px;height:220px;background:#fff;"><div data-qr="<?= h($store_url) ?>" style="width:100%;"></div></div>
    <a class="share-link" href="<?= h($store_url) ?>" target="_blank" rel="noopener" style="display:block;"><?= h($short) ?></a>
    <button type="button" class="btn btn-primary" data-copy="<?= h($store_url) ?>">Copy store link</button>
    <a href="https://wa.me/?text=<?= rawurlencode($messages['For your WhatsApp status']) ?>" target="_blank" rel="noopener" class="btn btn-green" style="margin-top:10px;"><?= ico('chat',16,'#fff') ?> Share on WhatsApp</a>
    <button type="button" class="btn btn-ghost" style="margin-top:10px;" id="qrDown">Download QR code</button>
  </section>
  <section class="stack">
    <a class="card card-pad-lg tool" href="/business/catalogue-pdf.php" target="_blank"><strong>PDF catalogue</strong><span>Your products with photos and prices on A4 pages. Send it to wholesale buyers, or hide the prices first.</span></a>
    <a class="card card-pad-lg tool" href="/business/share.php?poster=1" target="_blank"><strong>Shop poster</strong><span>An A4 sheet with your QR code for the counter, the shutter or an exhibition stall.</span></a>
    <div class="card card-pad-lg">
      <strong>Words you can copy</strong>
      <?php foreach ($messages as $when => $m): ?>
        <div class="copy-row"><div><small><?= h($when) ?></small><p><?= nl2br(h($m)) ?></p></div><button type="button" class="btn btn-secondary btn-sm btn-auto" data-copy="<?= h($m) ?>">Copy</button></div>
      <?php endforeach; ?>
    </div>
  </section>
</div>
<script src="<?= asset('/assets/js/qr.js') ?>"></script>
<script>
document.getElementById('qrDown').onclick = () => { const a = document.createElement('a'); a.href = ecQR.png(<?= json_encode($store_url) ?>); a.download = <?= json_encode($v['slug'] . '-qr.png') ?>; a.click(); };
</script>
<?php dashboard_layout_end(); ?>
