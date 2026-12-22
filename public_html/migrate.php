<?php
// ─── Ecatalogue — Migration runner ──────────────────────────────
// Applies any sql/migrations/*.sql files not yet recorded in
// the schema_migrations table. Idempotent: re-running is a no-op.
//
// CLI:  php public_html/migrate.php
// Web:  https://yourdomain/migrate.php?token=<cfg('migration_token')>
declare(strict_types=1);

require __DIR__ . '/includes/db.php';

$is_cli = (PHP_SAPI === 'cli');

// ── Access gate ────────────────────────────────────────────────
if (!$is_cli) {
    header('Content-Type: text/plain; charset=utf-8');
    $token = (string)cfg('migration_token');
    $given = (string)($_GET['token'] ?? '');
    if ($token === '' || $given === '' || !hash_equals($token, $given)) {
        http_response_code(403);
        echo "Forbidden.\n\nWeb access is gated by cfg('migration_token').\n";
        echo "Set it to a long random string in includes/config.php, then call this with ?token=...\n";
        echo "Or run from CLI:  php public_html/migrate.php\n";
        exit;
    }
}

// ── Locate migration files ─────────────────────────────────────
$dir = realpath(__DIR__ . '/../sql/migrations');
if (!$dir || !is_dir($dir)) {
    out("ERROR: migrations directory not found at sql/migrations/", $is_cli);
    exit(1);
}

$files = glob($dir . '/*.sql') ?: [];
sort($files, SORT_STRING);
if (!$files) {
    out("No migration files found in sql/migrations/. Nothing to do.", $is_cli);
    exit(0);
}

// ── Bootstrap schema_migrations bookkeeping table ──────────────
db()->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
    filename   VARCHAR(255) NOT NULL,
    applied_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (filename)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$applied = db()->query("SELECT filename FROM schema_migrations")->fetchAll(PDO::FETCH_COLUMN) ?: [];
$applied = array_flip($applied);

$ran = 0; $skipped = 0;
foreach ($files as $path) {
    $name = basename($path);
    if (isset($applied[$name])) { $skipped++; continue; }

    $sql = (string)file_get_contents($path);
    $stmts = split_sql($sql);

    out("→ applying {$name}  (" . count($stmts) . " statement" . (count($stmts)===1?'':'s') . ")", $is_cli);

    // Note: MySQL DDL (CREATE/ALTER/DROP) implicitly commits, so we can't wrap
    // the file in a transaction. Each migration must be self-idempotent
    // (use IF NOT EXISTS / IF EXISTS) so that re-running after a partial
    // failure is safe.
    try {
        foreach ($stmts as $stmt) {
            db()->exec($stmt);
        }
        $rec = db()->prepare('INSERT INTO schema_migrations (filename) VALUES (?)');
        $rec->execute([$name]);
        $ran++;
        out("  ✓ {$name} applied", $is_cli);
    } catch (Throwable $e) {
        out("  ✗ {$name} FAILED: " . $e->getMessage(), $is_cli);
        out("  (halting — fix the migration and re-run; partial DDL may have committed)", $is_cli);
        exit(1);
    }
}

out("", $is_cli);
out("Done. Applied: {$ran}   Already up to date: {$skipped}", $is_cli);

// ── Helpers ────────────────────────────────────────────────────
function split_sql(string $sql): array {
    // Strip /* ... */ block comments
    $sql = (string)preg_replace('~/\*.*?\*/~s', '', $sql);
    // Strip -- and # line comments (whole-line)
    $sql = (string)preg_replace('~^\s*(--|#).*$~m', '', $sql);
    // Split on `;` followed by line break or EOF
    $parts = preg_split('~;\s*(?:\r\n|\n|$)~', $sql) ?: [];
    $out = [];
    foreach ($parts as $p) {
        $p = trim($p);
        if ($p !== '') $out[] = $p;
    }
    return $out;
}

function out(string $msg, bool $cli): void {
    echo $msg . ($cli ? "\n" : "\n");
}
