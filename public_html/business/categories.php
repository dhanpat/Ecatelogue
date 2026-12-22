<?php
require __DIR__ . '/../includes/layout-dashboard.php';
$v = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $name = trim($_POST['name'] ?? '');
        if (strlen($name) >= 1 && strlen($name) <= 80) {
            vendor_category_create((int)$v['id'], $name);
            $_SESSION['flash'] = 'Category added.';
        }
    } elseif ($action === 'delete') {
        vendor_category_delete((int)$v['id'], (int)($_POST['id'] ?? 0));
        $_SESSION['flash'] = 'Category deleted.';
    }
    redirect('/business/categories.php');
}

$cats = vendor_categories((int)$v['id']);
dashboard_layout_start('categories', 'Categories');
?>

<div style="max-width:640px;">
  <?php if ($cats): ?>
    <div style="display:flex;flex-direction:column;gap:8px;">
      <?php foreach ($cats as $c): ?>
        <div class="card" style="padding:14px 16px;display:flex;align-items:center;gap:12px;">
          <div style="width:40px;height:40px;border-radius:11px;background:var(--accent-light);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
            <?= ico('tag', 17, 'var(--accent)') ?>
          </div>
          <div style="flex:1;min-width:0;">
            <div style="font-size:15px;font-weight:600;"><?= h($c['name']) ?></div>
            <div class="text-muted" style="font-size:12px;"><?= (int)$c['product_count'] ?> product<?= $c['product_count']==1?'':'s' ?></div>
          </div>
          <form method="post" onsubmit="return confirm('Delete this category? Products will remain but become uncategorised.');">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
            <button class="btn btn-danger btn-sm icon-only" style="width:34px;height:34px;border-radius:9px;padding:0;"><?= ico('trash', 14, 'var(--danger)') ?></button>
          </form>
        </div>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="card card-pad-lg text-muted" style="text-align:center;">No categories yet. Add your first category below.</div>
  <?php endif; ?>

  <div class="section-title" style="margin-top:24px;">Add new category</div>
  <form method="post" style="display:flex;gap:10px;">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="add">
    <input type="text" name="name" class="input" placeholder="e.g. Accessories" required maxlength="80" autofocus>
    <button class="btn btn-primary btn-auto" style="width:50px;padding:0;"><?= ico('plus', 18, '#fff') ?></button>
  </form>
</div>

<?php dashboard_layout_end(); ?>
