<?php
declare(strict_types=1);

namespace App\Support;

/**
 * URL helpers shared by controllers and the redirect() helper.
 */
final class Url
{
    /**
     * Return a safe local path (starting with a single "/") or the fallback.
     *
     * Rejects scheme-relative URLs (//host), backslashes and their encoded
     * forms, and control characters that browsers or proxies may normalise
     * into an off-site redirect.
     */
    public static function safeLocalPath(?string $path, string $fallback = '/'): string
    {
        $fallback = self::cleanFallback($fallback);
        $path = (string) $path;
        if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//')) {
            return $fallback;
        }
        if (preg_match('/[\x00-\x1F\x7F\\\\]/', $path) === 1) {
            return $fallback;
        }
        $lower = strtolower($path);
        if (str_starts_with($lower, '/%2f') || str_starts_with($lower, '/%5c')) {
            return $fallback;
        }
        if (str_contains($lower, '%0d') || str_contains($lower, '%0a')) {
            return $fallback;
        }
        return $path;
    }

    /**
     * Validate an absolute http(s) URL against an allowed host/port.
     * Returns the URL unchanged when it matches, otherwise null.
     */
    public static function sameOrigin(string $url, string $allowedHost, ?int $allowedPort = null): ?string
    {
        if (preg_match('#^https?://#i', $url) !== 1) {
            return null;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === '' || $host !== strtolower(trim($allowedHost))) {
            return null;
        }
        $port = parse_url($url, PHP_URL_PORT);
        $port = $port === null || $port === false ? null : (int) $port;
        if ($port !== $allowedPort) {
            return null;
        }
        return $url;
    }

    private static function cleanFallback(string $fallback): string
    {
        if (
            $fallback !== ''
            && $fallback[0] === '/'
            && !str_starts_with($fallback, '//')
            && preg_match('/[\x00-\x1F\x7F\\\\]/', $fallback) !== 1
        ) {
            return $fallback;
        }
        return '/';
    }
}
