<?php
declare(strict_types=1);

use App\Core\Config;
use App\Core\Csrf;
use App\Core\Lang;
use App\Core\Session;
use App\Core\View;

if (!function_exists('e')) {
    /** Escape output for HTML context. */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('url')) {
    function url(string $path = ''): string
    {
        // Before installation the configured URL is only a placeholder, so use
        // the current request host to keep installer links and assets working.
        $base = Config::isInstalled() ? rtrim((string) Config::get('app.url', ''), '/') : '';
        if ($base === '') {
            $scheme = is_https() ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $base = $scheme . '://' . $host;
        }
        if ($path === '') {
            return $base;
        }
        return $base . '/' . ltrim($path, '/');
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string
    {
        return url('assets/' . ltrim($path, '/'));
    }
}

if (!function_exists('config')) {
    function config(string $key, mixed $default = null): mixed
    {
        return Config::get($key, $default);
    }
}

if (!function_exists('__')) {
    function __(string $key, array $replace = []): string
    {
        return Lang::get($key, $replace);
    }
}

if (!function_exists('lang')) {
    function lang(): string
    {
        return Lang::locale();
    }
}

if (!function_exists('is_rtl')) {
    function is_rtl(): bool
    {
        return Lang::isRtl();
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return Csrf::token();
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="_token" value="' . e(Csrf::token()) . '">';
    }
}

if (!function_exists('method_field')) {
    function method_field(string $method): string
    {
        return '<input type="hidden" name="_method" value="' . e(strtoupper($method)) . '">';
    }
}

if (!function_exists('old')) {
    function old(string $key, mixed $default = ''): mixed
    {
        $old = Session::get('_old', []);
        return $old[$key] ?? $default;
    }
}

if (!function_exists('flash')) {
    function flash(string $key, ?string $value = null): ?string
    {
        if ($value !== null) {
            Session::flash($key, $value);
            return null;
        }
        return Session::pullFlash($key);
    }
}

if (!function_exists('auth')) {
    function auth(): ?array
    {
        return App\Core\Auth::user();
    }
}

if (!function_exists('is_admin')) {
    function is_admin(): bool
    {
        $u = auth();
        return $u !== null && ($u['role'] ?? '') === 'admin';
    }
}

if (!function_exists('now')) {
    function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }
}

if (!function_exists('format_date')) {
    function format_date(?string $value, bool $withTime = false): string
    {
        if (!$value) {
            return '—';
        }
        try {
            $dt = new DateTimeImmutable($value, new DateTimeZone('UTC'));
            $dt = $dt->setTimezone(new DateTimeZone((string) Config::get('app.timezone', 'UTC')));
        } catch (Throwable) {
            return (string) $value;
        }
        $fmt = $withTime ? 'Y-m-d H:i' : 'Y-m-d';
        if (Lang::locale() === 'ar') {
            $fmt = $withTime ? 'Y/m/d H:i' : 'Y/m/d';
        }
        return $dt->format($fmt);
    }
}

if (!function_exists('time_ago')) {
    function time_ago(?string $value): string
    {
        if (!$value) {
            return '—';
        }
        $ts = strtotime($value . ' UTC');
        if ($ts === false) {
            return '—';
        }
        $diff = time() - $ts;
        if ($diff < 60) {
            return __('time.just_now');
        }
        $units = [
            31536000 => 'time.years',
            2592000 => 'time.months',
            604800 => 'time.weeks',
            86400 => 'time.days',
            3600 => 'time.hours',
            60 => 'time.minutes',
        ];
        foreach ($units as $seconds => $key) {
            if ($diff >= $seconds) {
                $n = (int) floor($diff / $seconds);
                return __('time.ago', ['count' => (string) $n, 'unit' => __($key)]);
            }
        }
        return __('time.just_now');
    }
}

