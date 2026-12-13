<?php
declare(strict_types=1);

namespace App\Core;

final class Lang
{
    private const RTL = ['ar', 'fa', 'he', 'ur'];
    private static string $locale = 'en';
    private static array $strings = [];
    private static array $fallback = [];

    public static function boot(): void
    {
        $default = (string) Config::get('app.locale', 'en');
        $locale = (string) ($_SESSION['locale'] ?? $_COOKIE['aiih_locale'] ?? $default);
        self::load($locale);
    }

    public static function load(string $locale, bool $persist = true): void
    {
        $locale = preg_replace('/[^a-z]/', '', strtolower($locale)) ?: 'en';
        $base = BASE_PATH . '/lang';
        self::$fallback = is_file($base . '/en.php') ? (array) require $base . '/en.php' : [];
        $path = $base . '/' . $locale . '.php';
        if (!is_file($path)) {
            $locale = 'en';
            $path = $base . '/en.php';
        }
        self::$strings = is_file($path) ? (array) require $path : self::$fallback;
        self::$locale = $locale;
        if ($persist && PHP_SAPI !== 'cli') {
            $_SESSION['locale'] = $locale;
            setcookie('aiih_locale', $locale, [
                'expires'  => time() + 31536000,
                'path'     => '/',
                'samesite' => 'Lax',
                'secure'   => is_https(),
                'httponly' => false,
            ]);
        }
    }

    public static function get(string $key, array $replace = []): string
    {
        $value = self::$strings[$key] ?? self::$fallback[$key] ?? null;
        if (is_array($value)) {
            return $key;
        }
        if ($value === null) {
            return $key;
        }
        foreach ($replace as $search => $repl) {
            $value = str_replace(':' . $search, (string) $repl, $value);
        }
        return $value;
    }

    public static function raw(string $key): mixed
    {
        return self::$strings[$key] ?? self::$fallback[$key] ?? null;
    }

    public static function locale(): string
    {
        return self::$locale;
    }

    public static function isRtl(): bool
    {
        return in_array(self::$locale, self::RTL, true);
    }

    public static function direction(): string
    {
        return self::isRtl() ? 'rtl' : 'ltr';
    }

    /** @return array<string,string> */
    public static function available(): array
    {
        return ['en' => 'English', 'ar' => 'العربية'];
    }
}
