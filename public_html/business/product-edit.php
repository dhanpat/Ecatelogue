<?php
require __DIR__ . '/../includes/layout-dashboard.php';
const MAX_PHOTOS = 10;

$v   = require_login();
$vid = (int)$v['id'];
$categories = vendor_categories($vid);
$pid = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Load existing or blank
$product = [
    'id' => 0, 'name' => '', 'description' => '', 'price' => '', 'mrp' => '',
    'sizes_csv' => 'Free Size', 'types_csv' => '', 'in_stock' => 1, 'category_id' => null,
    'placeholder_color' => '#C0B0D0', 'images' => [], 'variants' => [],
];
if ($pid) {
    $p = vendor_product_get($vid, $pid);
    if (!$p) redirect('/business/products.php');
    $product = array_merge($product, $p);
}

// Photos shown in the form: ref ("id:12" or "tmp:/uploads/tmp/x.jpg") => preview URL
$photos = [];
foreach ($product['images'] as $im) $photos['id:' . $im['id']] = thumb($im['path']);

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name  = trim($_POST['name'] ?? '');
    $desc  = trim($_POST['description'] ?? '');
    $price = max(0, (float)($_POST['price'] ?? 0));
    $mrp   = max(0, (float)($_POST['mrp'] ?? 0));
    $cid   = (int)($_POST['category_id'] ?? 0) ?: null;
    if ($cid && !vendor_owns_category($vid, $cid)) $cid = null;
    $instock = !empty($_POST['in_stock']) ? 1 : 0;
    $sizes = implode(', ', csv_options((string)($_POST['sizes'] ?? ''), 'Free Size'));
    $types = implode(', ', csv_options((string)($_POST['types'] ?? '')));
    $color = preg_match('~^#[0-9A-Fa-f]{6}$~', $_POST['color'] ?? '') ? $_POST['color'] : '#C0B0D0';
    $variants_in = json_decode((string)($_POST['variants_json'] ?? '[]'), true);
    if (!is_array($variants_in)) $variants_in = [];

    // Keep only references this seller really has, in the order they chose.
    $known = $photos; $photos = [];
    foreach (array_slice(array_unique((array)($_POST['photos'] ?? [])), 0, MAX_PHOTOS) as $ref) {
        if (isset($known[$ref])) $photos[$ref] = $known[$ref];
        elseif (str_starts_with((string)$ref, 'tmp:') && isset($_SESSION['tmp_photos'][substr($ref, 4)])) $photos[$ref] = thumb(substr($ref, 4));
    }

    try {
        // Check everything before writing anything.
        if (mb_strlen($name) < 2) throw new RuntimeException('Product name is required.');
        if (mb_strlen($name) > 200) throw new RuntimeException('Please keep the product name under 200 characters.');
        if ($price <= 0) throw new RuntimeException('Please enter a selling price.');
        if ($price > 9999999 || $mrp > 9999999) throw new RuntimeException('That price looks too high. Please check it.');
        if (mb_strlen($sizes) > 200 || mb_strlen($types) > 200) throw new RuntimeException('That is too many sizes or types. Please shorten the list.');
        if ($mrp < $price) $mrp = $price;

        // Browsers without JavaScript post the files directly.
        $direct = [];
        foreach ((array)($_FILES['images']['name'] ?? []) as $i => $n) {
            if ($n === '' || count($photos) + count($direct) >= MAX_PHOTOS) continue;
            $direct[] = store_image(array_map(fn($col) => $col[$i], $_FILES['images']), 'products');
        }

        $fields = [
            'category_id' => $cid, 'name' => $name, 'description' => $desc, 'price' => $price, 'mrp' => $mrp,
            'sizes_csv' => $sizes, 'types_csv' => $types, 'in_stock' => $instock, 'placeholder_color' => $color,
        ];
        $id = $pid;
        db()->beginTransaction();
        try {
            if ($id) vendor_product_update($vid, $id, $fields);
            else     $id = vendor_product_create($vid, $fields);
            // Replace the variant pricing set (empty array = revert to base price).
            vendor_product_variants_replace($vid, $id, $variants_in);
            $order = 0; $keep = [];
            foreach (array_keys($photos) as $ref) {
                if (str_starts_with($ref, 'id:')) { $keep[(int)substr($ref, 3)] = $order++; continue; }
                $url = claim_tmp_photo(substr($ref, 4));
                if ($url) vendor_product_image_add($vid, $id, $url, $order++);
            }
            foreach ($direct as $url) vendor_product_image_add($vid, $id, $url, $order++);
            foreach ($keep as $imgId => $pos) vendor_product_image_position($vid, $id, $imgId, $pos);
            $gone = array_diff(array_column($product['images'], 'id'), array_keys($keep));
            // With JavaScript off there is no photo list to compare against.
            $removed = !empty($_POST['photos_js']) && $gone ? vendor_product_images_delete($vid, $id, $gone) : [];
            db()->commit();
        } catch (Throwable $e) {
            db()->rollBack();
            throw $e;
        }
        foreach ($removed as $url) delete_upload($url);

        $_SESSION['flash'] = $pid ? 'Changes saved.' : 'Product added.';
        redirect(!empty($_POST['add_another']) ? '/business/product-edit.php' : '/business/products.php');
    } catch (Throwable $e) {
        if (!$e instanceof RuntimeException || $e instanceof PDOException) {
            error_log('product save: ' . $e->getMessage());
            $err = 'We could not save this product. Please try again.';
        } else $err = $e->getMessage();
        // keep the form values
        $product = array_merge($product, [
            'name'=>$name,'description'=>$desc,'price'=>$price ?: '','mrp'=>$mrp ?: '',
            'sizes_csv'=>$sizes,'types_csv'=>$types,'in_stock'=>$instock,
            'category_id'=>$cid,'placeholder_color'=>$color,'variants'=>$variants_in,
        ]);
    }
}

