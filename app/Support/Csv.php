<?php
declare(strict_types=1);

namespace App\Support;

final class Csv
{
    public const BOM = "\xEF\xBB\xBF";

    /**
     * Build one RFC 4180 record with CRLF line endings.
     *
     * @param array<int, mixed> $values
     */
    public static function row(array $values): string
    {
        $cells = [];
        foreach ($values as $value) {
            $text = is_scalar($value) || $value === null ? (string) $value : '';
            $cells[] = self::neutralize($text);
        }
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return '';
        }
        fputcsv($handle, $cells, ',', '"', '', "\r\n");
        rewind($handle);
        $line = (string) stream_get_contents($handle);
        fclose($handle);
        return $line;
    }

    /**
     * Prevent spreadsheet applications from evaluating a cell as a formula.
     */
    public static function neutralize(string $value): string
    {
        if ($value === '') {
            return '';
        }
        $first = $value[0];
        $trimmed = ltrim($value, " \t\r\n");
        if (in_array($first, ["\t", "\r"], true)) {
            return "'" . $value;
        }
        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@'], true)) {
            return "'" . $value;
        }
        return $value;
    }
}
