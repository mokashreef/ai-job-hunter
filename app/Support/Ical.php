<?php
declare(strict_types=1);

namespace App\Support;

final class Ical
{
    /**
     * Escape text content for RFC 5545 TEXT properties.
     */
    public static function escape(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        return str_replace(
            ['\\', ';', ',', "\n"],
            ['\\\\', '\\;', '\\,', '\\n'],
            $text
        );
    }

    /**
     * Fold a content line at 75 octets without splitting a UTF-8 character.
     * Continuation lines start with a single space, which counts toward 75.
     */
    public static function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }
        $chars = preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY);
        if ($chars === false) {
            return $line;
        }
        $out = '';
        $current = '';
        $limit = 75;
        foreach ($chars as $char) {
            if (strlen($current) + strlen($char) > $limit) {
                $out .= $current . "\r\n ";
                $current = '';
                $limit = 74;
            }
            $current .= $char;
        }
        return $out . $current;
    }

    /**
     * Build a calendar with all-day events.
     *
     * @param array<int, array{uid:string,date:string,summary:string,description?:string,url?:string}> $events
     */
    public static function build(array $events, string $calendarName, ?int $now = null): string
    {
        $now ??= time();
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//AI Job Hunter//Follow-ups//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:' . self::escape($calendarName),
        ];
        foreach ($events as $event) {
            $timestamp = strtotime((string) ($event['date'] ?? '') . ' UTC');
            if ($timestamp === false) {
                continue;
            }
            $day = gmdate('Ymd', $timestamp);
            $next = gmdate('Ymd', $timestamp + 86400);
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:' . self::escape((string) ($event['uid'] ?? 'event-' . $day));
            $lines[] = 'DTSTAMP:' . gmdate('Ymd\THis\Z', $now);
            $lines[] = 'DTSTART;VALUE=DATE:' . $day;
            $lines[] = 'DTEND;VALUE=DATE:' . $next;
            $lines[] = 'SUMMARY:' . self::escape((string) ($event['summary'] ?? ''));
            if (!empty($event['description'])) {
                $lines[] = 'DESCRIPTION:' . self::escape((string) $event['description']);
            }
            // URL is emitted unescaped (RFC 5545 URI value), so only a clean
            // http(s) URL may pass: a CR/LF in it would inject arbitrary
            // calendar lines (extra VEVENTs) into the export.
            $url = trim((string) ($event['url'] ?? ''));
            if ($url !== '' && preg_match('#^https?://[^\s\x00-\x1F\x7F]+$#i', $url) === 1) {
                $lines[] = 'URL:' . $url;
            }
            $lines[] = 'END:VEVENT';
        }
        $lines[] = 'END:VCALENDAR';
        return implode("\r\n", array_map([self::class, 'fold'], $lines)) . "\r\n";
    }
}
