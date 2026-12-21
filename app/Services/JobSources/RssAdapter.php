<?php
declare(strict_types=1);

namespace App\Services\JobSources;

use App\Core\Http;
use App\Support\Skills;
use App\Support\Text;

/**
 * Generic RSS 2.0 / Atom feed adapter for remote job boards.
 * Feed URLs are configured per source row; XML parsing never touches the network.
 */
final class RssAdapter extends AbstractAdapter
{
    private const NS_CONTENT = 'http://purl.org/rss/1.0/modules/content/';
    private const NS_DC = 'http://purl.org/dc/elements/1.1/';
    private const NS_ATOM = 'http://www.w3.org/2005/Atom';

    public function getSourceName(): string
    {
        return 'RSS feed';
    }

    public function fetchJobs(array $config = []): array
    {
        $url = trim((string) ($config['url'] ?? ''));
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            throw new SourceException('No valid RSS feed URL configured.');
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new SourceException('RSS feed URL must use http or https.');
        }
        $response = Http::get($url, ['Accept: application/rss+xml, application/atom+xml, application/xml, text/xml, */*'], 30);
        if (!$response['ok'] || trim((string) $response['body']) === '') {
            throw new SourceException('RSS request failed: ' . ($response['error'] ?? 'empty response'));
        }
        return self::parseFeed((string) $response['body'], max(1, min(200, (int) ($config['limit'] ?? 100))));
    }

    /**
     * Parse RSS items or Atom entries into raw rows. Returns [] on malformed XML.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function parseFeed(string $xml, int $limit = 100): array
    {
        $previous = libxml_use_internal_errors(true);
        try {
            $doc = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        if ($doc === false) {
            return [];
        }

        $isFeed = $doc->getName() === 'feed';
        $items = $isFeed ? $doc->entry : ($doc->channel->item ?? null);
        if ($items === null) {
            return [];
        }
        $out = [];
        foreach ($items as $item) {
            if (count($out) >= $limit) {
                break;
            }
            $isAtom = $item->getName() === 'entry';
            $title = trim((string) ($isAtom ? $item->title : $item->title));
            $link = '';
            if ($isAtom) {
                foreach ($item->link as $linkNode) {
                    $href = (string) ($linkNode['href'] ?? '');
                    $rel = (string) ($linkNode['rel'] ?? 'alternate');
                    if ($href !== '' && ($rel === '' || $rel === 'alternate')) {
                        $link = $href;
                        break;
                    }
                }
            } else {
                $link = trim((string) $item->link);
            }
            $description = $isAtom
                ? (string) ($item->content ?? ($item->summary ?? ''))
                : (string) $item->description;
            if (!$isAtom) {
                $encoded = $item->children(self::NS_CONTENT)->encoded;
                if ($encoded !== null && trim((string) $encoded) !== '') {
                    $description = (string) $encoded;
                }
            }
            $dc = $item->children(self::NS_DC);
            $author = trim((string) ($item->author ?? ($dc->creator ?? '')));
            if ($author === '' && $isAtom && isset($item->author->name)) {
                $author = trim((string) $item->author->name);
            }
            $categories = [];
            if ($isAtom) {
                foreach ($item->category as $category) {
                    $term = trim((string) ($category['term'] ?? ''));
                    if ($term !== '') {
                        $categories[] = $term;
                    }
                }
            } else {
                foreach ($item->category as $category) {
                    $term = trim((string) $category);
                    if ($term !== '') {
                        $categories[] = $term;
                    }
                }
            }
            $date = $isAtom
                ? (string) ($item->published ?? ($item->updated ?? ''))
                : (string) ($item->pubDate ?? '');
            $region = trim((string) ($item->region ?? ''));
            $country = trim((string) ($item->country ?? ''));
            if ($title === '' && $link === '') {
                continue;
            }
            $guid = $isAtom ? (string) ($item->id ?? '') : (string) ($item->guid ?? '');
            $out[] = [
                'title'       => $title,
                'link'        => $link,
                'guid'        => $guid !== '' ? $guid : $link,
                'description' => trim($description),
                'author'      => $author,
                'pubDate'     => trim($date),
                'region'      => $region !== '' ? $region : $country,
                'category'    => $categories,
            ];
        }
        return $out;
    }

    public function normalizeJob(array $raw): ?array
    {
        $url = trim((string) ($raw['link'] ?? ''));
        $title = Text::inline((string) ($raw['title'] ?? ''), 255);
        if ($title === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }
        $company = Text::inline((string) ($raw['company'] ?? ''), 190);
        if ($company === '' && preg_match('/^(.{2,80}?)\s*[:\-–—]\s+(.+)$/u', $title, $m) === 1) {
            $company = Text::inline($m[1], 190);
            $title = Text::inline($m[2], 255);
        }
        if ($company === '') {
            $company = Text::inline((string) ($raw['author'] ?? ''), 190);
        }
        if ($company === '') {
            $host = (string) parse_url($url, PHP_URL_HOST);
            $host = preg_replace('/^www\./i', '', $host) ?? $host;
            $company = Skills::titleCase(str_replace(['.', '-', '_'], ' ', $host));
        }
        if ($company === '' || $title === '') {
            return null;
        }

        $description = (string) ($raw['description'] ?? '');
        $externalId = (string) ($raw['guid'] ?? $url);
        $job = $this->baseJob($externalId !== '' ? $externalId : $url, $title, $company, $url, $description);

        $location = trim((string) ($raw['region'] ?? ''));
        if ($location !== '') {
            $job['location'] = mb_substr($location, 0, 255);
            $job['country'] = $this->detectCountry($location);
            if (!preg_match('/\b(?:worldwide|anywhere|global|all)\b/iu', $location)) {
                $job['location_scope'] = mb_substr($location, 0, 120);
                $job['eligibility_json'] = $this->restrictionPayload([$location]);
            }
        }
        $remote = $this->normalizeRemote($title . ' ' . $location, $location);
        $job['is_remote'] = $remote !== 'unknown' ? $remote : 'remote';
        $job['employment_type'] = $this->normalizeEmploymentType((string) ($raw['employment_type'] ?? $title));
        $job['experience_level'] = $this->normalizeLevel($title);
        $job['published_at'] = $this->normalizeDate($raw['pubDate'] ?? null);

        $tags = array_values(array_filter(array_map('strval', (array) ($raw['category'] ?? []))));
        $job['category'] = isset($tags[0]) ? mb_substr($tags[0], 0, 120) : null;
        $job['tags'] = $tags;
        $job['required_skills'] = Skills::normalizeList(array_merge((array) $job['required_skills'], $tags));

        [$min, $max, $currency] = $this->parseSalary($raw['salary'] ?? null);
        $job['salary_min'] = $min;
        $job['salary_max'] = $max;
        $job['salary_currency'] = $currency;
        if ($min !== null || $max !== null) {
            $job['salary_period'] = 'year';
        }

        $application = $this->detectApplication($description, $url);
        $job['application_method'] = $application['method'];
        $job['application_email'] = $application['email'];

        return $job;
    }
}
