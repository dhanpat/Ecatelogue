<?php
// ─── Ecatalogue — Tenant isolation guard ────────────────────────
// Fails (exit 1) if any PHP file outside the allow-list contains a
// raw SQL statement against the tenant data tables.
//
// Run from repo root:  php tools/check-tenant-isolation.php
//
// Why: a single missed `AND vendor_id = ?` leaks one vendor's data to
// another. Centralising tenant queries in repo.php means the guarantee
// only has to hold in one place. This script enforces that constraint.
declare(strict_types=1);

// Tables that are *strictly* tenant-owned. Raw SQL on these belongs only
// in the allow-listed files.
$TENANT_TABLES = ['products', 'categories', 'product_images', 'product_variants',
                  'orders', 'order_items', 'coupons', 'store_views'];

// Files allowed to contain raw SQL on tenant tables.
// Paths are relative to repo root, forward-slash, lower-cased for matching.
$ALLOWLIST = [
    'public_html/includes/repo.php',
    'sql/migrations/',          // any migration file
    'public_html/migrate.php',  // bookkeeping table only, but allowed
];

$root = realpath(__DIR__ . '/..');
if (!$root) { fwrite(STDERR, "Can't resolve repo root.\n"); exit(2); }

$violations = [];
$files = iterate_php_files($root);

$tablePattern = implode('|', array_map('preg_quote', $TENANT_TABLES));
// SQL keyword followed by one of the tenant tables. Matched only inside
// PHP string literals (we tokenize to avoid false positives in HTML/text).
$re = '~\b(?:FROM|JOIN|INTO|UPDATE)\s+`?(' . $tablePattern . ')`?\b~i';

foreach ($files as $rel => $abs) {
    if (is_allowlisted($rel, $ALLOWLIST)) continue;

    $src = (string)file_get_contents($abs);
    foreach (extract_string_literals($src) as [$value, $line]) {
        if (preg_match($re, $value, $m)) {
            $violations[] = sprintf("%s:%d  → raw query on `%s`\n    %s",
                $rel, $line, $m[1], trim_one_line($value));
        }
    }
}

if ($violations) {
    fwrite(STDERR, "Tenant isolation guard FAILED — " . count($violations) . " violation(s):\n\n");
    foreach ($violations as $v) fwrite(STDERR, "  " . $v . "\n\n");
    fwrite(STDERR,
        "Move every tenant-table query into includes/repo.php and call the helper.\n" .
        "If a new file genuinely needs to live outside repo.php (rare), add it to\n" .
        "the ALLOWLIST in tools/check-tenant-isolation.php with a comment explaining why.\n"
    );
    exit(1);
}

echo "Tenant isolation guard OK — scanned " . count($files) . " PHP files, no violations.\n";
exit(0);

// ────────────────────────────────────────────────────────────────
function iterate_php_files(string $root): array {
    $out = [];
    $rii = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($rii as $f) {
        if (!$f->isFile()) continue;
        if (strtolower($f->getExtension()) !== 'php') continue;
        $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
        // Skip anything in vendor/ or .git/ or tools/ itself
        if (preg_match('~^(vendor|\.git|tools)/~i', $rel)) continue;
        $out[$rel] = $f->getPathname();
    }
    ksort($out);
    return $out;
}

function is_allowlisted(string $rel, array $allow): bool {
    $rel = strtolower($rel);
    foreach ($allow as $a) {
        $a = strtolower($a);
        if (str_ends_with($a, '/') ? str_starts_with($rel, $a) : $rel === $a) return true;
    }
    return false;
}

// Returns [[stringValue, lineNumber], ...] for every PHP string literal
// in $src. Skips HTML, comments, identifiers — only the contents of '...'
// and "..." (and concatenated heredocs) are returned.
function extract_string_literals(string $src): array {
    $out = [];
    $tokens = @token_get_all($src);
    foreach ($tokens as $t) {
        if (!is_array($t)) continue;
        [$id, $text, $line] = $t;
        if ($id === T_CONSTANT_ENCAPSED_STRING || $id === T_ENCAPSED_AND_WHITESPACE) {
            // Strip surrounding quotes from CONSTANT strings
            if ($id === T_CONSTANT_ENCAPSED_STRING && strlen($text) >= 2) {
                $text = substr($text, 1, -1);
            }
            $out[] = [$text, $line];
        }
    }
    return $out;
}

function trim_one_line(string $s): string {
    $s = preg_replace('~\s+~', ' ', $s) ?? $s;
    return strlen($s) > 120 ? substr($s, 0, 117) . '...' : trim($s);
}
