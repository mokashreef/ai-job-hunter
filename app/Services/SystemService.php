<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

final class SystemService
{
    public static function get(string $key, mixed $default = null): mixed
    {
        try {
            $value = Database::value('SELECT value FROM system_settings WHERE setting_key = ?', [$key], null);
            return $value === null ? $default : $value;
        } catch (\Throwable) {
            return $default;
        }
    }

    public static function set(string $key, mixed $value): void
    {
        Database::upsert('system_settings', [
            'setting_key' => $key,
            'value' => $value === null ? null : (string) $value,
            'updated_at' => now(),
        ], ['setting_key']);
    }

    public static function registrationOpen(): bool
    {
        return self::get('registration_open', '1') === '1';
    }

    public static function emailVerificationRequired(): bool
    {
        return self::get('email_verification_required', '1') === '1';
    }

    public static function maintenanceMode(): bool
    {
        return self::get('maintenance_mode', '0') === '1';
    }

    public static function jobRetentionDays(): int
    {
        return max(0, (int) self::get('job_retention_days', '60'));
    }

    public static function maxApplicationsPerDay(): int
    {
        return max(1, (int) self::get('max_applications_per_day', '5'));
    }
}
