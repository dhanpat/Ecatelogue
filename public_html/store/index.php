<?php
// ─── Ecatalogue — Public storefront (vendor subdomain entry) ───
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/icons.php';

$vendor = $GLOBALS['vendor'] ?? detect_vendor();
if (!$vendor) {
    http_response_code(404);
    echo '<!doctype html><meta charset=utf-8><title>Store not found</title><link rel=stylesheet href="' . asset('/assets/css/style.css') . '"><div style="padding:60px 24px;text-align:center;font-family:DM Sans,sans-serif;">
      <h1 style="font-size:28px;margin-bottom:8px;">Store not found</h1>
      <p style="color:var(--text-muted);margin-bottom:24px;">This storefront isn\'t live yet, or the link is wrong.</p>
      <a class="btn btn-primary btn-auto" href="https://' . h(cfg('apex_domain')) . '">Back to ecatalogue</a></div>';
    return;
}

// Apply vendor's accent colour
if (!empty($vendor['accent_color']) && preg_match('~^#[0-9A-Fa-f]{6}$~', $vendor['accent_color'])) {
    $accent = $vendor['accent_color'];
    $rgb = sscanf($accent, '#%02x%02x%02x');
    [$r,$g,$b] = $rgb;
    $dark  = sprintf('#%02x%02x%02x', max(0,$r-40), max(0,$g-40), max(0,$b-40));
    $light = sprintf('#%02x%02x%02x', min(255,(int)($r*0.85)+210), min(255,(int)($g*0.85)+210), min(255,(int)($b*0.85)+210));
    $GLOBALS['accent_vars'] = "--accent:{$accent};--accent-dark:{$dark};--accent-light:{$light};";
} else {
    $GLOBALS['accent_vars'] = '';
}

// ── Session cart (keyed per vendor) ────────────────────────────
if (session_status() === PHP_SESSION_NONE) session_start();
$cart_key = 'cart_' . (int)$vendor['id'];
$cart     = $_SESSION[$cart_key] ?? [];

