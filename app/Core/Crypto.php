<?php
declare(strict_types=1);

namespace App\Core;

final class Crypto
{
    public static function randomToken(int $bytes = 32): string
    {
        return bin2hex(random_bytes($bytes));
    }

    public static function hashToken(string $token): string
    {
        return hash_hmac('sha256', $token, self::key());
    }

    public static function encrypt(string $plain): string
    {
        if ($plain === '') {
            return '';
        }
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::encKey(), OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        if ($cipher === false) {
            throw new \RuntimeException('Encryption failed.');
        }
        return base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt(?string $payload): ?string
    {
        if (!$payload) {
            return null;
        }
        $raw = base64_decode($payload, true);
        if ($raw === false || strlen($raw) < 29) {
            return null;
        }
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $cipher = substr($raw, 28);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', self::encKey(), OPENSSL_RAW_DATA, $iv, $tag);
        return $plain === false ? null : $plain;
    }

    public static function mask(?string $value, int $visible = 4): string
    {
        if (!$value) {
            return '';
        }
        $len = strlen($value);
        if ($len <= $visible) {
            return str_repeat('•', 8);
        }
        return str_repeat('•', 8) . substr($value, -$visible);
    }

    private static function key(): string
    {
        $key = (string) Config::get('app.key', 'insecure-development-key');
        return hash('sha256', $key, true);
    }

    private static function encKey(): string
    {
        return hash('sha256', (string) Config::get('app.key', 'insecure-development-key') . '|enc', true);
    }
}
