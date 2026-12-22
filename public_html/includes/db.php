<?php
// ─── Ecatalogue — DB & Bootstrap ────────────────────────────────
declare(strict_types=1);

if (!defined('EC_BOOTED')) {
    define('EC_BOOTED', true);

    // EC_CONFIG lets tests and CLI scripts point at another config file.
    $CFG = require (getenv('EC_CONFIG') ?: __DIR__ . '/config.php');

    // Errors
    if (!empty($CFG['debug'])) {
        error_reporting(E_ALL);
        ini_set('display_errors', '1');
    } else {
        ini_set('display_errors', '0');
    }

    date_default_timezone_set('Asia/Kolkata');

    // Session – cookie scoped to apex so subdomain can share login when needed.
    if (session_status() === PHP_SESSION_NONE) {
        // Keep sellers signed in while they work. The host's shared session
        // folder is purged after ~24 minutes, which used to throw away
        // half-finished product forms, so sessions live in our own folder
        // outside the web root when that is writable.
        $life = 14 * 86400;
        $dir  = $CFG['session_dir'] ?? dirname(__DIR__, 2) . '/storage/sessions';
        if (PHP_SAPI !== 'cli' && (is_dir($dir) || @mkdir($dir, 0700, true)) && is_writable($dir)) {
            session_save_path($dir);
            ini_set('session.gc_maxlifetime', (string)$life);
            ini_set('session.gc_probability', '1');
            ini_set('session.gc_divisor', '500');
        }
        ini_set('session.use_strict_mode', '1');
        session_name($CFG['session_name']);
        session_set_cookie_params([
            'lifetime' => $life,
            'path'     => '/',
            'domain'   => '.' . $CFG['apex_domain'],
            'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    // Lazy-init PDO
    function db(): PDO {
        static $pdo = null;
        if ($pdo !== null) return $pdo;
        global $CFG;
        $d = $CFG['db'];
        $dsn = "mysql:host={$d['host']};dbname={$d['name']};charset={$d['charset']}";
        $pdo = new PDO($dsn, $d['user'], $d['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec("SET time_zone = '+05:30'"); // match date_default_timezone_set above
        return $pdo;
    }

    function cfg(?string $key = null) {
        global $CFG;
        return $key === null ? $CFG : ($CFG[$key] ?? null);
    }
}
