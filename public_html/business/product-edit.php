<?php
require __DIR__ . '/../includes/layout-dashboard.php';
$v = require_login();
$categories = vendor_categories((int)$v['id']);
$pid = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Load existing or blank
$product = [
    'id' => 0, 'name' => '', 'description' => '', 'price' => '', 'mrp' => '',
    'sizes_csv' => 'Free Size', 'types_csv' => '', 'in_stock' => 1, 'category_id' => null,
    'placeholder_color' => '#C0B0D0', 'images' => [], 'variants' => [],
];
if ($pid) {
    $p = vendor_product_get((int)$v['id'], $pid);
    if (!$p) redirect('/business/products.php');
    $product = array_merge($product, $p);
}

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name  = trim($_POST['name'] ?? '');
    $desc  = trim($_POST['description'] ?? '');
    $price = max(0, (float)($_POST['price'] ?? 0));
    $mrp   = max(0, (float)($_POST['mrp'] ?? 0));
    $cid   = (int)($_POST['category_id'] ?? 0) ?: null;
    $instock = !empty($_POST['in_stock']) ? 1 : 0;
    $sizes = trim($_POST['sizes'] ?? 'Free Size');
    $types = trim($_POST['types'] ?? '');
    $color = preg_match('~^#[0-9A-Fa-f]{6}$~', $_POST['color'] ?? '') ? $_POST['color'] : '#C0B0D0';
    $variants_in = json_decode((string)($_POST['variants_json'] ?? '[]'), true);
    if (!is_array($variants_in)) $variants_in = [];

    try {
        if (strlen($name) < 2) throw new RuntimeException('Product name is required.');
        if ($price <= 0) throw new RuntimeException('Please enter a selling price.');
        if ($mrp < $price) $mrp = $price;

        $fields = [
            'category_id'       => $cid,
            'name'              => $name,
            'description'       => $desc,
            'price'             => $price,
            'mrp'               => $mrp,
            'sizes_csv'         => $sizes,
            'types_csv'         => $types,
            'in_stock'          => $instock,
            'placeholder_color' => $color,
        ];
        if ($pid) {
            vendor_product_update((int)$v['id'], $pid, $fields);
        } else {
            $pid = vendor_product_create((int)$v['id'], $fields);
        }

        // Replace the variant pricing set (empty array = revert to base price).
        vendor_product_variants_replace((int)$v['id'], $pid, $variants_in);

        // Handle image uploads (append)
        if (!empty($_FILES['images']['name'][0])) {
            $order = vendor_product_image_max_order((int)$v['id'], $pid);
            foreach ($_FILES['images']['name'] as $i => $n) {
                if ($_FILES['images']['error'][$i] !== UPLOAD_ERR_OK) continue;
                $file = [
                    'name'     => $_FILES['images']['name'][$i],
                    'type'     => $_FILES['images']['type'][$i],
                    'tmp_name' => $_FILES['images']['tmp_name'][$i],
                    'error'    => $_FILES['images']['error'][$i],
                    'size'     => $_FILES['images']['size'][$i],
                ];
                $url = save_upload($file, 'products');
                if ($url) {
                    $order++;
                    vendor_product_image_add((int)$v['id'], $pid, $url, $order);
                }
            }
        }

        // Delete selected images
        if (!empty($_POST['delete_images']) && is_array($_POST['delete_images'])) {
            $deleted = vendor_product_images_delete((int)$v['id'], $pid, $_POST['delete_images']);
            foreach ($deleted as $url) {
                $abs = __DIR__ . '/..' . $url;
                if (is_file($abs)) @unlink($abs);
            }
        }

        $_SESSION['flash'] = $product['id'] ? 'Changes saved.' : 'Product added.';
        redirect('/business/products.php');
    } catch (Throwable $e) {
        $err = $e->getMessage();
        // keep the form values
        $product = array_merge($product, [
            'name'=>$name,'description'=>$desc,'price'=>$price,'mrp'=>$mrp,
            'sizes_csv'=>$sizes,'types_csv'=>$types,'in_stock'=>$instock,
            'category_id'=>$cid,'placeholder_color'=>$color,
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
    <!-- LEFT: images + placeholder -->
    <div class="card" style="overflow:hidden;">
      <div style="height:180px;<?= stripe_bg($product['placeholder_color']) ?>display:flex;align-items:center;justify-content:center;">
        <?php if (!empty($product['images'][0]['path'])): ?>
          <img src="<?= h($product['images'][0]['path']) ?>" style="width:100%;height:100%;object-fit:cover;">
        <?php else: ?>
          <span style="font-family:monospace;font-size:10px;color:rgba(0,0,0,.25);">product photo</span>
        <?php endif; ?>
      </div>
      <div style="padding:14px;">
        <div class="label" style="margin-bottom:10px;">Placeholder colour</div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          <?php foreach (['#C0B0D0','#D0B8C8','#D8C8A8','#C0B0D8','#B8B8C0','#D0B0B0','#B0C8D0','#C8D0B0'] as $c): ?>
            <label style="cursor:pointer;">
              <input type="radio" name="color" value="<?= $c ?>" <?= $product['placeholder_color']===$c ? 'checked':'' ?> style="display:none;" onchange="this.closest('label').parentElement.querySelectorAll('span').forEach(s=>s.style.outline='');this.closest('label').querySelector('span').style.outline='3px solid var(--accent)';">
              <span style="display:block;width:26px;height:26px;border-radius:7px;background:<?= $c ?>;outline:<?= $product['placeholder_color']===$c ? '3px solid var(--accent)' : 'none' ?>;outline-offset:1px;"></span>
            </label>
          <?php endforeach; ?>
        </div>

        <div class="label" style="margin-top:18px;margin-bottom:6px;">Product photos</div>
        <input type="file" name="images[]" accept="image/*" multiple class="input" style="padding:8px;">
        <div class="text-muted" style="font-size:12px;margin-top:6px;">JPEG, PNG, WEBP. Up to <?= (int)cfg('max_upload_mb') ?>MB each.</div>

        <?php if (!empty($product['images'])): ?>
          <div class="label" style="margin-top:16px;">Existing photos</div>
          <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-top:8px;">
            <?php foreach ($product['images'] as $im): ?>
              <label style="position:relative;border-radius:8px;overflow:hidden;cursor:pointer;border:2px solid var(--border);aspect-ratio:1;">
                <img src="<?= h($im['path']) ?>" style="width:100%;height:100%;object-fit:cover;">
                <span style="position:absolute;top:4px;right:4px;background:rgba(0,0,0,.5);color:#fff;padding:2px 5px;border-radius:6px;font-size:10px;">
                  <input type="checkbox" name="delete_images[]" value="<?= (int)$im['id'] ?>" style="margin:0;"> del
                </span>
              </label>
            <?php endforeach; ?>
          </div>
          <div class="text-muted" style="font-size:11px;margin-top:6px;">Tick images to delete on save.</div>
        <?php endif; ?>
      </div>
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
        <div class="field"><label>Selling price (₹)</label><input type="number" step="1" min="0" name="price" required placeholder="599" value="<?= h($product['price']) ?>"></div>
        <div class="field"><label>MRP / original (₹)</label><input type="number" step="1" min="0" name="mrp" placeholder="799" value="<?= h($product['mrp']) ?>"></div>
      </div>

      <div class="field">
        <label>Sizes (comma-separated — use "Free Size" if not applicable)</label>
        <input type="text" name="sizes" id="sizesInput" value="<?= h($product['sizes_csv']) ?>" placeholder="XS, S, M, L, XL">
      </div>

      <div class="field">
        <label>Type (comma-separated — optional, e.g. fabric, colour, variant)</label>
        <input type="text" name="types" id="typesInput" value="<?= h($product['types_csv'] ?? '') ?>" placeholder="Cotton, Silk, Linen">
      </div>

      <!-- Variant pricing matrix -->
      <div class="card card-pad" id="variantMatrix" style="display:none;">
        <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:10px;">
          <div>
            <div style="font-size:15px;font-weight:600;">Variant pricing (optional)</div>
            <div class="text-muted" style="font-size:12px;margin-top:2px;">
              Enter a price for every size/type combo you sell. Leave a cell's price blank to mark that combo as "not available". Leave the whole matrix empty to use the base price above.
            </div>
          </div>
          <button type="button" class="btn btn-ghost btn-sm btn-auto" id="variantsApplyBase">Fill all with base price</button>
        </div>
        <div id="variantGrid" style="overflow-x:auto;"></div>
      </div>
      <textarea name="variants_json" id="variantsJson" style="display:none;"><?= h(json_encode($product['variants'] ?? [])) ?></textarea>

      <div class="field">
        <label>Description</label>
        <textarea name="description" rows="4" placeholder="Fabric, size, colour, usage…"><?= h($product['description']) ?></textarea>
      </div>

      <div class="card card-pad" style="display:flex;align-items:center;justify-content:space-between;">
        <div>
          <div style="font-size:15px;font-weight:600;">In Stock</div>
          <div class="text-muted" style="font-size:13px;">Visible and orderable on your storefront.</div>
        </div>
        <label style="position:relative;display:inline-block;width:44px;height:26px;">
          <input type="checkbox" name="in_stock" value="1" <?= $product['in_stock']?'checked':'' ?> style="opacity:0;width:0;height:0;peer" onchange="this.nextElementSibling.style.background=this.checked?'var(--accent)':'var(--border)';this.nextElementSibling.firstElementChild.style.left=this.checked?'21px':'3px';">
          <span style="position:absolute;inset:0;border-radius:13px;background:<?= $product['in_stock']?'var(--accent)':'var(--border)' ?>;transition:background .15s;">
            <span style="position:absolute;top:3px;left:<?= $product['in_stock']?'21px':'3px' ?>;width:20px;height:20px;border-radius:10px;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.18);transition:left .15s;"></span>
          </span>
        </label>
      </div>

      <div style="display:flex;gap:10px;margin-top:8px;">
        <button type="submit" class="btn btn-primary"><?= $isEdit?'Save Changes':'Add to Catalogue' ?></button>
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

  const parseCsv = s => (s || '').split(',').map(x => x.trim()).filter(Boolean);

  // Current variant data, keyed by `${size}\x1F${type}`.
  // A cell is "enabled" iff its price > 0.
  let data = {};
  try {
    const seed = JSON.parse($json.value || '[]');
    seed.forEach(v => {
      const k = (v.size || '') + '\x1F' + (v.type || '');
      data[k] = { price: Number(v.price), mrp: v.mrp, in_stock: !!v.in_stock };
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
    typeDim.forEach(t => html += '<th>' + (t || '—') + '</th>');
    html += '</tr></thead><tbody>';
    sizeDim.forEach(s => {
      html += '<tr><td class="hd">' + (s || '—') + '</td>';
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
    if (bp <= 0) { alert('Enter a base price first.'); return; }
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

<?php dashboard_layout_end(); ?>
