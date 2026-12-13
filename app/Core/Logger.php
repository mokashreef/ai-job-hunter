<?php
declare(strict_types=1);

namespace App\Core;

final class Logger
{
    private static string $dir = '';
    private const REDACT = ['password', 'pass', 'secret', 'token', 'api_key', 'apikey', 'authorization', 'cookie', 'credit'];

    public static function boot(): void
    {
        self::$dir = STORAGE_PATH . '/logs';
        if (!is_dir(self::$dir)) {
            @mkdir(self::$dir, 0775, true);
        }
    }

    public static function info(string $message, array $context = []): void
    {
        self::write('info', $message, $context);
    }

    public static function warning(string $message, array $context = []): void
    {
        self::write('warning', $message, $context);
    }

    public static function error(string $message, array $context = []): void
    {
        self::write('error', $message, $context);
    }

    public static function security(string $message, array $context = []): void
    {
        self::write('security', $message, $context);
    }

    private static function write(string $level, string $message, array $context): void
    {
        if (self::$dir === '') {
            self::boot();
        }
        $line = json_encode([
            'ts'      => gmdate('c'),
            'level'   => $level,
            'message' => self::redactString($message),
            'context' => self::redact($context),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        $file = self::$dir . '/app-' . gmdate('Y-m-d') . '.log';
        @file_put_contents($file, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
    }

    private static function redact(array $context): array
    {
        $out = [];
        foreach ($context as $key => $value) {
            $lower = strtolower((string) $key);
            $hit = false;
            foreach (self::REDACT as $needle) {
                if (str_contains($lower, $needle)) {
                    $hit = true;
                    break;
                }
            }
            if ($hit) {
                $out[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $out[$key] = self::redact($value);
            } elseif (is_string($value)) {
                $out[$key] = self::redactString($value);
            } else {
                $out[$key] = $value;
            }
        }
        return $out;
    }

    private static function redactString(string $value): string
    {
        // Redact bearer tokens and key=value style secrets in free text.
        $value = preg_replace('/(bearer\s+)[A-Za-z0-9\-_\.=]+/i', '$1[redacted]', $value) ?? $value;
        $value = preg_replace('/(api[_-]?key\s*[=:]\s*)[^\s,;]+/i', '$1[redacted]', $value) ?? $value;
        return mb_substr($value, 0, 4000);
    }
}
