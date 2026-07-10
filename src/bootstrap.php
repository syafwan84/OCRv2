<?php

/**
 * Shared start-up: autoloading, configuration, database, session.
 * Included by the web front controller and by the CLI scripts in bin/.
 */

declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'Registry\\')) {
        return;
    }

    $relative = str_replace('\\', '/', substr($class, strlen('Registry\\')));
    $file     = __DIR__ . '/' . $relative . '.php';

    if (is_file($file)) {
        require $file;
    }
});

$config = require __DIR__ . '/../config/config.php';

date_default_timezone_set($config['app']['timezone']);

if ($config['app']['debug']) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
}

Registry\Database::connect($config);

return $config;
