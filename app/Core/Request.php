<?php
declare(strict_types=1);

namespace App\Core;

final class Request
{
    private string $method;
    private string $path;
    private array $input;

    public function __construct(?string $method = null, ?string $path = null, ?array $input = null)
    {
        $rawMethod = strtoupper($method ?? ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $spoof = $_POST['_method'] ?? null;
        if ($rawMethod === 'POST' && is_string($spoof) && in_array(strtoupper($spoof), ['PUT', 'PATCH', 'DELETE'], true)) {
            $rawMethod = strtoupper($spoof);
        }
        $this->method = $rawMethod;
        $this->path = $path ?? self::resolvePath();
        $this->input = $input ?? array_merge($_GET, $_POST);
    }

    public static function capture(): self
    {
        return new self();
    }

    public static function resolvePath(): string
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $basePath = '';
        $configured = (string) Config::get('app.url', '');
        if ($configured !== '') {
            $basePath = rtrim((string) parse_url($configured, PHP_URL_PATH), '/');
        }
        if ($basePath !== '' && str_starts_with($path, $basePath)) {
            $path = substr($path, strlen($basePath));
        }
        $path = '/' . ltrim($path, '/');
        $path = '/' . trim($path, '/');
        return $path === '/' ? '/' : rtrim($path, '/');
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    public function input(string $key, mixed $default = null): mixed
    {
        $value = $this->input[$key] ?? $default;
        if (is_string($value)) {
            return trim($value);
        }
        return $value;
    }

    public function raw(string $key, mixed $default = null): mixed
    {
        return $this->input[$key] ?? $default;
    }

    public function all(): array
    {
        return $this->input;
    }

    public function boolean(string $key): bool
    {
        $v = $this->input($key);
        return in_array($v, ['1', 1, true, 'true', 'on', 'yes'], true);
    }

    public function array(string $key): array
    {
        $v = $this->input[$key] ?? [];
        return is_array($v) ? $v : [];
    }

    public function int(string $key, int $default = 0): int
    {
        $v = $this->input($key);
        return is_numeric($v) ? (int) $v : $default;
    }

    public function file(string $key): ?array
    {
        $file = $_FILES[$key] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        return $file;
    }

    public function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return isset($_SERVER[$key]) ? (string) $_SERVER[$key] : null;
    }

    public function ip(): string
    {
        $candidates = [$_SERVER['REMOTE_ADDR'] ?? ''];
        // Only trust proxy headers when explicitly enabled (avoid spoofing).
        if (Config::get('app.trust_proxy') === true) {
            array_unshift($candidates, $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        }
        foreach ($candidates as $candidate) {
            $candidate = trim(explode(',', (string) $candidate)[0]);
            if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                return $candidate;
            }
        }
        return '0.0.0.0';
    }

    public function userAgent(): string
    {
        return mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    }

    public function expectsJson(): bool
    {
        return wants_json();
    }

    public function isSecure(): bool
    {
        return is_https();
    }
}