$isEdit = (int)$product['id'] > 0;
$title = $isEdit ? 'Edit Product' : 'Add Product';
$action = '<a class="btn btn-secondary btn-sm btn-auto" href="/business/products.php">← Back to Products</a>';
dashboard_layout_start('products', $title, $action);
?>

<?php if ($err): ?><div class="alert alert-err"><?= h($err) ?></div><?php endif; ?>

<form method="post" enctype="multipart/form-data" style="display:flex;flex-direction:column;gap:16px;max-width:1100px;">
  <?= csrf_field() ?>
  <div style="display:grid;grid-template-columns:280px 1fr;gap:28px;" class="form-grid">
    <!-- LEFT: photos -->
    <div class="card card-pad" id="photoBox" data-max="<?= MAX_PHOTOS ?>">
      <div class="label">Product photos</div>
      <div class="ph-grid" id="photoGrid">
        <?php foreach ($photos as $ref => $src): ?>
          <div class="ph" draggable="true" data-state="ok">
            <img src="<?= h($src) ?>" alt=""><span class="ph-cover">Cover</span>
            <button type="button" class="ph-x" aria-label="Remove photo">×</button>
            <button type="button" class="ph-first">Make cover</button>
            <input type="hidden" name="photos[]" value="<?= h($ref) ?>">
          </div>
        <?php endforeach; ?>
      </div>
      <input type="hidden" name="photos_js" id="photosJs" value="">
      <label class="ph-add" for="photoInput"><?= ico('plus', 18, 'var(--accent)') ?> Add photos</label>
      <input type="file" id="photoInput" name="images[]" accept="image/*" multiple class="ph-input">
      <div class="ph-note" id="photoNote" role="status" aria-live="polite"></div>
      <div class="text-muted" style="font-size:12px;line-height:1.5;">Up to <?= MAX_PHOTOS ?> photos. Pick them all at once; large phone photos are made smaller before upload. Drag to change the order.</div>

      <details class="ph-swatch" <?= $photos ? '' : 'open' ?>>
        <summary>Colour shown when there is no photo</summary>
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px;">
          <?php foreach (['#C0B0D0','#D0B8C8','#D8C8A8','#C0B0D8','#B8B8C0','#D0B0B0','#B0C8D0','#C8D0B0'] as $c): ?>
            <label class="swatch" title="<?= $c ?>"><input type="radio" name="color" value="<?= $c ?>" <?= $product['placeholder_color']===$c ? 'checked':'' ?>><span style="background:<?= $c ?>"></span></label>
          <?php endforeach; ?>
        </div>
      </details>
    </div>

    <!-- RIGHT: fields -->
    <div style="display:flex;flex-direction:column;gap:16px;">
      <div class="field">
        <label>Product name</label>
        <input type="text" name="name" required placeholder="e.g. Cotton Kurti – Blue Floral" value="<?= h($product['name']) ?>">
      </div>

      <div>
        <div class="label" style="margin-bottom:8px;">Category</div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          <?php foreach ($categories as $c): ?>
            <label class="chip <?= (int)$product['category_id']===(int)$c['id']?'is-active':'' ?>">
              <input type="radio" name="category_id" value="<?= (int)$c['id'] ?>" <?= (int)$product['category_id']===(int)$c['id']?'checked':'' ?> style="display:none;" onchange="this.closest('div').querySelectorAll('label').forEach(l=>l.classList.remove('is-active'));this.closest('label').classList.add('is-active');">
              <?= h($c['name']) ?>
            </label>
          <?php endforeach; ?>
          <?php if (!$categories): ?>
            <span class="text-muted" style="font-size:13px;">No categories yet. <a href="/business/categories.php">Add one</a>.</span>
          <?php endif; ?>
        </div>
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
        <div class="field"><label>Selling price (₹)</label><input type="number" step="1" min="0" name="price" required placeholder="599" value="<?= is_numeric($product['price']) ? (float)$product['price'] : h($product['price']) ?>"></div>
        <div class="field"><label>MRP / original (₹)</label><input type="number" step="1" min="0" name="mrp" placeholder="799" value="<?= is_numeric($product['mrp']) ? (float)$product['mrp'] : h($product['mrp']) ?>"></div>
      </div>

      <div class="field">
        <label>Sizes, with commas between them</label>
        <input type="text" name="sizes" id="sizesInput" value="<?= h($product['sizes_csv']) ?>" placeholder="S, M, L, XL. Write Free Size if there is only one.">
      </div>

      <div class="field">
        <label>Other choice, such as colour or fabric (optional)</label>
        <input type="text" name="types" id="typesInput" value="<?= h($product['types_csv'] ?? '') ?>" placeholder="Cotton, Silk, Linen">
      </div>

      <!-- Variant pricing matrix -->
      <div class="card card-pad" id="variantMatrix" style="display:none;">
        <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:10px;flex-wrap:wrap;">
          <div>
            <div style="font-size:15px;font-weight:600;">A price for each option (optional)</div>
            <div class="text-muted" style="font-size:12px;margin-top:2px;">
              Fill in the options you sell and leave the rest blank. If you leave all of them blank, every option costs the selling price above.
            </div>
          </div>
          <button type="button" class="btn btn-ghost btn-sm btn-auto" id="variantsApplyBase">Copy selling price</button>
        </div>
        <div id="variantGrid" style="overflow-x:auto;"></div>
      </div>
      <textarea name="variants_json" id="variantsJson" style="display:none;"><?= h(json_encode($product['variants'] ?? [])) ?></textarea>

      <div class="field">
        <label>Description</label>
        <textarea name="description" rows="4" placeholder="Fabric and size, what is included, how to wash it. Answer what customers usually ask."><?= h($product['description']) ?></textarea>
      </div>

      <div class="card card-pad" style="display:flex;align-items:center;justify-content:space-between;">
        <div>
          <div style="font-size:15px;font-weight:600;">In Stock</div>
          <div class="text-muted" style="font-size:13px;">Turn off to show “Sold out” and stop orders.</div>
        </div>
        <label style="position:relative;display:inline-block;width:44px;height:26px;">
          <input type="checkbox" name="in_stock" value="1" <?= $product['in_stock']?'checked':'' ?> style="opacity:0;width:0;height:0;" onchange="this.nextElementSibling.style.background=this.checked?'var(--accent)':'var(--border)';this.nextElementSibling.firstElementChild.style.left=this.checked?'21px':'3px';">
          <span style="position:absolute;inset:0;border-radius:13px;background:<?= $product['in_stock']?'var(--accent)':'var(--border)' ?>;transition:background .15s;">
            <span style="position:absolute;top:3px;left:<?= $product['in_stock']?'21px':'3px' ?>;width:20px;height:20px;border-radius:10px;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.18);transition:left .15s;"></span>
          </span>
        </label>
      </div>

      <?php if (!$isEdit): ?>
        <label class="check"><input type="checkbox" name="add_another" value="1" <?= !empty($_POST['add_another']) ? 'checked' : '' ?>> Open a blank form after saving, I have more to add</label>
      <?php endif; ?>
      <div style="display:flex;gap:10px;margin-top:8px;">
        <button type="submit" class="btn btn-primary"><?= $isEdit?'Save changes':'Add to catalogue' ?></button>
        <a href="/business/products.php" class="btn btn-ghost btn-auto">Cancel</a>
      </div>
    </div>
  </div>
