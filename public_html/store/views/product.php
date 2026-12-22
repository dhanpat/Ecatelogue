<?php if (!isset($vendor, $product)) exit;
$p = $product; $sizes = $p['sizes']; $types = $p['types'];
$showSizes = count($sizes) > 1 || $sizes[0] !== 'Free Size';
// Start on the first option that can actually be bought.
$pick = [$sizes[0], $types[0] ?? ''];
foreach ($p['variants'] as $x) if ($x['in_stock'] && in_array($x['size'], $sizes, true)) { $pick = [(string)$x['size'], (string)$x['type']]; break; }
$link = vendor_url($vendor) . '/?p=' . $p['id'];
$js   = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE;
$more = array_slice(array_values(array_filter(vendor_products($vid, $p['category_id'] ? (int)$p['category_id'] : null, ['in_stock' => true]), fn($x) => $x['id'] != $p['id'])), 0, 4);
$ld = ['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $p['name'], 'description' => $meta['desc'], 'image' => array_map(fn($i) => vendor_url($vendor) . $i['path'], $p['images']),
  'offers' => ['@type' => 'Offer', 'priceCurrency' => 'INR', 'price' => (string)(float)$start, 'availability' => 'https://schema.org/' . ($p['in_stock'] ? 'InStock' : 'OutOfStock'), 'url' => $link]];
?>
<script type="application/ld+json"><?= json_encode($ld, $js | JSON_UNESCAPED_SLASHES) ?></script>
<nav class="crumb"><a href="/">Shop</a><?php if ($p['category_name']): ?> / <a href="/?c=<?= (int)$p['category_id'] ?>#shop"><?= h($p['category_name']) ?></a><?php endif; ?></nav>
<div class="pdp">
  <div class="gal">
    <?php if ($p['images']): ?>
      <div class="gal-track" id="gal">
        <?php foreach ($p['images'] as $i => $im): ?><a href="<?= h($im['path']) ?>" data-lightbox="p" data-full="<?= h($im['path']) ?>"><img src="<?= h($im['path']) ?>" alt="<?= h($p['name']) ?>, photo <?= $i + 1 ?>" <?= $i ? 'loading="lazy"' : 'fetchpriority="high"' ?>></a><?php endforeach; ?>
      </div>
      <?php if (count($p['images']) > 1): ?><div class="gal-th" id="galTh"><?php foreach ($p['images'] as $i => $im): ?><button type="button" class="<?= $i ? '' : 'on' ?>" aria-label="Photo <?= $i + 1 ?>"><img src="<?= h(thumb($im['path'])) ?>" alt=""></button><?php endforeach; ?></div><?php endif; ?>
    <?php else: ?><div class="gal-none" style="<?= stripe_bg($p['placeholder_color']) ?>"></div><?php endif; ?>
  </div>

  <div class="info">
    <h1><?= h($p['name']) ?></h1>
    <p class="price"><b id="pPrice"><?= fmt_inr($start) ?></b> <s id="pMrp" hidden></s> <span id="pOff" hidden></span></p>

    <form method="post" action="/" id="addForm">
      <?= csrf_field() ?>
      <input type="hidden" name="op" value="add"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="next" value="/?p=<?= (int)$p['id'] ?>">
      <?php if ($showSizes): ?><fieldset><legend>Size</legend><div class="opts"><?php foreach ($sizes as $s): ?><label><input type="radio" name="size" value="<?= h($s) ?>" <?= $s === $pick[0] ? 'checked' : '' ?>><span><?= h($s) ?></span></label><?php endforeach; ?></div></fieldset>
      <?php else: ?><input type="hidden" name="size" value="<?= h($sizes[0]) ?>"><?php endif; ?>
      <?php if ($types): ?><fieldset><legend>Choose</legend><div class="opts"><?php foreach ($types as $t): ?><label><input type="radio" name="type" value="<?= h($t) ?>" <?= $t === $pick[1] ? 'checked' : '' ?>><span><?= h($t) ?></span></label><?php endforeach; ?></div></fieldset><?php endif; ?>
      <p class="avail" id="pAvail" role="status"></p>
      <?php if ($p['in_stock'] && !$vendor['is_paused']): ?>
        <div class="buy">
          <div class="qty"><button type="button" data-q="-1" aria-label="One less">−</button><input name="qty" value="1" inputmode="numeric" aria-label="Quantity"><button type="button" data-q="1" aria-label="One more">+</button></div>
          <button class="btn" id="addBtn">Add to bag</button>
        </div>
      <?php else: ?><p class="soldout"><?= $vendor['is_paused'] ? 'Orders are paused right now.' : 'This one is sold out.' ?></p><?php endif; ?>
    </form>
    <div class="ask">
      <a href="<?= h(wa_link($vendor['phone'], "Hello {$vendor['name']}, I have a question about *{$p['name']}*:\n$link")) ?>" target="_blank" rel="noopener"><?= ico('chat', 17, 'currentColor') ?> Ask about this</a>
      <button type="button" id="shareBtn"><?= ico('share', 17, 'currentColor') ?> Send to a friend</button>
    </div>

    <?php if ($p['description']): ?><div class="desc"><?= nl2br(h($p['description'])) ?></div><?php endif; ?>
    <dl class="facts">
      <dt>Delivery</dt><dd><?= $fee ?? ($vendor['delivery_fee'] > 0 ? fmt_inr($vendor['delivery_fee']) . ($vendor['free_delivery_above'] !== null ? ', free above ' . fmt_inr($vendor['free_delivery_above']) : '') : 'Free') ?>. <?= h($vendor['dispatch_note'] ?? '') ?></dd>
      <dt>Payment</dt><dd><?= h(implode(' or ', array_column(pay_ways($vendor), 0))) ?></dd>
      <?php if ($vendor['returns_note']): ?><dt>Returns</dt><dd><?= h($vendor['returns_note']) ?></dd><?php endif; ?>
    </dl>
  </div>
