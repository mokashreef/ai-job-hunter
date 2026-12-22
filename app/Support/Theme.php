<?php
declare(strict_types=1);

namespace App\Support;

final class Theme
{
    public const PREFERENCES = ['light', 'dark', 'system'];

    public static function normalize(?string $value): string
    {
        $value = strtolower(trim((string) $value));
        return in_array($value, self::PREFERENCES, true) ? $value : 'light';
    }

    public static function resolve(string $preference, bool $systemPrefersDark): string
    {
        $preference = self::normalize($preference);
        if ($preference === 'system') {
            return $systemPrefersDark ? 'dark' : 'light';
        }
        return $preference;
    }
}
