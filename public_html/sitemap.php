<?php
require __DIR__ . '/includes/helpers.php';
header('Content-Type: application/xml; charset=utf-8');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
$paths = ['/' => null, '/guides' => null];
foreach (require __DIR__ . '/includes/guides.php' as $k => $g) $paths['/guides/' . $k] = $g[3];
foreach ($paths as $p => $d) echo '<url><loc>' . h(apex_url() . $p) . '</loc>' . ($d ? "<lastmod>$d</lastmod>" : '') . '</url>';
echo '</urlset>';