</div>
<?php if ($more): ?>
<section class="shop"><h2 class="shop-h"><?= $p['category_name'] ? 'More ' . h(mb_strtolower($p['category_name'])) : 'More from the shop' ?></h2>
  <div class="grid"><?php foreach ($more as $m): $img = $m['images'][0]['path'] ?? null; ?><a class="card" href="/?p=<?= (int)$m['id'] ?>"><span class="pic" style="<?= $img ? '' : stripe_bg($m['placeholder_color']) ?>"><?php if ($img): ?><img src="<?= h(thumb($img)) ?>" alt="<?= h($m['name']) ?>" loading="lazy"><?php endif; ?></span><strong><?= h($m['name']) ?></strong><span class="pr"><?= $m['price_varies'] ? 'From ' : '' ?><?= fmt_inr($m['min_price']) ?></span></a><?php endforeach; ?></div></section>
<?php endif; ?>
<script>
(() => {
  const P = <?= json_encode(['price' => (float)$p['price'], 'mrp' => (float)$p['mrp'], 'stock' => (bool)$p['in_stock'], 'size0' => $sizes[0],
    'v' => array_map(fn($x) => [(string)$x['size'], (string)$x['type'], (float)$x['price'], (float)($x['mrp'] ?? 0), (int)$x['in_stock']], $p['variants'])], $js) ?>;
  const f = document.getElementById('addForm'), $ = i => document.getElementById(i), inr = n => '₹' + Math.round(n).toLocaleString('en-IN');
  const val = n => (f.querySelector('[name=' + n + ']:checked') || f.querySelector('[name=' + n + '][type=hidden]') || {}).value || '';
  const find = (s, t) => P.v.find(v => v[0] === s && v[1] === t);
  function draw() {
    const s = val('size'), t = val('type'); let price = P.price, mrp = P.mrp, msg = '', ok = P.stock;
    if (P.v.length) {
      const v = find(s, t);
      if (v) { price = v[2]; mrp = v[3]; if (!v[4]) { ok = false; msg = 'Sold out in this option.'; } } else { ok = false; msg = 'We do not make this combination.'; }
      // Cross out choices that can't be bought with the other current choice.
      f.querySelectorAll('[name=size][type=radio]').forEach(r => { const x = find(r.value, t); r.parentNode.classList.toggle('no', !x || !x[4]); });
      f.querySelectorAll('[name=type][type=radio]').forEach(r => { const x = find(s, r.value); r.parentNode.classList.toggle('no', !x || !x[4]); });
    }
    $('pPrice').textContent = inr(price); const off = mrp > price;
    $('pMrp').hidden = $('pOff').hidden = !off; if (off) { $('pMrp').textContent = inr(mrp); $('pOff').textContent = 'You save ' + inr(mrp - price); }
    $('pAvail').textContent = msg; if ($('addBtn')) $('addBtn').disabled = !ok;
  }
  f.addEventListener('change', draw); draw();
  f.querySelectorAll('[data-q]').forEach(b => b.onclick = () => { const q = f.qty; q.value = Math.max(1, Math.min(99, (parseInt(q.value) || 1) + Number(b.dataset.q))); });
  $('shareBtn').onclick = async () => {
    const d = { title: <?= json_encode($p['name'], $js) ?>, text: <?= json_encode($p['name'] . ' at ' . $vendor['name'], $js) ?>, url: <?= json_encode($link, $js) ?> };
    if (navigator.share) { try { await navigator.share(d); } catch (e) {} } else window.open('https://wa.me/?text=' + encodeURIComponent(d.text + '\n' + d.url), '_blank', 'noopener');
  };
  const g = $('gal'), th = $('galTh');
  if (g && th) {
    const b = [...th.children];
    b.forEach((x, i) => x.onclick = () => g.scrollTo({ left: g.clientWidth * i, behavior: 'smooth' }));
    g.addEventListener('scroll', () => { const i = Math.round(g.scrollLeft / g.clientWidth); b.forEach((x, j) => x.classList.toggle('on', i === j)); }, { passive: true });
  }
})();
</script>
