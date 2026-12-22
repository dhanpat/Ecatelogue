<?php
// Printable catalogue. The browser's print dialog saves it as a PDF, so it
// needs no server library and always matches the live store.
require __DIR__ . '/../includes/auth.php';
$v = require_login();
$all    = vendor_products((int)$v['id'], null, ['in_stock' => !isset($_GET['all'])]);
$prices = !isset($_GET['noprice']);
$url    = vendor_url($v);
$groups = [];
foreach (vendor_categories((int)$v['id']) as $c) $groups[$c['name']] = [];
foreach ($all as $p) $groups[$p['category_name'] ?? 'More'][] = $p;
$groups = array_filter($groups);
$accent = preg_match('~^#[0-9A-Fa-f]{6}$~', $v['accent_color'] ?? '') ? $v['accent_color'] : '#4F76D8';
$toggle = function (string $key): string { $g = $_GET; if (isset($g[$key])) unset($g[$key]); else $g[$key] = 1; return '?' . http_build_query($g); };
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($v['name']) ?> catalogue <?= date('M Y') ?></title>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=DM+Serif+Display&display=swap" rel="stylesheet">
<style>
  @page{size:A4;margin:12mm}
  *{box-sizing:border-box;margin:0}body{font:12px/1.45 'DM Sans',sans-serif;color:#222;background:#e9e9e6;-webkit-print-color-adjust:exact;print-color-adjust:exact}
  .bar{position:sticky;top:0;z-index:2;background:#222;color:#fff;padding:12px 18px;display:flex;gap:10px 18px;align-items:center;flex-wrap:wrap;font-size:14px}
  .bar a{color:#fff}.bar button{font:inherit;font-weight:700;border:0;border-radius:8px;padding:10px 18px;background:#fff;color:#222;cursor:pointer;margin-left:auto}
  .sheet{background:#fff;max-width:210mm;margin:18px auto;padding:12mm}
  .cover{display:flex;justify-content:space-between;gap:24px;align-items:flex-end;border-bottom:3px solid <?= $accent ?>;padding-bottom:16px;margin-bottom:18px}
  .cover h1{font:400 38px/1.05 'DM Serif Display',serif}.cover p{margin-top:6px;font-size:13px;color:#555;max-width:380px}
  .cover .qr{width:92px;flex:none;text-align:center;font-size:9px;line-height:1.3}.cover .qr svg{width:92px;height:92px;display:block}
  h2{font:400 22px 'DM Serif Display',serif;margin:20px 0 10px;break-after:avoid}
  .g{display:grid;grid-template-columns:repeat(3,1fr);gap:14px 12px}
  .p{break-inside:avoid}.p .im{aspect-ratio:1;overflow:hidden;background:#eee}.p img{width:100%;height:100%;object-fit:cover;display:block}
  .p b{display:block;margin-top:6px;font-size:12.5px;line-height:1.3}.p span{display:block;color:#666;font-size:11px}.p .pr{color:#222;font-weight:700;font-size:13px}
  .p s{font-weight:400;color:#888;font-size:11px}
  .end{margin-top:22px;border-top:1px solid #ccc;padding-top:10px;font-size:12px;color:#444}
  @media print{.bar{display:none}body{background:#fff}.sheet{margin:0;padding:0;max-width:none}}
  @media(max-width:600px){.g{grid-template-columns:1fr 1fr}.sheet{padding:16px;margin:0}@media print{.g{grid-template-columns:repeat(3,1fr)}}}
</style></head><body>
<div class="bar"><a href="/business/share.php">Back</a>
  <a href="<?= h($toggle('noprice')) ?>"><?= $prices ? 'Hide prices' : 'Show prices' ?></a>
  <a href="<?= h($toggle('all')) ?>"><?= isset($_GET['all']) ? 'Hide sold-out items' : 'Include sold-out items' ?></a>
  <button onclick="print()">Save as PDF or print</button></div>
<div class="sheet">
  <header class="cover"><div><h1><?= h($v['name']) ?></h1><p><?= h($v['tagline'] ?? '') ?></p><p><?= h(implode(' · ', array_filter([$v['city'] ?? '', 'WhatsApp ' . $v['phone'], date('F Y')]))) ?></p></div>
    <div class="qr"><div data-qr="<?= h($url) ?>"></div>Scan to order</div></header>
  <?php if (!$groups): ?><p>Add products to your store and they will appear here.</p><?php endif; ?>
  <?php foreach ($groups as $name => $items): ?>
    <h2><?= h($name) ?></h2><div class="g">
      <?php foreach ($items as $p): $img = $p['images'][0]['path'] ?? ''; ?>
        <div class="p"><div class="im" style="<?= $img ? '' : 'background:' . h($p['placeholder_color']) ?>"><?php if ($img): ?><img src="<?= h(thumb($img)) ?>" alt=""><?php endif; ?></div>
          <b><?= h($p['name']) ?></b>
          <?php $opts = array_diff([...$p['sizes'], ...$p['types']], ['Free Size']); if ($opts): ?><span><?= h(implode(', ', $opts)) ?></span><?php endif; ?>
          <?php if (!$p['in_stock']): ?><span>Sold out</span><?php elseif ($prices): ?><span class="pr"><?= $p['price_varies'] ? 'From ' : '' ?><?= fmt_inr($p['min_price']) ?><?php if (!$p['has_variants'] && $p['mrp'] > $p['price']): ?> <s><?= fmt_inr($p['mrp']) ?></s><?php endif; ?></span><?php endif; ?>
        </div>
      <?php endforeach; ?></div>
  <?php endforeach; ?>
  <p class="end">Order at <strong><?= h(preg_replace('~^https?://~', '', $url)) ?></strong><?= $v['address'] ? ' · ' . h($v['address']) : '' ?><?= $prices ? ' · Prices as on ' . date('j M Y') : '' ?></p>
</div>
<script src="<?= asset('/assets/js/qr.js') ?>"></script></body></html>
