<?php if (!isset($vendor, $products)) exit;
$plain = !$active_cat && $q === '';
$url   = fn(array $over) => '/?' . http_build_query(array_filter(array_merge(['c' => $active_cat ?: '', 'q' => $q, 'sort' => $sort === 'new' ? '' : $sort], $over), fn($x) => $x !== ''));
$lead  = $plain && $sort === 'new' ? (array_values(array_filter($products, fn($p) => $p['images'] && $p['in_stock']))[0] ?? null) : null;
?>
<?php if ($plain): ?>
<section class="hero <?= $lead ? '' : 'no-pic' ?>">
  <div class="hero-t">
    <h1><?= h($vendor['name']) ?></h1>
    <?php if ($vendor['tagline']): ?><p class="tagline"><?= h($vendor['tagline']) ?></p><?php endif; ?>
    <ul>
      <?php if ($vendor['city']): ?><li>From <?= h($vendor['city']) ?></li><?php endif; ?>
      <?php if ($vendor['dispatch_note']): ?><li><?= h($vendor['dispatch_note']) ?></li><?php endif; ?>
      <?php if ($vendor['delivery_fee'] !== null): ?><li><?= $vendor['delivery_fee'] <= 0 ? 'Free delivery' : ($vendor['free_delivery_above'] !== null ? 'Free delivery above ' . fmt_inr($vendor['free_delivery_above']) : 'Delivery ' . fmt_inr($vendor['delivery_fee'])) ?></li><?php endif; ?>
    </ul>
  </div>
  <?php if ($lead): ?><a class="hero-p" href="/?p=<?= (int)$lead['id'] ?>"><img src="<?= h($lead['images'][0]['path']) ?>" alt="<?= h($lead['name']) ?>" fetchpriority="high"><span>New: <?= h($lead['name']) ?></span></a><?php endif; ?>
</section>
<?php endif; ?>

<div class="bar" id="shop">
  <?php if (count($categories) > 1): ?>
  <nav class="cats" aria-label="Categories">
    <a href="<?= h($url(['c' => '', 'q' => ''])) ?>#shop" class="<?= !$active_cat ? 'on' : '' ?>">Everything</a>
    <?php foreach ($categories as $c): ?><a href="<?= h($url(['c' => $c['id'], 'q' => ''])) ?>#shop" class="<?= $active_cat === (int)$c['id'] ? 'on' : '' ?>"><?= h($c['name']) ?></a><?php endforeach; ?>
  </nav>
  <?php endif; ?>
  <form action="/" class="sort"><?php if ($active_cat): ?><input type="hidden" name="c" value="<?= $active_cat ?>"><?php endif; ?><?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= h($q) ?>"><?php endif; ?>
    <label for="sort">Sort</label><select id="sort" name="sort" onchange="this.form.submit()">
      <?php foreach (['new' => 'Newest', 'low' => 'Price, low to high', 'high' => 'Price, high to low', 'off' => 'Biggest saving'] as $k => $l): ?><option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
    </select><noscript><button>Go</button></noscript></form>
</div>

<section class="shop">
  <?php if (!$plain): ?><h1 class="shop-h"><?= $q !== '' ? 'Results for “' . h($q) . '”' : h($cat_name) ?></h1><?php endif; ?>
  <?php if (!$products): ?>
    <div class="empty"><?php if ($q !== ''): ?><h2>Nothing matches “<?= h($q) ?>”</h2><p>Try a shorter word, or ask us. We may have it in the shop.</p><a class="btn wa" target="_blank" rel="noopener" href="<?= h(wa_link($vendor['phone'], "Hello {$vendor['name']}, do you have: $q?")) ?>">Ask on WhatsApp</a>
      <?php else: ?><h2>New stock is on its way</h2><p>There is nothing here yet. Please look in again soon.</p><?php endif; ?></div>
  <?php endif; ?>
  <div class="grid">
    <?php foreach ($products as $n => $p):
      $img = $p['images'][0]['path'] ?? null; $alt = $p['images'][1]['path'] ?? null;
      $disc = !$p['has_variants'] && $p['mrp'] > $p['price'] ? (int)round((1 - $p['price'] / $p['mrp']) * 100) : 0; ?>
      <a class="card <?= $p['in_stock'] ? '' : 'out' ?>" href="/?p=<?= (int)$p['id'] ?>">
        <span class="pic" style="<?= $img ? '' : stripe_bg($p['placeholder_color']) ?>">
          <?php if ($img): ?><img src="<?= h(thumb($img)) ?>" alt="<?= h($p['name']) ?>" <?= $n > 3 ? 'loading="lazy"' : '' ?>><?php endif; ?>
          <?php if ($alt): ?><img class="alt" src="<?= h(thumb($alt)) ?>" alt="" loading="lazy"><?php endif; ?>
          <?php if (!$p['in_stock']): ?><em>Sold out</em><?php elseif ($disc >= 5): ?><em class="off"><?= $disc ?>% off</em><?php endif; ?>
        </span>
        <strong><?= h($p['name']) ?></strong>
        <span class="pr"><?= $p['price_varies'] ? 'From ' : '' ?><?= fmt_inr($p['min_price']) ?><?php if ($disc): ?> <s><?= fmt_inr($p['mrp']) ?></s><?php endif; ?></span>
      </a>
    <?php endforeach; ?>
  </div>
</section>
