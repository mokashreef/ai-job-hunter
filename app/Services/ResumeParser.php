<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Skills;
use App\Support\Text;

/**
 * Extracts plain text and candidate details from TXT, DOCX and PDF resumes.
 *
 * PDF support is intentionally dependency-free: it inflates FlateDecode
 * content streams and reads the text operators. Text-based PDFs exported from
 * Word/Google Docs/LibreOffice work well; scanned image PDFs cannot be read
 * without OCR, and the parser reports that honestly instead of guessing.
 */
final class ResumeParser
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    /**
     * @return array{ok:bool,text:string,error:?string,format:string}
     */
    public static function extract(string $path, string $extension): array
    {
        $extension = strtolower($extension);
        try {
            if (!is_file($path) || filesize($path) === 0) {
                return ['ok' => false, 'text' => '', 'error' => 'empty_file', 'format' => $extension];
            }
            if (filesize($path) > self::MAX_BYTES) {
                return ['ok' => false, 'text' => '', 'error' => 'file_too_large', 'format' => $extension];
            }
            $text = match ($extension) {
                'txt' => self::fromTxt($path),
                'docx' => self::fromDocx($path),
                'pdf' => self::fromPdf($path),
                default => '',
            };
            $text = self::normalize($text);
            if (mb_strlen($text) < 40) {
                return [
                    'ok' => false,
                    'text' => $text,
                    'error' => $extension === 'pdf' ? 'pdf_no_text_layer' : 'not_enough_text',
                    'format' => $extension,
                ];
            }
            return ['ok' => true, 'text' => mb_substr($text, 0, 60000), 'error' => null, 'format' => $extension];
        } catch (\Throwable $e) {
            return ['ok' => false, 'text' => '', 'error' => 'parse_error: ' . $e->getMessage(), 'format' => $extension];
        }
    }

    /**
     * Pull structured fields out of resume text. Everything returned is
     * copied from the document; nothing is invented.
     *
     * @return array{
     *   name:?string,email:?string,phone:?string,location:?string,
     *   linkedin:?string,github:?string,portfolio:?string,website:?string,
     *   summary:string,skills:string[],experience_text:string,
     *   education_text:string,sections:string[]
     * }
     */
    public static function analyze(string $text): array
    {
        $text = self::normalize($text);
        $lines = preg_split('/\n/', $text) ?: [];
        $trimmed = array_values(array_filter(array_map('trim', $lines), static fn (string $l): bool => $l !== ''));

        $emails = Text::emails($text);
        $email = $emails[0] ?? null;

        $phone = null;
        if (preg_match('/(?:\+?\d{1,3}[\s.\-]?)?(?:\(?\d{1,4}\)?[\s.\-]?){2,4}\d{2,4}/', $text, $m)) {
            $digits = preg_replace('/\D+/', '', $m[0]) ?? '';
            if (mb_strlen($digits) >= 8 && mb_strlen($digits) <= 15) {
                $phone = Text::inline($m[0], 40);
            }
        }

        $linkedin = self::firstUrl($text, '/linkedin\.com\/(?:in|pub)\/[A-Za-z0-9\-_%\/]+/i');
        $github = self::firstUrl($text, '/github\.com\/[A-Za-z0-9\-_%\/]+/i');
        $website = null;
        if (preg_match('#https?://[^\s<>"\')]+#i', $text, $m)) {
            $candidate = rtrim($m[0], '.,;)');
            if (!str_contains($candidate, 'linkedin.com') && !str_contains($candidate, 'github.com') && !str_contains($candidate, 'mailto:')) {
                $website = $candidate;
            }
        }
        $portfolio = $website;
        $location = self::locationFromHeader($trimmed);

        $name = null;
        foreach (array_slice($trimmed, 0, 10) as $line) {
            if (mb_strlen($line) < 3 || mb_strlen($line) > 70) {
                continue;
            }
            if (preg_match('/@|https?:|www\.|\d{3,}|resume|curriculum|vitae|\bcv\b/iu', $line)) {
                continue;
            }
            if (preg_match('/^[^\p{L}]+$/u', $line)) {
                continue;
            }
            $candidate = trim(preg_replace('/^(name|full name)\s*[:\-]\s*/iu', '', $line) ?? $line);
            if ($candidate !== '') {
                $name = Text::inline($candidate, 120);
                break;
            }
        }

        $sections = self::splitSections($text);
        $summary = self::summary($text, $sections);
        $experienceText = $sections['experience'] ?? '';
        $educationText = $sections['education'] ?? '';

        $skills = self::skills($text, $sections['skills'] ?? '');

        return [
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'location' => $location,
            'linkedin' => $linkedin,
            'github' => $github,
            'portfolio' => $portfolio,
            'website' => $website,
            'summary' => $summary,
            'skills' => $skills,
            'experience_text' => mb_substr($experienceText, 0, 8000),
            'education_text' => mb_substr($educationText, 0, 5000),
            'sections' => array_keys($sections),
        ];
    }

    // ---------------------------------------------------------------- formats

    private static function fromTxt(string $path): string
    {
        $data = (string) file_get_contents($path);
        if (str_starts_with($data, "\xEF\xBB\xBF")) {
            $data = substr($data, 3);
        }
        if (!mb_check_encoding($data, 'UTF-8')) {
            $converted = @iconv('Windows-1252', 'UTF-8//TRANSLIT', $data);
            $data = $converted === false ? $data : $converted;
        }
        return $data;
    }

    private static function fromDocx(string $path): string
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('ZipArchive extension is not available');
        }
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('The DOCX file could not be opened');
        }
        $xml = '';
        foreach (['word/document.xml', 'word/header1.xml', 'word/footer1.xml'] as $entry) {
            $content = $zip->getFromName($entry);
            if (is_string($content) && $content !== '') {
                $xml .= $content . "\n";
            }
        }
        $zip->close();
        if ($xml === '') {
            throw new \RuntimeException('The DOCX file does not contain a document body');
        }
        $xml = preg_replace('/<w:tab[^>]*\/>/i', "\t", $xml) ?? $xml;
        $xml = preg_replace('/<w:br[^>]*\/>/i', "\n", $xml) ?? $xml;
        $xml = preg_replace('/<\/w:p>/i', "\n", $xml) ?? $xml;
        $xml = preg_replace('/<\/w:tr>/i', "\n", $xml) ?? $xml;
        $xml = preg_replace('/<\/w:tc>/i', " | ", $xml) ?? $xml;
        $text = strip_tags($xml);
        return html_entity_decode($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private static function fromPdf(string $path): string
    {
        $data = (string) file_get_contents($path);
        $text = '';
        if (preg_match_all('/stream\r?\n(.*?)endstream/s', $data, $matches)) {
            foreach ($matches[1] as $stream) {
                $stream = rtrim($stream, "\r\n");
                $offset = strpos($data, $stream);
                $dict = $offset !== false ? substr($data, max(0, $offset - 900), 900) : '';
                $decoded = $stream;
                if (str_contains($dict, 'FlateDecode')) {
                    $decoded = self::inflate($stream);
                }
                if ($decoded === '' || !preg_match('/\b(?:BT|Tj|TJ)\b/', $decoded)) {
                    continue;
                }
                $text .= self::pdfContentToText($decoded) . "\n";
            }
        }
        if (trim($text) === '') {
            // Some producers leave text uncompressed outside a matched stream.
            $text = self::pdfContentToText($data);
        }
        // Decode PDFDocEncoding / UTF-16BE hex strings that survived as raw bytes.
        if (!mb_check_encoding($text, 'UTF-8')) {
            $converted = @iconv('Windows-1252', 'UTF-8//TRANSLIT', $text);
            $text = $converted === false ? $text : $converted;
        }
        return $text;
    }

    private static function inflate(string $stream): string
    {
        $result = @gzuncompress($stream);
        if ($result !== false) {
            return $result;
        }
        // Stream may include the two-byte zlib header; gzinflate expects raw deflate.
        $result = @gzinflate(substr($stream, 2));
        if ($result !== false) {
            return $result;
        }
        $result = @gzinflate($stream);
        return $result === false ? '' : $result;
    }

    private static function pdfContentToText(string $content): string
    {
        $out = '';
        $pattern = '/\((?:\\\\.|[^\\\\)])*\)|<[0-9A-Fa-f\s]+>|\bTd\b|\bTD\b|\bT\*\b|\bET\b|\bTJ\b|\bTj\b/s';
        if (preg_match_all($pattern, $content, $tokens)) {
            foreach ($tokens[0] as $token) {
                if ($token === '') {
                    continue;
                }
                if ($token[0] === '(') {
                    $out .= self::decodeLiteral(substr($token, 1, -1));
                } elseif ($token[0] === '<') {
                    $hex = preg_replace('/[^0-9A-Fa-f]/', '', substr($token, 1, -1)) ?? '';
                    if ($hex !== '' && strlen($hex) % 2 === 0) {
                        $bytes = (string) hex2bin($hex);
                        if (str_starts_with($bytes, "\xFE\xFF")) {
                            $out .= mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16BE');
                        } else {
                            $out .= $bytes;
                        }
                    }
                } elseif (in_array($token, ['Td', 'TD', 'T*', 'ET'], true)) {
                    $out .= "\n";
                } elseif ($token === 'TJ') {
                    $out .= ' ';
                }
            }
        }
        return $out;
    }

    private static function decodeLiteral(string $value): string
    {
        return preg_replace_callback(
            '/\\\\([nrtbf()\\\\]|[0-7]{1,3}|\r?\n)/',
            static function (array $m): string {
                $code = $m[1];
                return match ($code) {
                    'n' => "\n",
                    'r' => "\r",
                    't' => "\t",
                    'b' => "\x08",
                    'f' => "\f",
                    '(', ')' => $code,
                    '\\' => '\\',
                    "\n", "\r\n" => '',
                    default => preg_match('/^[0-7]+$/', $code) ? chr(octdec($code) & 0xFF) : $code,
                };
            },
            $value
        ) ?? $value;
    }

    // ------------------------------------------------------------------ fields

    private static function firstUrl(string $text, string $pattern): ?string
    {
        if (preg_match($pattern, $text, $m)) {
            $url = rtrim($m[0], '.,;)');
            return str_starts_with($url, 'http') ? $url : 'https://' . $url;
        }
        return null;
    }

    /** @param string[] $lines */
    private static function locationFromHeader(array $lines): ?string
    {
        foreach (array_slice($lines, 0, 8) as $line) {
            if (preg_match('/\b([A-Z][a-zA-Z .\'\-]+),\s*([A-Z]{2}|[A-Z][a-zA-Z .\'\-]{2,})\b/u', $line, $m) && mb_strlen($line) < 80) {
                return Text::inline($m[0], 120);
            }
        }
        return null;
    }

    private static function summary(string $text, array $sections): string
    {
        $sectionNames = ['summary', 'profile', 'professional summary', 'about', 'about me', 'objective', 'career objective'];
        foreach ($sectionNames as $name) {
            if (!empty($sections[$name])) {
                return Text::inline($sections[$name], 700);
            }
        }
        $lines = preg_split('/\n/', $text) ?: [];
        $paragraph = [];
        $started = false;
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                if ($started) {
                    break;
                }
                continue;
            }
            if (!$started && (preg_match('/@|https?:|www\.|\+?\d[\d\s().-]{6,}/', $line) || mb_strlen($line) < 12)) {
                continue;
            }
            if (preg_match('/^[A-Z][A-Z \/&-]{2,40}$/u', $line) && $paragraph !== []) {
                break;
            }
            $started = true;
            $paragraph[] = $line;
            if (mb_strlen(implode(' ', $paragraph)) > 700) {
                break;
            }
        }
        $summary = Text::inline(implode(' ', $paragraph), 700);
        return mb_strlen($summary) < 40 ? '' : $summary;
    }

    /** @return string[] */
    private static function skills(string $text, string $skillsSection): array
    {
        $found = Skills::extract($text, 40);
        $tokens = [];
        if ($skillsSection !== '') {
            foreach (preg_split('/[,;|•\n\/]+/u', $skillsSection) ?: [] as $token) {
                $token = trim(preg_replace('/^[\-\*\d.)\s]+/u', '', $token) ?? $token);
                if ($token === '' || mb_strlen($token) > 45 || mb_strlen($token) < 2) {
                    continue;
                }
                if (preg_match('/^(and|or|with|experience|skills?)$/i', $token)) {
                    continue;
                }
                $tokens[] = $token;
                if (count($tokens) >= 30) {
                    break;
                }
            }
        }
        $displays = array_map([Skills::class, 'display'], $found);
        foreach ($tokens as $token) {
            $display = Skills::display($token);
            if (!in_array(strtolower($display), array_map('strtolower', $displays), true)) {
                $displays[] = $display;
            }
            if (count($displays) >= 30) {
                break;
            }
        }
        return array_values(array_unique($displays));
    }

    /**
     * @return array<string,string> heading => section text
     */
    private static function splitSections(string $text): array
    {
        $known = [
            'summary' => [
                'summary', 'professional summary', 'profile', 'about', 'about me', 'objective', 'career objective',
                'الملخص', 'الملخص المهني', 'نبذة', 'نبذة عني', 'الملف الشخصي', 'الهدف الوظيفي', 'الهدف المهني',
            ],
            'experience' => [
                'experience', 'work experience', 'professional experience', 'employment', 'employment history', 'work history', 'career history',
                'الخبرة', 'الخبرات', 'الخبرة العملية', 'الخبرات العملية', 'الخبرة المهنية', 'الخبرات المهنية', 'التاريخ الوظيفي',
            ],
            'education' => [
                'education', 'academic background', 'academics', 'qualifications', 'education & training',
                'التعليم', 'المؤهل العلمي', 'المؤهلات العلمية', 'المؤهلات', 'الدراسة', 'التعليم والتدريب',
            ],
            'skills' => [
                'skills', 'technical skills', 'core skills', 'core competencies', 'expertise', 'technologies', 'tools',
                'المهارات', 'المهارات التقنية', 'الكفاءات', 'الكفاءات الأساسية',
            ],
            'projects' => [
                'projects', 'personal projects', 'selected projects',
                'المشاريع', 'المشاريع الشخصية', 'مشاريع شخصية', 'مشاريع مختارة',
            ],
            'certifications' => [
                'certifications', 'certificates', 'licenses', 'certifications & licenses',
                'الشهادات', 'شهادات', 'الدورات', 'الدورات التدريبية', 'الشهادات والدورات',
            ],
            'languages' => [
                'languages', 'language skills',
                'اللغات', 'اللغة',
            ],
            'awards' => [
                'awards', 'honors', 'achievements',
                'الجوائز', 'الإنجازات', 'الأوسمة',
            ],
        ];
        $all = [];
        foreach ($known as $group) {
            foreach ($group as $name) {
                $all[$name] = true;
            }
        }
        $lines = preg_split('/\n/', $text) ?: [];
        $sections = [];
        $current = null;
        $buffer = [];
        foreach ($lines as $line) {
            $clean = Text::lower(trim($line, " \t#•-—:"));
            $clean = preg_replace('/\s+/', ' ', $clean) ?? $clean;
            $isHeading = false;
            $canonical = null;
            if (mb_strlen($clean) > 0 && mb_strlen($clean) <= 45) {
                foreach ($known as $group => $names) {
                    if (in_array($clean, $names, true)) {
                        $isHeading = true;
                        $canonical = $group;
                        break;
                    }
                }
            }
            if ($isHeading && $canonical !== null) {
                if ($current !== null && trim(implode("\n", $buffer)) !== '') {
                    $sections[$current] = trim(implode("\n", $buffer));
                }
                $current = $canonical;
                $buffer = [];
                continue;
            }
            if ($current !== null) {
                $buffer[] = $line;
                if (count($buffer) > 120) {
                    $sections[$current] = trim(implode("\n", $buffer));
                    $current = null;
                    $buffer = [];
                }
            }
        }
        if ($current !== null && trim(implode("\n", $buffer)) !== '') {
            $sections[$current] = trim(implode("\n", $buffer));
        }
        // Also index the raw headings so summary() can find explicit sections.
        return $sections;
    }

    private static function normalize(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\xc2\xa0", "\x00"], ["\n", "\n", ' ', ''], $text);
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/ *\n */u', "\n", $text) ?? $text;
        $text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text;
        return trim($text);
    }
}
