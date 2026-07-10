<?php
/**
 * SASMEC @ IIUM Oral Cancer Registry — configuration.
 *
 * Copy to config.local.php to override without touching version control.
 * config.local.php, when present, is merged over these defaults.
 */

$config = [
    // 'sqlite' needs no server. 'mysql' expects the database to already exist.
    'db' => [
        'driver' => getenv('REGISTRY_DB_DRIVER') ?: 'sqlite',

        'sqlite' => [
            'path' => __DIR__ . '/../database/registry.sqlite',
        ],

        'mysql' => [
            'host'     => getenv('REGISTRY_DB_HOST') ?: '127.0.0.1',
            'port'     => getenv('REGISTRY_DB_PORT') ?: '3306',
            'database' => getenv('REGISTRY_DB_NAME') ?: 'sasmec_registry',
            'username' => getenv('REGISTRY_DB_USER') ?: 'root',
            'password' => getenv('REGISTRY_DB_PASS') ?: '',
            'charset'  => 'utf8mb4',
        ],
    ],

    'app' => [
        'name'     => 'SASMEC @ IIUM Oral Cancer Registry',
        'timezone' => 'Asia/Kuala_Lumpur',
        // Show stack traces instead of a generic error page.
        'debug'    => (bool) (getenv('REGISTRY_DEBUG') ?: false),
    ],

    'session' => [
        'name' => 'sasmec_registry',
        // Sessions idle out after this many seconds.
        'lifetime' => 3600 * 8,
        // Set true once the site is served over HTTPS.
        'secure_cookie' => (bool) (getenv('REGISTRY_SECURE_COOKIE') ?: false),
    ],

    'security' => [
        // Failed logins allowed per username before a temporary lockout.
        'max_login_attempts' => 5,
        'lockout_seconds'    => 900,
    ],
];

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    $override = require $local;
    if (is_array($override)) {
        $config = array_replace_recursive($config, $override);
    }
}

return $config;
