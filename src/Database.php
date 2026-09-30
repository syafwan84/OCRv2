<?php

namespace Registry;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Thin PDO wrapper that works against either MySQL or SQLite.
 *
 * Nothing outside this class should care which driver is active; queries in the
 * repositories stick to portable SQL and any date arithmetic happens in PHP.
 */
final class Database
{
    private static ?PDO $pdo = null;
    private static string $driver = '';

    public static function connect(array $config): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $driver = $config['db']['driver'];
        self::$driver = $driver;

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            if ($driver === 'sqlite') {
                $path = $config['db']['sqlite']['path'];
                $dir  = dirname($path);
                if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
                    throw new RuntimeException("Cannot create database directory: {$dir}");
                }
                self::$pdo = new PDO('sqlite:' . $path, null, null, $options);
                self::$pdo->exec('PRAGMA foreign_keys = ON');
                self::$pdo->exec('PRAGMA journal_mode = WAL');
            } elseif ($driver === 'mysql') {
                $c   = $config['db']['mysql'];
                $dsn = sprintf(
                    'mysql:host=%s;port=%s;dbname=%s;charset=%s',
                    $c['host'],
                    $c['port'],
                    $c['database'],
                    $c['charset']
                );
                self::$pdo = new PDO($dsn, $c['username'], $c['password'], $options);
            } else {
                throw new RuntimeException("Unsupported database driver: {$driver}");
            }
        } catch (PDOException $e) {
            throw new RuntimeException(
                'Database connection failed (' . $driver . '): ' . $e->getMessage(),
                0,
                $e
            );
        }

        return self::$pdo;
    }

    public static function pdo(): PDO
    {
        if (!self::$pdo instanceof PDO) {
            throw new RuntimeException('Database::connect() has not been called yet.');
        }

        return self::$pdo;
    }

    public static function driver(): string
    {
        return self::$driver;
    }

    /** @return array<int, array<string, mixed>> */
    public static function all(string $sql, array $params = []): array
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public static function one(string $sql, array $params = []): ?array
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public static function value(string $sql, array $params = []): mixed
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        $value = $stmt->fetchColumn();

        return $value === false ? null : $value;
    }

    public static function run(string $sql, array $params = []): int
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);

        return $stmt->rowCount();
    }

    /**
     * Insert an associative array of column => value and return the new id.
     */
    public static function insert(string $table, array $data): int
    {
        $columns      = array_keys($data);
        $placeholders = array_map(static fn (string $c): string => ':' . $c, $columns);

        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $table,
            implode(', ', $columns),
            implode(', ', $placeholders)
        );

        self::run($sql, $data);

        return (int) self::pdo()->lastInsertId();
    }

    /**
     * Update a row by primary key and return the number of affected rows.
     */
    public static function update(string $table, array $data, string $keyColumn, mixed $keyValue): int
    {
        $assignments = array_map(
            static fn (string $c): string => "{$c} = :{$c}",
            array_keys($data)
        );

        $sql = sprintf(
            'UPDATE %s SET %s WHERE %s = :__key',
            $table,
            implode(', ', $assignments),
            $keyColumn
        );

        return self::run($sql, $data + ['__key' => $keyValue]);
    }

    /**
     * Insert a phase record, or update it when one already exists for the patient.
     * Phase tables are one-to-one with patients, keyed by patient_id.
     */
    public static function upsertPhase(string $table, int $patientId, array $data): void
    {
        $exists = self::value("SELECT id FROM {$table} WHERE patient_id = ?", [$patientId]);

        if ($exists === null) {
            self::insert($table, $data + ['patient_id' => $patientId]);
        } else {
            self::update($table, $data, 'patient_id', $patientId);
        }
    }

    /** Column names of a table, in order. */
    public static function columns(string $table): array
    {
        if (!preg_match('/^[a-z_]+$/', $table)) {
            throw new \InvalidArgumentException("Invalid table name: {$table}");
        }

        if (self::$driver === 'mysql') {
            return array_column(self::all("SHOW COLUMNS FROM {$table}"), 'Field');
        }

        return array_column(self::all("PRAGMA table_info({$table})"), 'name');
    }

    /**
     * Run $work atomically. Nested calls join the outer transaction rather than
     * starting a second one (PDO does not support nesting).
     */
    public static function transaction(callable $work): mixed
    {
        $pdo = self::pdo();

        if ($pdo->inTransaction()) {
            return $work($pdo);
        }

        $pdo->beginTransaction();

        try {
            $result = $work($pdo);
            $pdo->commit();

            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
