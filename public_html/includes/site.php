<?php
// ─── Shared head and foot of the public ecatalogue pages ───────
declare(strict_types=1);
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/icons.php';

function site_head(string $title, string $desc, string $path, bool $index = true): void {
    $url = apex_url() . $path; ?>
<!DOCTYPE html>
<html lang="en-IN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?></title>
<meta name="description" content="<?= h($desc) ?>">
<?php if ($index): ?><link rel="canonical" href="<?= h($url) ?>"><?php else: ?><meta name="robots" content="noindex"><?php endif; ?>
<meta property="og:site_name" content="ecatalogue"><meta property="og:type" content="website">
<meta property="og:title" content="<?= h($title) ?>"><meta property="og:description" content="<?= h($desc) ?>"><meta property="og:url" content="<?= h($url) ?>">
<meta property="og:image" content="<?= h(apex_url() . '/assets/img/home/og.jpg') ?>"><meta name="twitter:card" content="summary_large_image">
<meta name="theme-color" content="#2f3f94">
<link rel="icon" type="image/png" href="<?= asset('/assets/img/favicon.png') ?>">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Anek+Latin:wght@400..800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset('/assets/css/site.css') ?>">
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<header class="nav"><div class="wrap">
  <a href="/" class="logo"><img src="<?= asset('/assets/img/logo-wide.png') ?>" width="164" height="41" alt="ecatalogue home"></a>
  <nav>
    <a href="/#how" class="hide-s">How it works</a>
    <?php if ($s = sample_store_url()): ?><a href="<?= h($s) ?>" class="hide-s">Sample store</a><?php endif; ?>
    <a href="/guides">Guides</a>
    <a href="/login">Log in</a>
    <a href="/register" class="btn small hide-s">Create store</a>
  </nav>
</div></header>
<div id="main"></div>
<?php }

function guide_list(array $guides): void {
    echo '<ul class="guides">';
    foreach ($guides as $slug => [$t, $s, $m]) echo '<li><a href="/guides/' . h($slug) . '"><b>' . h($t) . '</b><span>' . h($s) . '</span><i>' . (int)$m . ' min</i></a></li>';
    echo '</ul>';
}

// Shop-name box that opens the sign-up form with the name filled in.
function name_form(string $id): void { ?>
<form class="claim" action="/register" method="get">
  <label for="<?= $id ?>">Your shop's name</label>
  <div><input id="<?= $id ?>" name="name" maxlength="80" placeholder="Priya Fashion" autocomplete="organization" required><button class="btn">Create my store</button></div>
  <p>Your link: <b data-link><?= h(preg_replace('~:\d+$~', '', cfg('apex_domain'))) ?></b></p>
</form>
<?php }

function site_foot(): void { ?>
<footer class="foot"><div class="wrap">
  <div><b>ecatalogue</b><p>An online shop for people who sell on WhatsApp.<br>Built for small shops in India.</p></div>
  <ul><li><a href="/register">Create a store</a></li><li><a href="/login">Log in</a></li><?php if ($s = sample_store_url()): ?><li><a href="<?= h($s) ?>">Sample store</a></li><?php endif; ?></ul>
  <ul><?php foreach (array_slice(require __DIR__ . '/guides.php', 0, 3) as $k => $g): ?><li><a href="/guides/<?= $k ?>"><?= h($g[0]) ?></a></li><?php endforeach; ?><li><a href="/guides">All guides</a></li></ul>
  <p class="c">© <?= date('Y') ?> ecatalogue</p>
</div></footer>
<script>
{ const apex = <?= json_encode((string)cfg('apex_domain')) ?>;
  for (const f of document.querySelectorAll('.claim')) { const i = f.elements.name, o = f.querySelector('[data-link]');
    const draw = () => { const s = i.value.toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 50); o.textContent = (s || 'priya-fashion') + '.' + apex; }; i.addEventListener('input', draw); draw(); } }
</script>
</body></html>
<?php }
