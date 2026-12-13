<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Runs the shipped MySQL schema on MySQL/MariaDB or converts it to a SQLite
 * compatible dialect for local evaluation and the automated test suite.
 */
final class Schema
{
    public static function path(): string
    {
        return BASE_PATH . '/database/schema.mysql.sql';
    }

    public static function seedPath(): string
    {
        return BASE_PATH . '/database/seed.sql';
    }

    public static function run(\PDO $pdo, string $driver): array
    {
        $schema = (string) file_get_contents(self::path());
        $seed = (string) file_get_contents(self::seedPath());
        $count = 0;
        foreach (self::splitStatements($schema) as $statement) {
            $pdo->exec($statement);
            $count++;
        }
        return ['tables' => $count];
    }

    public static function seed(\PDO $pdo): int
    {
        $seed = (string) file_get_contents(self::seedPath());
        $count = 0;
        foreach (self::splitStatements($seed) as $statement) {
            $pdo->exec($statement);
            $count++;
        }
        return $count;
    }

    /** @return string[] */
    public static function splitStatements(string $sql): array
    {
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        $parts = preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [];
        $out = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part !== '') {
                $out[] = $part;
            }
        }
        return $out;
    }

    public static function toSqlite(string $sql): string
    {
        // Primary key + autoincrement has a special form in SQLite.
        $sql = preg_replace('/`?id`?\s+INT\s+UNSIGNED\s+NOT\s+NULL\s+AUTO_INCREMENT\s+PRIMARY\s+KEY/i', 'id INTEGER PRIMARY KEY AUTOINCREMENT', $sql) ?? $sql;
        // ENUM becomes a text column with a CHECK-free definition (validation lives in PHP).
        $sql = preg_replace('/\bENUM\s*\([^)]*\)/i', 'TEXT', $sql) ?? $sql;
        $sql = preg_replace('/\bTINYINT\s*\(\s*1\s*\)/i', 'INTEGER', $sql) ?? $sql;
        $sql = preg_replace('/\b(TINYINT|SMALLINT|MEDIUMINT|BIGINT|INT)\s+UNSIGNED/i', 'INTEGER', $sql) ?? $sql;
        $sql = preg_replace('/\bTINYINT\b/i', 'INTEGER', $sql) ?? $sql;
        $sql = preg_replace('/\bINT\b/i', 'INTEGER', $sql) ?? $sql;
        $sql = preg_replace('/\b(?:VAR)?CHAR\s*\(\s*\d+\s*\)/i', 'TEXT', $sql) ?? $sql;
        $sql = preg_replace('/\b(?:LONG|MEDIUM|TINY)?TEXT\b/i', 'TEXT', $sql) ?? $sql;
        $sql = preg_replace('/\bJSON\b/i', 'TEXT', $sql) ?? $sql;
        $sql = preg_replace('/\bDATETIME\b/i', 'TEXT', $sql) ?? $sql;
        $sql = preg_replace('/\bDATE\b/i', 'TEXT', $sql) ?? $sql;
        $sql = preg_replace('/\bDECIMAL\s*\(\s*\d+\s*,\s*\d+\s*\)/i', 'REAL', $sql) ?? $sql;
        $sql = preg_replace('/\bDOUBLE\b/i', 'REAL', $sql) ?? $sql;
        $sql = preg_replace('/\bUNSIGNED\b/i', '', $sql) ?? $sql;
        $sql = preg_replace('/\s+ON\s+UPDATE\s+CURRENT_TIMESTAMP/i', '', $sql) ?? $sql;
        $sql = preg_replace('/\)\s*ENGINE\s*=\s*\w+\s*(?:DEFAULT\s+)?CHARSET\s*=\s*\w+\s*(?:COLLATE\s*=\s*\w+)?/i', ')', $sql) ?? $sql;
        $sql = preg_replace('/\s*ENGINE\s*=\s*\w+/i', '', $sql) ?? $sql;
        return $sql;
    }

    public static function migrateSqlite(\PDO $pdo): int
    {
        $schema = self::toSqlite((string) file_get_contents(self::path()));
        $count = 0;
        $pdo->exec('PRAGMA foreign_keys = OFF');
        foreach (self::splitStatements($schema) as $statement) {
            $statement = trim($statement);
            if ($statement === '') {
                continue;
            }
            $pdo->exec($statement);
            $count++;
        }
        $pdo->exec('PRAGMA foreign_keys = ON');
        return $count;
    }
}