</form>

<style>
@media(max-width:899px){.form-grid{grid-template-columns:1fr!important;}}
#variantGrid table{border-collapse:collapse;width:100%;font-size:13px;}
#variantGrid th,#variantGrid td{border:1px solid var(--border);padding:6px 8px;text-align:left;vertical-align:middle;}
#variantGrid th{background:var(--bg);font-weight:600;}
#variantGrid td.hd{background:var(--bg);font-weight:600;white-space:nowrap;}
#variantGrid input[type=number]{width:80px;padding:4px 6px;border:1px solid var(--border);border-radius:6px;font-size:13px;}
#variantGrid label.cell{display:inline-flex;align-items:center;gap:4px;font-size:11px;color:var(--text-muted);}
#variantGrid .cell-row{display:flex;align-items:center;gap:10px;flex-wrap:wrap;}
#variantGrid td.off{background:rgba(0,0,0,0.02);}
#variantGrid td.off input[type=number].m,#variantGrid td.off label.cell{opacity:.35;pointer-events:none;}
</style>
<script>
(function(){
  const $sizes  = document.getElementById('sizesInput');
  const $types  = document.getElementById('typesInput');
  const $matrix = document.getElementById('variantMatrix');
  const $grid   = document.getElementById('variantGrid');
  const $json   = document.getElementById('variantsJson');
  const $apply  = document.getElementById('variantsApplyBase');
  const $price  = document.querySelector('input[name=price]');

  const esc = s => String(s).replace(/[&<>"']/g, c => '&#' + c.charCodeAt(0) + ';');
  const parseCsv = s => (s || '').split(',').map(x => x.trim()).filter(Boolean);

  // Current variant data, keyed by `${size}\x1F${type}`.
  // A cell is "enabled" iff its price > 0.
  let data = {};
  try {
    const seed = JSON.parse($json.value || '[]');
    seed.forEach(v => {
      const k = (v.size || '') + '\x1F' + (v.type || '');
      data[k] = { price: Number(v.price), mrp: v.mrp == null ? null : Number(v.mrp), in_stock: !!Number(v.in_stock) };
    });
  } catch(e) { data = {}; }

  function render() {
    const sizes = parseCsv($sizes.value);
    const types = parseCsv($types.value);
    const sizeDim = sizes.length ? sizes : ['Free Size'];
    const typeDim = types.length ? types : [''];
    // Show the matrix whenever there is something meaningful to split on:
    // >= 2 sizes OR any explicit types.
    const show = (sizes.length > 1) || (types.length >= 1);
    $matrix.style.display = show ? '' : 'none';
    if (!show) { sync(); return; }

    let html = '<table><thead><tr><th></th>';
    typeDim.forEach(t => html += '<th>' + (esc(t) || 'Price') + '</th>');
    html += '</tr></thead><tbody>';
    sizeDim.forEach(s => {
      html += '<tr><td class="hd">' + (esc(s) || '—') + '</td>';
      typeDim.forEach(t => {
        const k  = s + '\x1F' + t;
        const d  = data[k] || {};
        const on = (d.price ?? 0) > 0;
        html += '<td class="' + (on ? 'on' : 'off') + '" data-k="' + encodeURIComponent(k) + '">'
              + '<div class="cell-row">'
              +   '<span>₹</span><input type="number" step="1" min="0" class="p" placeholder="price" value="' + (d.price ?? '') + '">'
              +   '<label class="cell">MRP ₹<input type="number" step="1" min="0" class="m" placeholder="opt" value="' + (d.mrp ?? '') + '"></label>'
              +   '<label class="cell"><input type="checkbox" class="st" ' + (d.in_stock===false?'':'checked') + '> in stock</label>'
              + '</div>'
              + '</td>';
      });
      html += '</tr>';
    });
    html += '</tbody></table>';
    $grid.innerHTML = html;
    sync();
  }

  // Read cells back into data{} and serialize to JSON for submit.
  // Rule: price > 0 ⇒ variant exists. Blank/0 ⇒ variant not sold.
  function sync() {
    data = {};
    $grid.querySelectorAll('td[data-k]').forEach(td => {
      const k = decodeURIComponent(td.dataset.k);
      const p = parseFloat(td.querySelector('.p').value);
      const m = td.querySelector('.m').value;
      const st = td.querySelector('.st').checked;
      const on = !isNaN(p) && p > 0;
      td.classList.toggle('on', on);
      td.classList.toggle('off', !on);
      if (on) {
        data[k] = {
          price: p,
          mrp: (m === '' || isNaN(parseFloat(m))) ? null : parseFloat(m),
          in_stock: st ? 1 : 0,
        };
      }
    });
    const out = Object.entries(data).map(([k, v]) => {
      const [size, type] = k.split('\x1F');
      return { size, type, ...v };
    });
    $json.value = JSON.stringify(out);
  }

  // Fill every cell with the base price
  $apply.addEventListener('click', () => {
    const bp = parseFloat($price.value) || 0;
    if (bp <= 0) { alert('Enter the selling price first.'); return; }
    $grid.querySelectorAll('td[data-k] .p').forEach(inp => { inp.value = bp; });
    sync();
  });

  $sizes.addEventListener('input', render);
  $types.addEventListener('input', render);
  $grid.addEventListener('input', sync);
  $grid.addEventListener('change', sync);
  render();
})();
</script>

<script>document.getElementById('photosJs').value = '1';</script>
<script src="<?= asset('/assets/js/photos.js') ?>"></script>
<?php dashboard_layout_end(); ?>
