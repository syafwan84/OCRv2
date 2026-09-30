<?php

/**
 * Create the schema for whichever driver config/config.php selects, then
 * ensure an administrator account exists.
 *
 * Usage:  php bin/migrate.php [--fresh]
 *         --fresh drops every registry table first (destructive).
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("This script must be run from the command line.\n");
}

$config = require __DIR__ . '/../src/bootstrap.php';

use Registry\Database;

$driver = Database::driver();
$fresh  = in_array('--fresh', $argv, true);

$tables = [
    'record_versions', 'audit_log', 'outcomes', 'recurrences', 'anthropometry', 'followups',
    'rehab_assessments', 'adjuvant', 'surgery', 'treatment_plan', 'staging',
    'diagnosis', 'detection', 'patient_risk_factors', 'patients', 'users',
];

if ($fresh) {
    echo "Dropping existing tables...\n";
    if ($driver === 'mysql') {
        Database::run('SET FOREIGN_KEY_CHECKS = 0');
    } else {
        Database::run('PRAGMA foreign_keys = OFF');
    }
    foreach ($tables as $table) {
        Database::run("DROP TABLE IF EXISTS {$table}");
    }
    if ($driver === 'mysql') {
        Database::run('SET FOREIGN_KEY_CHECKS = 1');
    } else {
        Database::run('PRAGMA foreign_keys = ON');
    }
}

$schemaFile = __DIR__ . "/../database/schema.{$driver}.sql";
if (!is_file($schemaFile)) {
    exit("No schema file for driver '{$driver}'.\n");
}

echo "Applying {$driver} schema...\n";

$sql = file_get_contents($schemaFile);

// Strip comments, then run each statement separately: PDO/MySQL will not take
// a multi-statement string through prepare().
$sql = preg_replace('/^--.*$/m', '', $sql);

foreach (array_filter(array_map('trim', explode(';', $sql)), 'strlen') as $statement) {
    try {
        Database::pdo()->exec($statement);
    } catch (PDOException $e) {
        // Re-running the migration is harmless: SQLite reports "already exists"
        // and MySQL reports "Duplicate key name" for an index that is present.
        $message = strtolower($e->getMessage());
        $benign  = str_contains($message, 'already exists')
            || str_contains($message, 'duplicate key name');

        if (!$benign) {
            throw $e;
        }
    }
}

echo "Schema applied.\n";

// CREATE TABLE IF NOT EXISTS leaves existing tables alone, so columns added in
// later releases are applied here, only where missing.
$addedColumns = [
    ['patients',    'deleted_at', $driver === 'mysql' ? 'DATETIME NULL' : 'TEXT'],
    ['patients',    'deleted_by', $driver === 'mysql' ? 'VARCHAR(64) NULL' : 'TEXT'],
    ['recurrences', 'deleted_at', $driver === 'mysql' ? 'DATETIME NULL' : 'TEXT'],
    ['recurrences', 'deleted_by', $driver === 'mysql' ? 'VARCHAR(64) NULL' : 'TEXT'],
    ['audit_log',   'changes',    $driver === 'mysql' ? 'MEDIUMTEXT NULL' : 'TEXT'],
];

foreach ($addedColumns as [$table, $column, $type]) {
    if (!in_array($column, Database::columns($table), true)) {
        Database::run("ALTER TABLE {$table} ADD COLUMN {$column} {$type}");
        echo "Added column {$table}.{$column}.\n";
    }
}

$adminCount = (int) Database::value("SELECT COUNT(*) FROM users WHERE role = 'admin'");

if ($adminCount === 0) {
    $username = getenv('REGISTRY_ADMIN_USER') ?: 'admin';
    $password = getenv('REGISTRY_ADMIN_PASS') ?: bin2hex(random_bytes(6));

    Database::insert('users', [
        'username'      => $username,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'full_name'     => 'Registry Administrator',
        'role'          => 'admin',
        'created_at'    => date('Y-m-d H:i:s'),
    ]);

    echo "\n";
    echo "======================================================\n";
    echo " Administrator account created\n";
    echo "   username: {$username}\n";
    echo "   password: {$password}\n";
    echo " Change this password after your first login.\n";
    echo "======================================================\n";
} else {
    echo "Administrator account already present — no user created.\n";
}

echo "\nMigration complete (driver: {$driver}).\n";
