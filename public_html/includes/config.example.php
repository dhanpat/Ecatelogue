<?php
// ─── Ecatalogue — Application Configuration ─────────────────────
// Copy this file to config.php and edit the values. config.php is git-ignored.

return [
    // Apex domain — everything left of it is treated as a vendor subdomain.
    'apex_domain'   => 'ecatelogue.in',   // use ecatelogue.test for local Laragon dev

    // MySQL connection (Laragon defaults: root / no password on 127.0.0.1).
    'db' => [
        'host'    => 'localhost',
        'name'    => 'your_db_name',
        'user'    => 'your_db_user',
        'pass'    => 'YOUR_STRONG_PASSWORD',
        'charset' => 'utf8mb4',
    ],

    // Uploads – keep relative to /public_html
    'upload_dir'    => __DIR__ . '/../uploads',
    'upload_url'    => '/uploads',
    'max_upload_mb' => 15,

    // Session name (keeps it scoped so cookies don't collide across subdomains).
    'session_name'  => 'ecatalogue_sid',

    // Turn on for local dev; turn off for production.
    'debug'         => false,

    // Migration runner gate. Set to a long random string before running
    // /migrate.php?token=... over the web. Leave empty to disable web access
    // (CLI invocation `php public_html/migrate.php` always works regardless).
    'migration_token' => '',
];
