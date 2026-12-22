<?php
// /guides and /guides/<slug>  (see .htaccess)
require __DIR__ . '/includes/site.php';
if (!is_main_domain()) { redirect(apex_url() . '/guides'); }

$guides = require __DIR__ . '/includes/guides.php';
$slug   = (string)($_GET['g'] ?? '');

if ($slug === '') {
    site_head('Guides for small shops that sell online · ecatalogue', 'Short, practical guides on product photos, descriptions, UPI payments, delivery charges, first orders and the rules for selling online in India.', '/guides');
    echo '<main class="wrap gl"><h1>Guides for the person who does everything</h1><p class="lead">Photos, packing, payments and paperwork. Each one takes about five minutes and ends with something you can do today.</p>';
    guide_list($guides);
    echo '</main>';
    site_foot(); exit;
}
if (!isset($guides[$slug])) {
    http_response_code(404);
    site_head('Page not found · ecatalogue', 'This page does not exist.', '/guides', false);
    echo '<main class="wrap gl"><h1>We could not find that guide</h1><p class="lead">It may have moved. <a href="/guides">See all guides</a></p></main>';
    site_foot(); exit;
}
[$title, $sum, $min, $date, $body] = $guides[$slug];
site_head($title . ' · ecatalogue', $sum, '/guides/' . $slug);
$ld = ['@context' => 'https://schema.org', '@type' => 'Article', 'headline' => $title, 'description' => $sum, 'dateModified' => $date, 'author' => ['@type' => 'Organization', 'name' => 'ecatalogue'], 'mainEntityOfPage' => apex_url() . '/guides/' . $slug];
?>
<script type="application/ld+json"><?= json_encode($ld, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?></script>
<main class="wrap">
  <article class="guide">
    <p class="back"><a href="/guides">All guides</a></p>
    <h1><?= h($title) ?></h1>
    <p class="lead"><?= h($sum) ?></p>
    <p class="meta"><?= $min ?> minute read, updated <?= date('j F Y', strtotime($date)) ?></p>
    <?= $body ?>
  </article>
  <section class="more"><h2>Read next</h2><?php
    $keys = array_keys($guides); $i = array_search($slug, $keys, true); $next = [];
    foreach ([1, 2, 3] as $n) { $k = $keys[($i + $n) % count($keys)]; $next[$k] = $guides[$k]; }
    guide_list($next); ?></section>
</main>
<?php site_foot();
