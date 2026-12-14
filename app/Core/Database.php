<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;

final class Database
{
    /** Shared hosts throttle MySQL connections; retry brief transient failures. */
    private const CONNECT_ATTEMPTS = 3;
    private const CONNECT_BACKOFF_US = 250000;

    private static ?PDO $pdo = null;
    private static ?array $override = null;
    private static string $driver = '';

    public static function configure(array $config): void
    {
        self::$override = $config;
        self::$pdo = null;
        self::$driver = '';
    }

    public static function reset(): void
    {
        self::$pdo = null;
        self::$driver = '';
    }

    public static function connection(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }
        $cfg = self::$override ?? (array) Config::get('db', []);
        $driver = strtolower((string) ($cfg['driver'] ?? 'mysql'));
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        if ($driver === 'sqlite') {
            $path = (string) ($cfg['sqlite_path'] ?? (STORAGE_PATH . '/database.sqlite'));
            if (!is_dir(dirname($path))) {
                @mkdir(dirname($path), 0775, true);
            }
            $pdo = new PDO('sqlite:' . $path, null, null, $options);
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA busy_timeout = 5000');
        } else {
            $host = (string) ($cfg['host'] ?? '127.0.0.1');
            $port = (int) ($cfg['port'] ?? 3306);
            $database = (string) ($cfg['database'] ?? '');
            $charset = (string) ($cfg['charset'] ?? 'utf8mb4');
            $dsn = "mysql:host={$host};port={$port};dbname={$database};charset={$charset}";
            $pdo = self::connect($dsn, (string) ($cfg['username'] ?? ''), (string) ($cfg['password'] ?? ''), $options);
            $pdo->exec("SET time_zone = '+00:00'");
        }
        self::$pdo = $pdo;
        self::$driver = $driver;
        return self::$pdo;
    }

    private static function connect(string $dsn, string $username, string $password, array $options): PDO
    {
        $attempt = 1;
        while (true) {
            try {
                return new PDO($dsn, $username, $password, $options);
            } catch (PDOException $e) {
                if ($attempt >= self::CONNECT_ATTEMPTS || !self::isTransientConnectionError($e)) {
                    throw $e;
                }
                // 250ms, then 500ms: short enough for a web request, long enough
                // to clear the shared host's per-second connection cap.
                usleep(self::CONNECT_BACKOFF_US * $attempt);
                $attempt++;
            }
        }
    }

    private static function isTransientConnectionError(PDOException $e): bool
    {
        $driverCode = (int) ($e->errorInfo[1] ?? 0);
        if (in_array($driverCode, [2002, 2006, 2013], true)) {
            return true;
        }
        $message = strtolower($e->getMessage());
        return str_contains($message, 'operation not permitted')
            || str_contains($message, 'too many connections')
            || str_contains($message, 'server has gone away');
    }

    public static function driver(): string
    {
        if (self::$driver === '') {
            self::connection();
        }
        return self::$driver;
    }

    public static function select(string $sql, array $params = []): array
    {
        $stmt = self::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function first(string $sql, array $params = []): ?array
    {
        $stmt = self::connection()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function value(string $sql, array $params = [], mixed $default = null): mixed
    {
        $stmt = self::connection()->prepare($sql);
        $stmt->execute($params);
        $value = $stmt->fetchColumn();
        return $value === false ? $default : $value;
    }

    public static function execute(string $sql, array $params = []): int
    {
        $stmt = self::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    public static function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $sql = 'INSERT INTO ' . self::quote($table) . ' (' . implode(', ', array_map([self::class, 'quote'], $cols)) . ')'
            . ' VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')';
        $stmt = self::connection()->prepare($sql);
        $stmt->execute(array_values($data));
        return (int) self::connection()->lastInsertId();
    }

    public static function update(string $table, array $data, string $where, array $params = []): int
    {
        if ($data === []) {
            return 0;
        }
        $sets = [];
        foreach (array_keys($data) as $col) {
            $sets[] = self::quote($col) . ' = ?';
        }
        $sql = 'UPDATE ' . self::quote($table) . ' SET ' . implode(', ', $sets) . ' WHERE ' . $where;
        $stmt = self::connection()->prepare($sql);
        $stmt->execute([...array_values($data), ...array_values($params)]);
        return $stmt->rowCount();
    }

    public static function delete(string $table, string $where, array $params = []): int
    {
        return self::execute('DELETE FROM ' . self::quote($table) . ' WHERE ' . $where, $params);
    }

    public static function count(string $table, string $where = '1=1', array $params = []): int
    {
        return (int) self::value('SELECT COUNT(*) FROM ' . self::quote($table) . ' WHERE ' . $where, $params, 0);
    }

    /** Insert, or update when a unique constraint already exists. */
    public static function upsert(string $table, array $data, array $uniqueBy): void
    {
        try {
            self::insert($table, $data);
            return;
        } catch (PDOException $e) {
            if (!self::isUniqueViolation($e)) {
                throw $e;
            }
        }
        $where = [];
        $params = [];
        foreach ($uniqueBy as $col) {
            $where[] = self::quote($col) . ' = ?';
            $params[] = $data[$col] ?? null;
        }
        $update = array_diff_key($data, array_flip($uniqueBy));
        self::update($table, $update, implode(' AND ', $where), $params);
    }

    public static function isUniqueViolation(PDOException $e): bool
    {
        $sqlState = $e->getCode();
        $message = strtolower($e->getMessage());
        return $sqlState === '23000'
            || str_contains($message, 'unique constraint')
            || str_contains($message, 'duplicate entry');
    }

    public static function transaction(callable $callback): mixed
    {
        $pdo = self::connection();
        if ($pdo->inTransaction()) {
            return $callback($pdo);
        }
        $pdo->beginTransaction();
        try {
            $result = $callback($pdo);
            $pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function quote(string $identifier): string
    {
        return '`' . str_replace('`', '``', $identifier) . '`';
    }

    public static function tableExists(string $table): bool
    {
        try {
            if (self::driver() === 'sqlite') {
                return (bool) self::value("SELECT name FROM sqlite_master WHERE type='table' AND name = ?", [$table]);
            }
            return (bool) self::value('SHOW TABLES LIKE ?', [$table]);
        } catch (\Throwable) {
            return false;
        }
    }
}
