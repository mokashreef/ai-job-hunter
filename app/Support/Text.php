<?php
declare(strict_types=1);

namespace App\Support;

final class Text
{
    public static function cleanHtml(?string $html, int $max = 60000): string
    {
        $html = (string) $html;
        if ($html === '') {
            return '';
        }
        $html = preg_replace('/<(script|style|noscript)[^>]*>.*?<\/\1>/is', ' ', $html) ?? $html;
        $html = preg_replace('/<\s*br\s*\/?>/i', "\n", $html) ?? $html;
        $html = preg_replace('/<\/(p|div|li|h[1-6]|tr|section|article|ul|ol)>/i', "\n", $html) ?? $html;
        $html = preg_replace('/<li[^>]*>/i', "• ", $html) ?? $html;
        $text = strip_tags($html);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(["\r\n", "\r", "\xc2\xa0"], ["\n", "\n", ' '], $text);
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\n[ \t]+/u', "\n", $text) ?? $text;
        $text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text;
        return mb_substr(trim($text), 0, $max);
    }

    public static function inline(?string $text, int $max = 0): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $text));
        return $max > 0 ? mb_substr($text, 0, $max) : $text;
    }

    public static function lower(string $text): string
    {
        return mb_strtolower($text, 'UTF-8');
    }

    /** @return string[] */
    public static function emails(string $text): array
    {
        preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $text, $m);
        $emails = array_values(array_unique(array_map('strtolower', $m[0] ?? [])));
        return array_values(array_filter($emails, static fn (string $e): bool => !str_contains($e, 'example.com') && !str_contains($e, 'sentry.io')));
    }

    public static function sentences(string $text, int $max = 12): array
    {
        $parts = preg_split('/(?<=[.!?])\s+/u', self::inline($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return array_slice($parts, 0, $max);
    }

    public static function contains(string $haystack, string $needle): bool
    {
        return mb_stripos($haystack, $needle) !== false;
    }

    /** @param string[] $needles */
    public static function containsAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if ($needle !== '' && mb_stripos($haystack, $needle) !== false) {
                return true;
            }
        }
        return false;
    }

    public static function firstMatching(string $haystack, array $map): ?string
    {
        foreach ($map as $needle => $value) {
            if (mb_stripos($haystack, (string) $needle) !== false) {
                return (string) $value;
            }
        }
        return null;
    }

    /** Extract "5+ years" style requirements. */
    public static function yearsRequired(string $text): ?float
    {
        $patterns = [
            '/(\d{1,2})\s*\+?\s*(?:to|-|–)\s*\d{1,2}\s*(?:\+)?\s*years?/iu',
            '/(\d{1,2})\s*\+\s*years?/iu',
            '/(?:at least|minimum(?: of)?|min\.?)\s*(\d{1,2})\s*years?/iu',
            '/(\d{1,2})\s*years?\s+(?:of\s+)?(?:professional\s+|relevant\s+|hands[- ]on\s+)?experience/iu',
            '/(\d{1,2})\s*years?/iu',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                $years = (float) $m[1];
                if ($years > 0 && $years <= 30) {
                    return $years;
                }
            }
        }
        return null;
    }

    public static function clamp(float $value, float $min, float $max): float
    {
        return max($min, min($max, $value));
    }

    public static function bulletList(array $items, string $bullet = '•'): string
    {
        $out = [];
        foreach ($items as $item) {
            $item = self::inline((string) $item);
            if ($item !== '') {
                $out[] = $bullet . ' ' . $item;
            }
        }
        return implode("\n", $out);
    }

    public static function detectRemote(string $text, ?string $location = null): string
    {
        $hay = self::lower($text . ' ' . (string) $location);
        if (preg_match('/\b(fully remote|100% remote|remote[- ]first|work from anywhere|remote position|remote role)\b/u', $hay)) {
            return 'remote';
        }
        if (preg_match('/\bhybrid\b/u', $hay)) {
            return 'hybrid';
        }
        if (preg_match('/\b(on[- ]?site|in[- ]office|office[- ]based)\b/u', $hay)) {
            return 'onsite';
        }
        if (preg_match('/\bremote\b/u', $hay)) {
            return 'remote';
        }
        return 'unknown';
    }

    public static function maskSensitive(string $text): string
    {
        // Never echo API keys or tokens found inside job text.
        $text = preg_replace('/\b(sk-[A-Za-z0-9]{16,})\b/', '[redacted]', $text) ?? $text;
        $text = preg_replace('/\b(ghp_[A-Za-z0-9]{20,})\b/', '[redacted]', $text) ?? $text;
        return $text;
    }
}
