<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Salary period helpers shared by matching, filtering and ordering.
 */
final class Salary
{
    /** Convert a pay amount to an annual equivalent. Unknown periods stay as-is. */
    public static function annualize(float $amount, ?string $period): float
    {
        $normalized = strtolower(str_replace([' ', '_'], '-', trim((string) $period)));
        $factor = match (true) {
            str_contains($normalized, 'hour') => 2080.0,
            str_contains($normalized, 'biweek'), str_contains($normalized, 'bi-week'), str_contains($normalized, 'fortnight') => 26.0,
            str_contains($normalized, 'day') => 260.0,
            str_contains($normalized, 'week') => 52.0,
            // Semi-monthly = 24 pay periods/year; must precede the plain
            // 'month' match below or it would be annualized as x12.
            str_contains($normalized, 'semi-month'), str_contains($normalized, 'semimonth') => 24.0,
            str_contains($normalized, 'month') => 12.0,
            default => 1.0,
        };
        return $amount * $factor;
    }

    public static function formatRange(?float $min, ?float $max, string $currency = 'USD'): string
    {
        $currency = strtoupper(trim($currency));
        if ($currency === '') {
            $currency = 'USD';
        }
        $min = $min !== null && $min > 0 ? $min : null;
        $max = $max !== null && $max > 0 ? $max : null;
        if ($min === null && $max === null) {
            return '';
        }
        if ($min !== null && $max !== null && $max > $min) {
            return $currency . ' ' . number_format($min, 0) . ' – ' . number_format($max, 0);
        }
        return $currency . ' ' . number_format($min ?? $max, 0);
    }

    public static function periodBucket(?string $period): string
    {
        $normalized = strtolower(trim(str_replace([' ', '_'], '-', (string) $period)));
        if ($normalized === '') {
            return '';
        }
        return match (true) {
            str_contains($normalized, 'biweek'), str_contains($normalized, 'bi-week'), str_contains($normalized, 'fortnight') => 'biweek',
            str_contains($normalized, 'hour') => 'hour',
            str_contains($normalized, 'day') => 'day',
            str_contains($normalized, 'week') => 'week',
            str_contains($normalized, 'semi-month'), str_contains($normalized, 'semimonth') => 'semimonth',
            str_contains($normalized, 'month') => 'month',
            str_contains($normalized, 'year'), str_contains($normalized, 'annual') => 'year',
            default => 'other',
        };
    }

    /** Annualized range for sub-yearly periods; null when already yearly or unknown. */
    public static function annualRange(?float $min, ?float $max, string $currency = 'USD', ?string $period = null): ?string
    {
        $bucket = self::periodBucket($period);
        if (!in_array($bucket, ['hour', 'day', 'week', 'biweek', 'semimonth', 'month'], true)) {
            return null;
        }
        $min = $min !== null && $min > 0 ? self::annualize($min, $period) : null;
        $max = $max !== null && $max > 0 ? self::annualize($max, $period) : null;
        $formatted = self::formatRange($min, $max, $currency);
        return $formatted !== '' ? $formatted : null;
    }

    /**
     * SQL expression that annualizes a salary amount using a period column.
     * Both arguments must be trusted SQL fragments (never user input).
     */
    public static function annualSql(string $amountExpr, string $periodExpr): string
    {
        $period = "LOWER(COALESCE({$periodExpr}, ''))";
        return "(CASE"
            . " WHEN {$period} LIKE '%hour%' THEN ({$amountExpr}) * 2080"
            . " WHEN {$period} LIKE '%biweek%' OR {$period} LIKE '%bi-week%' OR {$period} LIKE '%fortnight%' THEN ({$amountExpr}) * 26"
            . " WHEN {$period} LIKE '%day%' THEN ({$amountExpr}) * 260"
            . " WHEN {$period} LIKE '%week%' THEN ({$amountExpr}) * 52"
            . " WHEN {$period} LIKE '%semi-month%' OR {$period} LIKE '%semi_month%' OR {$period} LIKE '%semi month%' OR {$period} LIKE '%semimonth%' THEN ({$amountExpr}) * 24"
            . " WHEN {$period} LIKE '%month%' THEN ({$amountExpr}) * 12"
            . " ELSE ({$amountExpr}) END)";
    }
}
