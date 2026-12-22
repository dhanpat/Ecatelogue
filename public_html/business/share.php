<?php
require __DIR__ . '/../includes/layout-dashboard.php';
$v = require_login();
$store_url = vendor_url($v);
$qr_src = 'https://api.qrserver.com/v1/create-qr-code/?size=360x360&margin=6&data=' . urlencode($store_url);
$wa_text = urlencode("Hi! Check out my store on ecatalogue: " . $store_url);
dashboard_layout_start('share', 'Share Store');
?>

<div class="share-card" style="margin:0 auto;">
  <div class="qr-box"><img src="<?= h($qr_src) ?>" alt="Store QR code"></div>
  <div style="font-size:16px;font-weight:700;margin-bottom:4px;"><?= h($v['name']) ?></div>
  <div class="share-link"><?= h($store_url) ?></div>

  <button onclick="navigator.clipboard.writeText('<?= h($store_url) ?>').then(()=>{this.innerHTML='✓ Link Copied!';setTimeout(()=>location.reload(), 1800);});" class="btn btn-primary"><?= ico('link', 16, '#fff') ?> Copy Store Link</button>
  <a href="https://wa.me/?text=<?= $wa_text ?>" target="_blank" rel="noopener" class="btn btn-green" style="margin-top:10px;"><?= ico('chat',16,'#fff') ?> Share on WhatsApp</a>
  <a href="<?= h($qr_src) ?>&download=1" download="<?= h($v['slug']) ?>-qr.png" class="btn btn-ghost" style="margin-top:10px;"><?= ico('share',16,'var(--text-muted)') ?> Download QR code</a>
</div>

<div class="card card-pad" style="max-width:480px;margin:20px auto 0;background:var(--accent-light);border-color:transparent;">
  <div class="label" style="color:var(--accent);margin-bottom:6px;">Pro tip</div>
  <div style="font-size:14px;color:var(--text);">Print the QR on your visiting card, shop signage, or share the link in your WhatsApp status — customers can browse and order in one tap.</div>
</div>

<?php dashboard_layout_end(); ?>
