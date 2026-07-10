<?php
/**
 * Copy to config.local.php and edit. Values here override config/config.php.
 * This file is git-ignored, so production credentials never enter the repo.
 */

return [
    'db' => [
        'driver' => 'mysql',
        'mysql'  => [
            'host'     => '127.0.0.1',
            'port'     => '3306',
            'database' => 'sasmec_registry',
            'username' => 'registry_user',
            'password' => 'change-me',
        ],
    ],
    'app' => [
        'debug' => false,
    ],
    'session' => [
        // Enable once the site is served over HTTPS.
        'secure_cookie' => true,
    ],
];
