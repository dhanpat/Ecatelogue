<?php
// ─── Ecatalogue — DB & Bootstrap ────────────────────────────────
declare(strict_types=1);

if (!defined('EC_BOOTED')) {
    define('EC_BOOTED', true);

    $CFG = require __DIR__ . '/config.php';

    // Errors
    if (!empty($CFG['debug'])) {
        error_reporting(E_ALL);
        ini_set('display_errors', '1');
    } else {
        ini_set('display_errors', '0');
    }

    // Session – cookie scoped to apex so subdomain can share login when needed.
    if (session_status() === PHP_SESSION_NONE) {
        session_name($CFG['session_name']);
        session_set_cookie_params([
            'lifetime' => 0,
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
        return $pdo;
    }

    function cfg(string $key = null) {
        global $CFG;
        return $key === null ? $CFG : ($CFG[$key] ?? null);
    }
}