// Cart ops
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $op = $_POST['op'] ?? '';
    $pid = (int)($_POST['id'] ?? 0);
    $size = trim($_POST['size'] ?? 'Free Size');
    $type = trim($_POST['type'] ?? '');
    if ($op === 'add' && $pid) {
        $p = vendor_product_get((int)$vendor['id'], $pid);
        if ($p && $p['in_stock']) {
            // Resolve price: variant match if product uses variants, else base.
            $unit = (float)$p['price'];
            $variant_ok = true;
            if (!empty($p['variants'])) {
                $variant_ok = false;
                foreach ($p['variants'] as $v) {
                    if ((string)$v['size'] === $size && (string)$v['type'] === $type && $v['in_stock']) {
                        $unit = (float)$v['price'];
                        $variant_ok = true;
                        break;
                    }
                }
            }
            if ($variant_ok) {
                $k = $pid . '|' . $size . '|' . $type;
                if (isset($cart[$k])) {
                    $cart[$k]['qty']++;
                } else {
                    $cart[$k] = [
                        'id'          => $pid,
                        'name'        => $p['name'],
                        'price'       => $unit,
                        'qty'         => 1,
                        'size'        => $size,
                        'type'        => $type,
                        'image'       => $p['images'][0]['path'] ?? '',
                        'placeholder' => $p['placeholder_color'],
                    ];
                }
                $_SESSION['storefront_flash'] = 'Added to cart · ' . $p['name'];
            }
        }
    } elseif ($op === 'inc' && isset($cart[$_POST['key']])) { $cart[$_POST['key']]['qty']++; }
    elseif ($op === 'dec' && isset($cart[$_POST['key']])) {
        $cart[$_POST['key']]['qty']--;
        if ($cart[$_POST['key']]['qty'] <= 0) unset($cart[$_POST['key']]);
    }
    elseif ($op === 'remove' && isset($cart[$_POST['key']])) unset($cart[$_POST['key']]);
    elseif ($op === 'clear') $cart = [];

    elseif ($op === 'checkout') {
        // Collect ship-to details, validate, build WhatsApp message, redirect.
        $cust = [
            'name'    => trim($_POST['cust_name']    ?? ''),
            'address' => trim($_POST['cust_address'] ?? ''),
            'city'    => trim($_POST['cust_city']    ?? ''),
            'zip'     => trim($_POST['cust_zip']     ?? ''),
            'phone'   => preg_replace('/\D/', '', $_POST['cust_phone'] ?? ''),
            'email'   => trim($_POST['cust_email']   ?? ''),
        ];
        $errors = [];
        if (strlen($cust['name'])    < 2) $errors[] = 'Please enter your full name.';
        if (strlen($cust['address']) < 5) $errors[] = 'Please enter a delivery address.';
        if (strlen($cust['city'])    < 2) $errors[] = 'Please enter your city.';
        if (!preg_match('/^\d{6}$/', $cust['zip'])) $errors[] = 'PIN code should be 6 digits.';
        if (strlen($cust['phone'])  < 10) $errors[] = 'Phone should be at least 10 digits.';
        if ($cust['email'] !== '' && !filter_var($cust['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Email looks invalid.';
        if (!$cart) $errors[] = 'Your cart is empty.';

        // Persist what they typed so we can re-render the form on error
        $_SESSION['checkout_data'] = $cust;
        if ($errors) {
            $_SESSION['checkout_errors'] = $errors;
            redirect('/?cart=1');
        }

        // Build WhatsApp message (cart lines + shipping block)
        $lines = [];
        foreach ($cart as $i) {
            $bits = [];
            if (!empty($i['size']) && $i['size'] !== 'Free Size') $bits[] = $i['size'];
            if (!empty($i['type']))                                $bits[] = $i['type'];
            $suffix = $bits ? ' (' . implode(' / ', $bits) . ')' : '';
            $lines[] = "{$i['qty']}x {$i['name']}{$suffix} — " . fmt_inr($i['price'] * $i['qty']);
        }
        $cart_total_now = array_sum(array_map(fn($x) => $x['price'] * $x['qty'], $cart));
        $msg  = "Hi! I'd like to order from *{$vendor['name']}*:\n\n";
        $msg .= implode("\n", $lines) . "\n\n";
        $msg .= "*Total: " . fmt_inr($cart_total_now) . "*\n\n";
        $msg .= "*Ship to:*\n";
        $msg .= "{$cust['name']}\n";
        $msg .= "{$cust['address']}\n";
        $msg .= "{$cust['city']} - {$cust['zip']}\n";
        $msg .= "Phone: {$cust['phone']}";
        if ($cust['email'] !== '') $msg .= "\nEmail: {$cust['email']}";
        $msg .= "\n\nPlease confirm. Thank you!";

        // Clear errors on success; keep checkout_data for next time as convenience
        unset($_SESSION['checkout_errors']);

        if (empty($vendor['phone'])) {
            $_SESSION['checkout_errors'] = ['This store has no WhatsApp number set yet. Please contact the seller directly.'];
            redirect('/?cart=1');
        }
        $wa = 'https://wa.me/91' . preg_replace('/\D/', '', $vendor['phone']) . '?text=' . rawurlencode($msg);
        redirect($wa);
    }

    $_SESSION[$cart_key] = $cart;
    redirect($_POST['next'] ?? '/');
}

$cart_count = array_sum(array_column($cart, 'qty'));
$cart_total = array_sum(array_map(fn($i)=>$i['price']*$i['qty'], $cart));

// ── Route (query params since subdomain root is always /) ──────
$view = $_GET['view'] ?? 'home';
$pid  = (int)($_GET['p'] ?? 0);
if ($pid) $view = 'product';
if ($view === 'cart' || isset($_GET['cart'])) $view = 'cart';

// Common data
$categories = vendor_categories((int)$vendor['id']);
$active_cat = isset($_GET['c']) ? (int)$_GET['c'] : 0;
$products   = vendor_products((int)$vendor['id'], $active_cat ?: null);

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($vendor['name']) ?> — Catalogue</title>
<meta name="description" content="<?= h($vendor['tagline'] ?? $vendor['name']) ?>">
<link rel="icon" type="image/png" href="<?= !empty($vendor['logo_path']) ? h($vendor['logo_path']) : asset('/assets/img/favicon.png') ?>">
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset('/assets/css/style.css') ?>">
<?php if (!empty($GLOBALS['accent_vars'])): ?><style>:root{<?= $GLOBALS['accent_vars'] ?>}</style><?php endif; ?>
</head>
<body>

<?php if (!empty($_SESSION['storefront_flash'])): $msg = $_SESSION['storefront_flash']; unset($_SESSION['storefront_flash']); ?>
  <div class="sf-toast" role="status">
    <?= ico('check', 16, '#fff') ?>
    <span class="sf-toast-msg"><?= h($msg) ?></span>
    <a href="/?cart=1" class="sf-toast-cta"><?= ico('bag', 13, '#fff') ?> View cart (<?= $cart_count ?>)</a>
    <button type="button" class="sf-toast-x" aria-label="Dismiss" onclick="this.parentNode.classList.add('is-out');">×</button>
  </div>
  <script>setTimeout(()=>{const t=document.querySelector('.sf-toast');if(t)t.classList.add('is-out');}, 7000);</script>
<?php endif; ?>

<?php if ($view === 'product'):
    $p = vendor_product_get((int)$vendor['id'], $pid);
    if (!$p) { echo '<p style="padding:32px;">Product not found.</p>'; exit; }
    $disc = $p['mrp'] > $p['price'] ? round((1 - $p['price'] / $p['mrp']) * 100) : 0;
?>

<!-- Product detail page -->
<div class="store-head">
  <a href="/" style="display:flex;align-items:center;gap:6px;color:var(--text-muted);font-weight:500;font-size:14px;"><?= ico('back',17,'var(--text-muted)') ?> Back to store</a>
  <div style="flex:1;"></div>
  <a href="/?cart=1" class="cart"><?= ico('bag',17,'#fff') ?> Cart <?php if ($cart_count): ?><span class="count"><?= $cart_count ?></span><?php endif; ?></a>
</div>

<div class="pdp">
  <div class="pdp-gallery" id="pdpGal">
    <div class="hero" id="pdpHero" style="<?= empty($p['images']) ? stripe_bg($p['placeholder_color'], 45) : '' ?>"
         <?php if (!empty($p['images'])): ?>onclick="pdpZoom()"<?php endif; ?>>
      <?php if (!empty($p['images'])): ?><img src="<?= h($p['images'][0]['path']) ?>" id="pdpHeroImg" alt="<?= h($p['name']) ?>"><?php else: ?><span style="font-family:monospace;font-size:11px;color:rgba(0,0,0,.22);"><?= h($p['category_name'] ?? '') ?></span><?php endif; ?>
    </div>
    <?php if (count($p['images']) > 1): ?>
      <div class="thumbs">
        <?php foreach ($p['images'] as $i => $im): ?>
          <div class="t <?= $i===0?'is-active':'' ?>" onclick="pdpShow(this, <?= $i ?>); event.stopPropagation();"><img src="<?= h($im['path']) ?>" alt=""></div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
  <div class="pdp-info">
    <span class="cat"><?= ico('tag', 12, 'var(--accent)') ?> <?= h($p['category_name'] ?? 'Product') ?></span>
    <h1><?= h($p['name']) ?></h1>
    <div class="price-row">
      <span class="price" id="pdpPrice"><?= fmt_inr($p['price']) ?></span>
      <span class="mrp" id="pdpMrp" style="<?= $p['mrp'] > $p['price'] ? '' : 'display:none;' ?>"><?= fmt_inr($p['mrp']) ?></span>
      <span class="badge-discount" id="pdpDisc" style="<?= $disc ? '' : 'display:none;' ?>"><?= $disc ?>% OFF</span>
    </div>

    <?php
      $sizes  = $p['sizes'];
      $types  = $p['types'] ?? [];
      $hasVar = !empty($p['variants']);
      $showSizes = count($sizes) > 1 || $sizes[0] !== 'Free Size';
    ?>

    <?php if ($showSizes): ?>
      <div class="label" style="margin-top:6px;">Select size</div>
      <div class="sizes" id="sizeGroup">
        <?php foreach ($sizes as $i => $s): ?>
          <button type="button" class="size-btn <?= $i===0?'is-active':'' ?>" data-size="<?= h($s) ?>"><?= h($s) ?></button>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($types): ?>
      <div class="label" style="margin-top:6px;">Select type</div>
      <div class="sizes" id="typeGroup">
        <?php foreach ($types as $i => $t): ?>
          <button type="button" class="size-btn <?= $i===0?'is-active':'' ?>" data-type="<?= h($t) ?>"><?= h($t) ?></button>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <p class="desc"><?= nl2br(h($p['description'] ?? '')) ?></p>

    <div class="stock-pill" id="stockPill" style="background:<?= $p['in_stock'] ? 'var(--green-bg)' : 'var(--danger-bg)' ?>;color:<?= $p['in_stock'] ? 'var(--green)' : 'var(--danger)' ?>;">
      <span style="width:8px;height:8px;border-radius:4px;background:currentColor;"></span>
      <span id="stockMsg"><?= $p['in_stock'] ? 'Available — ready to order' : 'Currently out of stock' ?></span>
    </div>

    <?php if ($p['in_stock']): ?>
      <form method="post" action="/" id="addForm">
        <?= csrf_field() ?>
        <input type="hidden" name="op" value="add">
        <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
        <input type="hidden" name="size" id="addFormSize" value="<?= h($sizes[0]) ?>">
        <input type="hidden" name="type" id="addFormType" value="<?= h($types[0] ?? '') ?>">
        <input type="hidden" name="next" value="/?p=<?= (int)$p['id'] ?>">
        <button type="submit" id="addBtn" class="btn btn-primary"><?= ico('bag',17,'#fff') ?> Add to Cart</button>
      </form>
    <?php endif; ?>
  </div>
</div>
<script>
  const PDP = {
    base: { price: <?= (float)$p['price'] ?>, mrp: <?= (float)$p['mrp'] ?> },
    variants: <?= json_encode(array_map(fn($v) => [
        'size' => (string)$v['size'],
        'type' => (string)$v['type'],
        'price' => (float)$v['price'],
        'mrp' => $v['mrp'] !== null ? (float)$v['mrp'] : null,
        'in_stock' => (int)$v['in_stock'],
    ], $p['variants'])) ?>,
    images: <?= json_encode(array_map(fn($im) => $im['path'], $p['images'])) ?>,
    currentIdx: 0
  };
  const fmtINR = n => '₹' + Math.round(n).toLocaleString('en-IN');

  function pdpShow(el, idx){
    PDP.currentIdx = idx;
    document.getElementById('pdpHeroImg').src = PDP.images[idx];
    [...el.parentNode.children].forEach(x => x.classList.remove('is-active'));
    el.classList.add('is-active');
  }
  function pdpZoom(){
    if (PDP.images.length && window.ecLightbox) {
      window.ecLightbox.open(PDP.images, PDP.currentIdx);
    }
  }

  // Selector group behavior + price recompute
  function currentSelection() {
    const s = document.querySelector('#sizeGroup .is-active');
    const t = document.querySelector('#typeGroup .is-active');
    return { size: s ? s.dataset.size : '<?= h($sizes[0]) ?>', type: t ? t.dataset.type : '' };
  }

  function refresh() {
    const { size, type } = currentSelection();
    const sizeField = document.getElementById('addFormSize');
    const typeField = document.getElementById('addFormType');
    if (sizeField) sizeField.value = size;
    if (typeField) typeField.value = type;

    let price = PDP.base.price, mrp = PDP.base.mrp, inStock = true, variantMatch = null;
    if (PDP.variants.length) {
      variantMatch = PDP.variants.find(v => v.size === size && v.type === type);
      if (variantMatch) {
        price = variantMatch.price;
        mrp = variantMatch.mrp || 0;
        inStock = !!variantMatch.in_stock;
      } else {
        inStock = false; // combo not offered
      }
    }

    document.getElementById('pdpPrice').textContent = fmtINR(price);
    const mrpEl = document.getElementById('pdpMrp');
    const discEl = document.getElementById('pdpDisc');
    if (mrp > price) {
      mrpEl.textContent = fmtINR(mrp);
      mrpEl.style.display = '';
      const disc = Math.round((1 - price / mrp) * 100);
      discEl.textContent = disc + '% OFF';
      discEl.style.display = '';
    } else {
      mrpEl.style.display = 'none';
      discEl.style.display = 'none';
    }

    const btn = document.getElementById('addBtn');
    const msg = document.getElementById('stockMsg');
    if (btn) {
      btn.disabled = !inStock;
      btn.style.opacity = inStock ? '' : '.55';
      btn.style.cursor = inStock ? '' : 'not-allowed';
    }
    if (msg && PDP.variants.length) {
      msg.textContent = inStock
        ? 'Available — ready to order'
        : (variantMatch ? 'This combination is out of stock' : 'This combination is not available');
    }
  }

  document.querySelectorAll('#sizeGroup button, #typeGroup button').forEach(b => {
    b.addEventListener('click', () => {
      [...b.parentNode.children].forEach(x => x.classList.remove('is-active'));
      b.classList.add('is-active');
      refresh();
    });
  });
  refresh();
</script>

<?php elseif ($view === 'cart'):
    $lines = [];
    foreach ($cart as $k => $i) {
        $bits = [];
        if (!empty($i['size']) && $i['size'] !== 'Free Size') $bits[] = $i['size'];
        if (!empty($i['type'])) $bits[] = $i['type'];
        $suffix = $bits ? ' (' . implode(' / ', $bits) . ')' : '';
        $lines[] = "{$i['qty']}x {$i['name']}{$suffix} — " . fmt_inr($i['price']*$i['qty']);
    }
    $preview_msg = "Hi! I'd like to order from *{$vendor['name']}*:\n\n"
                 . implode("\n", $lines)
                 . "\n\n*Total: " . fmt_inr($cart_total) . "*\n\n"
                 . "*Ship to:*\n[your details below]\n\nPlease confirm. Thank you!";

    // Pre-fill from session (carries last-typed values + validation errors)
    $cd = $_SESSION['checkout_data'] ?? [];
    $checkout_errors = $_SESSION['checkout_errors'] ?? [];
    unset($_SESSION['checkout_errors']);
?>

<!-- CART -->
<div class="store-head">
  <a href="/" style="display:flex;align-items:center;gap:6px;color:var(--text-muted);font-weight:500;font-size:14px;"><?= ico('back',17,'var(--text-muted)') ?> Back to store</a>
  <div style="font-size:18px;font-weight:800;margin-left:8px;">Your Cart</div>
  <div style="flex:1;"></div>
</div>

<?php if (!$cart): ?>
  <div class="empty-state">
    <?= ico('bag',52,'var(--sand)') ?>
    <h3>Your cart is empty</h3>
    <div class="text-muted" style="max-width:320px;">Browse products and add items to get started.</div>
    <a href="/" class="btn btn-secondary btn-auto">Browse Products</a>
  </div>
<?php else: ?>
  <div class="cart-page">
    <div class="cart-list">
      <?php foreach ($cart as $k => $i): ?>
        <div class="cart-item">
          <div class="img" style="<?= empty($i['image']) ? stripe_bg($i['placeholder']) : '' ?>">
            <?php if (!empty($i['image'])): ?><img src="<?= h($i['image']) ?>" alt=""><?php endif; ?>
          </div>
          <div class="body">
            <div class="name"><?= h($i['name']) ?></div>
            <?php
              $variantBits = [];
              if (!empty($i['size']) && $i['size'] !== 'Free Size') $variantBits[] = 'Size: ' . h($i['size']);
              if (!empty($i['type'])) $variantBits[] = 'Type: ' . h($i['type']);
              if ($variantBits) echo '<div class="size">' . implode(' · ', $variantBits) . '</div>';
            ?>
            <div class="each"><?= fmt_inr($i['price']) ?> <span class="sm">each</span></div>
            <div class="row">
              <div class="qty-sm">
                <form method="post" action="/" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="op" value="dec"><input type="hidden" name="key" value="<?= h($k) ?>"><input type="hidden" name="next" value="/?cart=1"><button><?= ico('minus',14,'var(--accent)') ?></button></form>
                <span><?= $i['qty'] ?></span>
                <form method="post" action="/" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="op" value="inc"><input type="hidden" name="key" value="<?= h($k) ?>"><input type="hidden" name="next" value="/?cart=1"><button><?= ico('plus',14,'var(--accent)') ?></button></form>
              </div>
              <div class="line"><?= fmt_inr($i['price']*$i['qty']) ?></div>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <aside>
      <div class="cart-sum">
        <div class="lbl">Order Summary</div>
        <?php foreach ($cart as $i):
          $bits = [];
          if (!empty($i['size']) && $i['size'] !== 'Free Size') $bits[] = $i['size'];
          if (!empty($i['type'])) $bits[] = $i['type'];
          $suffix = $bits ? ' (' . h(implode(' / ', $bits)) . ')' : '';
        ?>
          <div class="ln"><span><?= h($i['name']) ?><?= $suffix ?> × <?= $i['qty'] ?></span><strong><?= fmt_inr($i['price']*$i['qty']) ?></strong></div>
        <?php endforeach; ?>
        <hr>
        <div class="total"><span>Total</span><span><?= fmt_inr($cart_total) ?></span></div>
      </div>
      <div class="wa-preview">
        <div class="lbl">WhatsApp Message Preview</div>
        <pre><?= h($preview_msg) ?></pre>
      </div>

      <?php if ($checkout_errors): ?>
        <div class="alert alert-err" style="margin-bottom:12px;">
          <?php foreach ($checkout_errors as $e): ?><div><?= h($e) ?></div><?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form method="post" action="/" class="checkout-form">
        <?= csrf_field() ?>
        <input type="hidden" name="op" value="checkout">

        <div class="lbl" style="margin-bottom:8px;">Delivery details</div>

        <div class="field">
          <label>Full name <span class="req">*</span></label>
          <input type="text" name="cust_name" required autocomplete="name" value="<?= h($cd['name'] ?? '') ?>" placeholder="e.g. Priya Sharma">
        </div>

        <div class="field">
          <label>Address <span class="req">*</span></label>
          <textarea name="cust_address" rows="2" required autocomplete="street-address" placeholder="Flat / house no., street, area"><?= h($cd['address'] ?? '') ?></textarea>
        </div>

        <div class="checkout-row">
          <div class="field">
            <label>City <span class="req">*</span></label>
            <input type="text" name="cust_city" required autocomplete="address-level2" value="<?= h($cd['city'] ?? '') ?>" placeholder="Pune">
          </div>
          <div class="field">
            <label>PIN code <span class="req">*</span></label>
            <input type="text" name="cust_zip" required inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="postal-code" value="<?= h($cd['zip'] ?? '') ?>" placeholder="411001">
          </div>
        </div>

        <div class="checkout-row">
          <div class="field">
            <label>Phone <span class="req">*</span></label>
            <input type="tel" name="cust_phone" required inputmode="tel" autocomplete="tel" value="<?= h($cd['phone'] ?? '') ?>" placeholder="9876543210">
          </div>
          <div class="field">
            <label>Email <span class="opt">(optional)</span></label>
            <input type="email" name="cust_email" autocomplete="email" value="<?= h($cd['email'] ?? '') ?>" placeholder="you@example.com">
          </div>
        </div>

        <button type="submit" class="btn btn-green" style="width:100%;margin-top:6px;"><?= ico('chat',20,'#fff') ?> Order on WhatsApp</button>
        <div class="text-muted" style="font-size:11px;text-align:center;margin-top:8px;">Tapping this opens WhatsApp with your full order &amp; address pre-filled. The seller will confirm before dispatch.</div>
      </form>

      <form method="post" action="/" style="margin-top:14px;"><?= csrf_field() ?><input type="hidden" name="op" value="clear"><input type="hidden" name="next" value="/?cart=1"><button class="btn btn-ghost" onclick="return confirm('Empty cart?');">Empty cart</button></form>
    </aside>
  </div>
<?php endif; ?>

<?php else: // home / catalogue ?>

<!-- Desktop header -->
<div class="store-head">
  <div class="brand">
    <?php if (!empty($vendor['logo_path'])): ?>
      <img src="<?= h($vendor['logo_path']) ?>" style="width:36px;height:36px;border-radius:10px;object-fit:cover;">
    <?php else: ?>
      <div class="brand-logo">
        <svg width="18" height="18" viewBox="0 0 20 20" fill="none">
          <rect x="2" y="4"   width="8" height="2.2" rx="1.1" fill="rgba(255,255,255,.95)"/>
          <rect x="2" y="8.5" width="16" height="2.2" rx="1.1" fill="rgba(255,255,255,.7)"/>
          <rect x="2" y="13"  width="12" height="2.2" rx="1.1" fill="rgba(255,255,255,.45)"/>
        </svg>
      </div>
    <?php endif; ?>
    <div>
      <div class="name"><?= h($vendor['name']) ?></div>
      <div class="tag"><?= h($vendor['tagline'] ?? '') ?></div>
    </div>
  </div>
  <div class="open-pill"><span class="dot"></span> Open now</div>
  <a href="/?cart=1" class="cart"><?= ico('bag',17,'#fff') ?> Cart <?php if ($cart_count): ?><span class="count"><?= $cart_count ?></span><?php endif; ?></a>
</div>

<!-- Mobile hero -->
<div class="store-hero-mobile">
  <div class="pill"><span class="dot"></span> Open now</div>
  <h1><?= h($vendor['name']) ?></h1>
  <div class="tag"><?= h($vendor['tagline'] ?? '') ?></div>
  <?php if (!empty($vendor['phone'])): ?><div class="phone"><?= ico('phone',11,'rgba(255,255,255,.5)') ?> <?= h($vendor['phone']) ?></div><?php endif; ?>
</div>

<!-- Mobile category scroll -->
<div class="store-cats-scroll">
  <a href="/" class="chip <?= !$active_cat?'is-active':'' ?>">All</a>
  <?php foreach ($categories as $c): ?>
    <a href="/?c=<?= (int)$c['id'] ?>" class="chip <?= $active_cat===(int)$c['id']?'is-active':'' ?>"><?= h($c['name']) ?></a>
  <?php endforeach; ?>
</div>

<div class="store-body">
  <aside class="store-side">
    <div class="lbl">Categories</div>
    <a href="/" class="<?= !$active_cat?'is-active':'' ?>"><span>All</span><span class="count"><?= count($products) ?></span></a>
    <?php foreach ($categories as $c): ?>
      <a href="/?c=<?= (int)$c['id'] ?>" class="<?= $active_cat===(int)$c['id']?'is-active':'' ?>"><span><?= h($c['name']) ?></span><span class="count"><?= (int)$c['product_count'] ?></span></a>
    <?php endforeach; ?>
    <div style="padding:20px 16px 0;margin-top:8px;border-top:1px solid var(--border);">
      <div style="background:var(--green-bg);border-radius:12px;padding:14px 12px;color:var(--green);">
        <?= ico('chat',18,'var(--green)') ?>
        <div style="font-size:13px;line-height:1.5;margin-top:6px;">Add to cart and <strong>order via WhatsApp</strong></div>
      </div>
    </div>
  </aside>

  <main class="store-main">
    <h2>
      <?= $active_cat ? h(current(array_filter($categories, fn($c) => $c['id']==$active_cat))['name'] ?? 'Products') : 'All Products' ?>
      <span class="n">(<?= count($products) ?>)</span>
    </h2>

    <?php if (!$products): ?>
      <div class="empty-state">
        <?= ico('grid',48,'var(--sand)') ?>
        <h3>No products in this collection yet</h3>
        <div class="text-muted">Check back soon — the store is being updated.</div>
      </div>
    <?php else: ?>
      <div class="sgrid">
        <?php foreach ($products as $p):
          $img       = $p['images'][0]['path'] ?? null;
          $hasVar    = !empty($p['has_variants']);
          $display   = $hasVar ? (float)$p['min_price'] : (float)$p['price'];
          $disc      = (!$hasVar && $p['mrp'] > $p['price']) ? round((1 - $p['price'] / $p['mrp']) * 100) : 0;
        ?>
          <a class="scard" href="/?p=<?= (int)$p['id'] ?>">
            <div class="thumb" style="<?= $img ? '' : stripe_bg($p['placeholder_color']) ?>">
              <?php if ($img): ?><img src="<?= h($img) ?>" alt="<?= h($p['name']) ?>">
              <?php else: ?><span style="font-family:monospace;font-size:9px;color:rgba(0,0,0,.22);"><?= h($p['category_name'] ?? '') ?></span><?php endif; ?>
              <?php if ($disc): ?><span class="discount-tag badge-discount"><?= $disc ?>% off</span><?php endif; ?>
              <?php if (!$p['in_stock']): ?><div class="oos-overlay"><span>Out of stock</span></div><?php endif; ?>
            </div>
            <div class="body">
              <div class="name"><?= h($p['name']) ?></div>
              <div class="row">
                <div>
                  <?php if ($hasVar): ?><span class="text-muted" style="font-size:11px;">from </span><?php endif; ?>
                  <span class="price"><?= fmt_inr($display) ?></span>
                  <?php if (!$hasVar && $p['mrp']>$p['price']): ?><span class="mrp"><?= fmt_inr($p['mrp']) ?></span><?php endif; ?>
                </div>
                <?php if ($p['in_stock'] && !$hasVar):
                  $sz = $p['sizes'][0]; ?>
                  <form method="post" action="/" onclick="event.stopPropagation();" style="display:inline;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="op" value="add">
                    <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                    <input type="hidden" name="size" value="<?= h($sz) ?>">
                    <input type="hidden" name="type" value="">
                    <input type="hidden" name="next" value="/">
                    <button class="add" onclick="event.stopPropagation();" type="submit" aria-label="Add"><?= ico('plus',15,'var(--accent)') ?></button>
                  </form>
                <?php endif; ?>
              </div>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>
</div>

<?php endif; // end home view ?>

<?php
// Floating cart CTA — show on every view that isn't the cart itself,
// so customers always have a one-tap path to checkout once they have items.
if ($cart_count && $view !== 'cart'): ?>
  <a href="/?cart=1" class="wa-float">
    <span class="pill"><?= $cart_count ?></span>
    <?= ico('bag',18,'#fff') ?>
    <span>View Cart — <?= fmt_inr($cart_total) ?></span>
  </a>
<?php endif; ?>

<footer style="padding:20px 24px;text-align:center;color:var(--text-muted);font-size:12px;border-top:1px solid var(--border);margin-top:40px;">
  Powered by <a href="https://<?= h(cfg('apex_domain')) ?>" style="color:var(--accent);">ecatalogue</a> · <?= h($vendor['name']) ?>
</footer>

<script src="<?= asset('/assets/js/app.js') ?>"></script>
</body>
</html>