if (!function_exists('truncate')) {
    function truncate(?string $text, int $length = 140): string
    {
        $text = trim((string) preg_replace('/\s+/', ' ', strip_tags((string) $text)));
        if (mb_strlen($text) <= $length) {
            return $text;
        }
        return mb_substr($text, 0, $length - 1) . '…';
    }
}

if (!function_exists('initials')) {
    function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $out = '';
        foreach (array_slice($parts, 0, 2) as $p) {
            $out .= mb_strtoupper(mb_substr($p, 0, 1));
        }
        return $out !== '' ? $out : '?';
    }
}

if (!function_exists('is_https')) {
    function is_https(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
            || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    }
}

if (!function_exists('redirect')) {
    function redirect(string $path, int $status = 302): never
    {
        if ($status < 300 || $status > 399) {
            $status = 302;
        }
        if (preg_match('/[\r\n\x00]/', $path) === 1) {
            $path = '/';
        }
        $absolute = preg_match('#^https?://#i', $path) === 1;
        if ($absolute) {
            $allowedHost = '';
            $allowedPort = null;
            if (Config::isInstalled()) {
                $base = (string) Config::get('app.url', '');
                $allowedHost = (string) parse_url($base, PHP_URL_HOST);
                $port = parse_url($base, PHP_URL_PORT);
                $allowedPort = $port === null || $port === false ? null : (int) $port;
            }
            if ($allowedHost === '') {
                $hostHeader = (string) ($_SERVER['HTTP_HOST'] ?? '');
                $allowedHost = (string) parse_url('http://' . $hostHeader, PHP_URL_HOST);
                $port = parse_url('http://' . $hostHeader, PHP_URL_PORT);
                $allowedPort = $port === null || $port === false ? null : (int) $port;
            }
            if (\App\Support\Url::sameOrigin($path, $allowedHost, $allowedPort) === null) {
                $path = '/';
                $absolute = false;
            }
        }
        if (!$absolute && preg_match('#^[a-z][a-z0-9+.-]*:#i', $path) === 1) {
            $path = '/';
        }
        $target = $absolute ? $path : url($path);
        header('Location: ' . $target, true, $status);
        exit;
    }
}

