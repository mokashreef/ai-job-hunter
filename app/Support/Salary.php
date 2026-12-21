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
            str_contains($normalized, 'biweek'), str_contains($normalized, 'fortnight') => 26.0,
            str_contains($normalized, 'day') => 260.0,
            str_contains($normalized, 'week') => 52.0,
            str_contains($normalized, 'month') => 12.0,
            default => 1.0,
        };
        return $amount * $factor;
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
            . " WHEN {$period} LIKE '%biweek%' OR {$period} LIKE '%fortnight%' THEN ({$amountExpr}) * 26"
            . " WHEN {$period} LIKE '%day%' THEN ({$amountExpr}) * 260"
            . " WHEN {$period} LIKE '%week%' THEN ({$amountExpr}) * 52"
            . " WHEN {$period} LIKE '%month%' THEN ({$amountExpr}) * 12"
            . " ELSE ({$amountExpr}) END)";
    }
}
