<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Public RSS 2.0 job feed builder with strict XML escaping.
 */
final class JobFeed
{
    /**
     * @param array<int,array<string,mixed>> $jobs
     */
    public static function rss(array $jobs, string $baseUrl, string $title, string $description, string $language = 'en'): string
    {
        $base = rtrim($baseUrl, '/');
        $self = $base . '/jobs.rss';
        $language = preg_replace('/[^a-zA-Z-]/', '', $language) ?: 'en';
        $lastBuild = gmdate('D, d M Y H:i:s', time()) . ' GMT';

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">' . "\n";
        $xml .= "  <channel>\n";
        $xml .= '    <title>' . self::esc($title) . "</title>\n";
        $xml .= '    <link>' . self::esc($base . '/jobs') . "</link>\n";
        $xml .= '    <atom:link href="' . self::esc($self) . '" rel="self" type="application/rss+xml" />' . "\n";
        $xml .= '    <description>' . self::esc($description) . "</description>\n";
        $xml .= '    <language>' . self::esc($language) . "</language>\n";
        $xml .= '    <lastBuildDate>' . self::esc($lastBuild) . "</lastBuildDate>\n";

        foreach ($jobs as $job) {
            $id = (int) ($job['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $jobTitle = trim((string) ($job['title'] ?? ''));
            $company = trim((string) ($job['company'] ?? ''));
            if ($company !== '') {
                $jobTitle = $jobTitle !== '' ? $jobTitle . ' — ' . $company : $company;
            }
            $link = $base . '/jobs/' . $id;
            $plain = Text::cleanHtml((string) ($job['description'] ?? ''), 1200);
            if ($plain === '') {
                $plain = $company;
            }
            if (mb_strlen($plain) > 320) {
                $plain = rtrim(mb_substr($plain, 0, 319)) . '…';
            }
            $date = $job['published_at'] ?? ($job['collected_at'] ?? null);
            $ts = is_string($date) && trim($date) !== '' ? strtotime(trim($date) . ' UTC') : false;
            $pubDate = gmdate('D, d M Y H:i:s', $ts !== false && $ts > 0 ? $ts : time()) . ' GMT';

            $categories = [];
            $category = trim((string) ($job['category'] ?? ''));
            if ($category !== '') {
                $categories[] = $category;
            }
            foreach (json_list($job['tags'] ?? null) as $tag) {
                $tag = trim((string) (is_array($tag) ? ($tag['name'] ?? '') : $tag));
                if ($tag !== '' && !in_array($tag, $categories, true)) {
                    $categories[] = $tag;
                }
                if (count($categories) >= 5) {
                    break;
                }
            }

            $xml .= "    <item>\n";
            $xml .= '      <title>' . self::esc($jobTitle) . "</title>\n";
            $xml .= '      <link>' . self::esc($link) . "</link>\n";
            $xml .= '      <guid isPermaLink="true">' . self::esc($link) . "</guid>\n";
            $xml .= '      <pubDate>' . self::esc($pubDate) . "</pubDate>\n";
            $xml .= '      <description>' . self::esc($plain) . "</description>\n";
            foreach ($categories as $itemCategory) {
                $xml .= '      <category>' . self::esc($itemCategory) . "</category>\n";
            }
            $xml .= "    </item>\n";
        }

        $xml .= "  </channel>\n</rss>\n";
        return $xml;
    }

    private static function esc(string $value): string
    {
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value) ?? $value;
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