if (!function_exists('json_response')) {
    function json_response(mixed $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if (!function_exists('abort')) {
    function abort(int $code, string $message = ''): never
    {
        http_response_code($code);
        $messages = [
            400 => __('errors.400'),
            403 => __('errors.403'),
            404 => __('errors.404'),
            405 => __('errors.405'),
            419 => __('errors.419'),
            429 => __('errors.429'),
            500 => __('errors.500'),
        ];
        $title = $message !== '' ? $message : ($messages[$code] ?? __('errors.generic'));
        if (wants_json()) {
            json_response(['ok' => false, 'error' => $title, 'code' => $code], $code);
        }
        try {
            View::renderError($code, $title);
        } catch (Throwable) {
            echo '<h1>' . e((string) $code) . '</h1><p>' . e($title) . '</p>';
        }
        exit;
    }
}

if (!function_exists('wants_json')) {
    function wants_json(): bool
    {
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        return str_contains($accept, 'application/json')
            || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
    }
}

if (!function_exists('slugify')) {
    function slugify(string $value): string
    {
        $value = strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
        return trim($value, '-');
    }
}

if (!function_exists('money')) {
    function money(?float $amount, string $currency = 'USD'): string
    {
        if ($amount === null) {
            return '—';
        }
        return $currency . ' ' . number_format($amount, 0);
    }
}

if (!function_exists('salary_text')) {
    /** Human-readable salary range with localized pay period. */
    function salary_text(array $job): string
    {
        $min = isset($job['salary_min']) && $job['salary_min'] !== '' ? (float) $job['salary_min'] : null;
        $max = isset($job['salary_max']) && $job['salary_max'] !== '' ? (float) $job['salary_max'] : null;
        $text = \App\Support\Salary::formatRange($min, $max, (string) ($job['salary_currency'] ?? 'USD'));
        if ($text === '') {
            return '';
        }
        $bucket = \App\Support\Salary::periodBucket(isset($job['salary_period']) ? (string) $job['salary_period'] : null);
        if ($bucket === '') {
            return $text;
        }
        if ($bucket === 'other') {
            return $text . ' ' . __('jobs.salary_period', ['period' => (string) $job['salary_period']]);
        }
        return $text . ' ' . __('jobs.salary_per_' . $bucket);
    }
}

if (!function_exists('salary_annual_text')) {
    /** Annualized approximate salary for sub-yearly pay periods, or null. */
    function salary_annual_text(array $job): ?string
    {
        $min = isset($job['salary_min']) && $job['salary_min'] !== '' ? (float) $job['salary_min'] : null;
        $max = isset($job['salary_max']) && $job['salary_max'] !== '' ? (float) $job['salary_max'] : null;
        $annual = \App\Support\Salary::annualRange(
            $min,
            $max,
            (string) ($job['salary_currency'] ?? 'USD'),
            isset($job['salary_period']) ? (string) $job['salary_period'] : null
        );
        return $annual !== null ? __('jobs.salary_annual_equiv', ['amount' => $annual]) : null;
    }
}

if (!function_exists('safe_json')) {
    function safe_json(?string $json, mixed $default = []): mixed
    {
        if ($json === null || $json === '') {
            return $default;
        }
        $decoded = json_decode($json, true);
        return $decoded === null ? $default : $decoded;
    }
}

if (!function_exists('array_get')) {
    function array_get(array $arr, string $key, mixed $default = null): mixed
    {
        return $arr[$key] ?? $default;
    }
}

if (!function_exists('percent')) {
    function percent(float $value): string
    {
        return (string) max(0, min(100, (int) round($value)));
    }
}

if (!function_exists('score_class')) {
    function score_class(int $score): string
    {
        if ($score >= 80) {
            return 'score-high';
        }
        if ($score >= 55) {
            return 'score-mid';
        }
        return 'score-low';
    }
}

if (!function_exists('status_label')) {
    function status_label(string $status): string
    {
        return __('status.' . $status);
    }
}

if (!function_exists('country_name')) {
    function country_name(?string $code): string
    {
        if (!$code) {
            return '—';
        }
        return App\Support\Countries::name($code, Lang::locale());
    }
}

if (!function_exists('old_inputs')) {
    function old_inputs(): array
    {
        return Session::get('_old', []);
    }
}

if (!function_exists('csrf_meta')) {
    function csrf_meta(): string
    {
        return '<meta name="csrf-token" content="' . e(Csrf::token()) . '">';
    }
}

if (!function_exists('theme')) {
    function theme(): string
    {
        return \App\Support\Theme::normalize($_COOKIE['aiih_theme'] ?? null);
    }
}

if (!function_exists('href_is')) {
    function href_is(string $path): bool
    {
        $current = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        return rtrim($current, '/') === rtrim($path, '/');
    }
}

if (!function_exists('t_item')) {
    /** Translate a stored {key, params} pair produced by the matching engine. */
    function t_item(array $item): string
    {
        $key = (string) ($item['key'] ?? '');
        if ($key === '') {
            return '';
        }
        $params = [];
        foreach ((array) ($item['params'] ?? []) as $name => $value) {
            if (is_scalar($value)) {
                $params[(string) $name] = (string) $value;
            }
        }
        return __($key, $params);
    }
}

if (!function_exists('json_list')) {
    /** @return array<int,mixed> */
    function json_list(?string $json): array
    {
        $decoded = json_decode((string) $json, true);
        return is_array($decoded) ? array_values($decoded) : [];
    }
}

if (!function_exists('nav_active')) {
    function nav_active(string $prefix): string
    {
        $current = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        return str_starts_with(rtrim($current, '/') . '/', rtrim($prefix, '/') . '/') ? 'active' : '';
    }
}
