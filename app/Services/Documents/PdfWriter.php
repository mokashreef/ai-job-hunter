<?php
declare(strict_types=1);

namespace App\Services\Documents;

/**
 * Minimal dependency-free PDF writer using the PDF core fonts.
 * Supports Latin text only (WinAnsi); Arabic/CJK documents should use DOCX.
 */
final class PdfWriter
{
    private const PAGE_WIDTH = 595.28;
    private const PAGE_HEIGHT = 841.89;
    private const MARGIN_X = 54.0;
    private const TOP = 790.0;
    private const BOTTOM = 60.0;

    /** @var array<int,string> */
    private array $pages = [];
    private string $current = '';
    private float $y = self::TOP;

    public function __construct(private readonly string $title = '')
    {
        $this->newPage();
    }

    public static function supports(string $text): bool
    {
        return !preg_match('/[\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{4E00}-\x{9FFF}\x{3040}-\x{30FF}\x{AC00}-\x{D7AF}]/u', $text);
    }

    public function newPage(): void
    {
        if ($this->current !== '') {
            $this->pages[] = $this->current;
        }
        $this->current = '';
        $this->y = self::TOP;
    }

    public function y(): float
    {
        return $this->y;
    }

    public function ensureSpace(float $height): void
    {
        if ($this->y - $height < self::BOTTOM) {
            $this->newPage();
        }
    }

    public function spacing(float $height = 8): void
    {
        $this->y -= $height;
    }

    public function heading(string $text, float $size = 12): void
    {
        $this->ensureSpace($size + 16);
        $this->y -= 4;
        $this->drawText(self::MARGIN_X, $this->y, $text, $size, true);
        $this->y -= 4;
        $this->current .= sprintf("0.15 0.35 0.35 RG 0.8 w %.2F %.2F m %.2F %.2F l S\n", self::MARGIN_X, $this->y, self::PAGE_WIDTH - self::MARGIN_X, $this->y);
        $this->y -= 12;
    }

    public function title(string $text, float $size = 20): void
    {
        $this->ensureSpace($size + 8);
        $this->drawText(self::MARGIN_X, $this->y, $text, $size, true);
        $this->y -= $size + 4;
    }

    public function text(string $text, float $size = 10, bool $bold = false, ?float $x = null): void
    {
        $leading = $size * 1.45;
        $width = self::PAGE_WIDTH - 2 * self::MARGIN_X - (($x ?? self::MARGIN_X) - self::MARGIN_X);
        foreach ($this->wrap($text, $size, $width, $bold) as $line) {
            $this->ensureSpace($leading);
            $this->drawText($x ?? self::MARGIN_X, $this->y, $line, $size, $bold);
            $this->y -= $leading;
        }
    }

    /** @param string[] $items */
    public function bullets(array $items, float $size = 10): void
    {
        foreach ($items as $item) {
            $item = trim((string) $item);
            if ($item === '') {
                continue;
            }
            $leading = $size * 1.45;
            $lines = $this->wrap($item, $size, self::PAGE_WIDTH - 2 * self::MARGIN_X - 14);
            foreach ($lines as $i => $line) {
                $this->ensureSpace($leading);
                if ($i === 0) {
                    $this->drawText(self::MARGIN_X, $this->y, '•', $size, false);
                }
                $this->drawText(self::MARGIN_X + 12, $this->y, $line, $size, false);
                $this->y -= $leading;
            }
        }
        $this->y -= 2;
    }

    /** @param string[] $left @param string[] $right */
    public function twoColumns(string $left, string $right, float $size = 10, bool $boldLeft = true): void
    {
        $this->ensureSpace($size * 1.5);
        $this->drawText(self::MARGIN_X, $this->y, $left, $size, $boldLeft);
        $rightWidth = $this->estimateWidth($right, $size);
        $this->drawText(self::PAGE_WIDTH - self::MARGIN_X - $rightWidth, $this->y, $right, $size, false);
        $this->y -= $size * 1.55;
    }

    public function build(): string
    {
        if ($this->current !== '') {
            $this->pages[] = $this->current;
            $this->current = '';
        }
        if ($this->pages === []) {
            $this->pages[] = '';
        }

        $pageCount = count($this->pages);
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];
        for ($i = 0; $i < $pageCount; $i++) {
            $kids[] = (6 + $i * 2) . ' 0 R';
        }
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $pageCount . ' >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objects[5] = '<< /Title (' . $this->escapePdf($this->latin($this->title)) . ') /Producer (AI Job Hunter by Code Elta6ur) >>';

        foreach ($this->pages as $i => $content) {
            $pageObj = 6 + $i * 2;
            $contentObj = $pageObj + 1;
            $objects[$pageObj] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::PAGE_WIDTH . ' ' . self::PAGE_HEIGHT . '] '
                . '/Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . $contentObj . ' 0 R >>';
            $objects[$contentObj] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "\nendstream";
        }

        ksort($objects);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $num => $body) {
            $offsets[$num] = strlen($pdf);
            $pdf .= $num . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        foreach ($objects as $num => $_) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$num]);
        }
        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R /Info 5 0 R >>\nstartxref\n{$xref}\n%%EOF";
        return $pdf;
    }

    private function drawText(float $x, float $y, string $text, float $size, bool $bold): void
    {
        $font = $bold ? 'F2' : 'F1';
        $this->current .= sprintf(
            "BT /%s %.2F Tf 0.09 0.12 0.13 rg %.2F %.2F Td (%s) Tj ET\n",
            $font,
            $size,
            $x,
            $y,
            $this->escapePdf($this->latin($text))
        );
    }

    /** @return string[] */
    private function wrap(string $text, float $size, float $maxWidth, bool $bold = false): array
    {
        $text = str_replace(["\r\n", "\r", "\t"], ["\n", "\n", '    '], $text);
        $out = [];
        foreach (explode("\n", $text) as $paragraph) {
            $paragraph = trim($paragraph);
            if ($paragraph === '') {
                $out[] = '';
                continue;
            }
            $words = preg_split('/\s+/u', $paragraph) ?: [];
            $line = '';
            foreach ($words as $word) {
                $candidate = $line === '' ? $word : $line . ' ' . $word;
                if ($this->estimateWidth($candidate, $size, $bold) <= $maxWidth) {
                    $line = $candidate;
                } else {
                    if ($line !== '') {
                        $out[] = $line;
                    }
                    $line = $word;
                    while ($this->estimateWidth($line, $size, $bold) > $maxWidth && mb_strlen($line) > 1) {
                        $cut = max(1, (int) floor($maxWidth / ($size * ($bold ? 0.57 : 0.52))));
                        $out[] = mb_substr($line, 0, $cut);
                        $line = mb_substr($line, $cut);
                    }
                }
            }
            if ($line !== '') {
                $out[] = $line;
            }
        }
        return $out;
    }

    private function estimateWidth(string $text, float $size, bool $bold = false): float
    {
        return mb_strlen($text) * $size * ($bold ? 0.53 : 0.50);
    }

    private function latin(string $text): string
    {
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        if ($converted === false) {
            $converted = preg_replace('/[^\x20-\x7E]/', '?', $text) ?? $text;
        }
        return $converted;
    }

    private function escapePdf(string $text): string
    {
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $text);
    }
}
