<?php
declare(strict_types=1);

namespace App\Core;

final class Http
{
    public const USER_AGENT = 'AIJobHunter/1.0 (+https://code-elta6ur.net; job discovery bot)';

    /**
     * @param array{headers?:array, body?:?string, timeout?:int, max_bytes?:int, follow?:bool} $options
     * @return array{ok:bool,status:int,body:string,json:mixed,error:?string,headers:array}
     */
    public static function request(string $method, string $url, array $options = []): array
    {
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return self::failure('Invalid URL');
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return self::failure('Unsupported URL scheme');
        }

        $ch = curl_init($url);
        $headers = $options['headers'] ?? [];
        $timeout = (int) ($options['timeout'] ?? 20);
        $body = $options['body'] ?? null;
        $maxBytes = (int) ($options['max_bytes'] ?? 8 * 1024 * 1024);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => (bool) ($options['follow'] ?? true),
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_USERAGENT      => self::USER_AGENT,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_ENCODING       => '',
            CURLOPT_HTTPHEADER     => array_merge(['Accept: application/json, text/plain, */*'], array_values($headers)),
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
            CURLOPT_NOBODY         => strtoupper($method) === 'HEAD',
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        if (defined('CURLOPT_MAXFILESIZE')) {
            curl_setopt($ch, CURLOPT_MAXFILESIZE, $maxBytes);
        }
        // Shared hosts sometimes ship without a CA bundle in php.ini. Allow a
        // bundled bundle in storage/ (or CURL_CA_BUNDLE) without disabling TLS.
        $caBundle = getenv('CURL_CA_BUNDLE') ?: '';
        if ($caBundle === '' && defined('STORAGE_PATH') && is_file(STORAGE_PATH . '/cacert.pem')) {
            $caBundle = STORAGE_PATH . '/cacert.pem';
        }
        if ($caBundle !== '' && is_file($caBundle)) {
            curl_setopt($ch, CURLOPT_CAINFO, $caBundle);
        }

        $responseBody = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = $errno !== 0 ? curl_error($ch) : null;
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);

        if ($errno !== 0 || !is_string($responseBody)) {
            return self::failure($error ?? 'Request failed', $status);
        }
        if (strlen($responseBody) > $maxBytes) {
            return self::failure('Response too large', $status);
        }

        $json = null;
        if (str_contains($contentType, 'json') || str_starts_with(ltrim($responseBody), '{') || str_starts_with(ltrim($responseBody), '[')) {
            $decoded = json_decode($responseBody, true);
            if (is_array($decoded)) {
                $json = $decoded;
            }
        }

        return [
            'ok'      => $status >= 200 && $status < 300,
            'status'  => $status,
            'body'    => $responseBody,
            'json'    => $json,
            'error'   => $status >= 400 ? 'HTTP ' . $status : null,
            'headers' => ['content_type' => $contentType],
        ];
    }

    /** @return array{ok:bool,status:int,body:string,json:mixed,error:?string,headers:array} */
    public static function get(string $url, array $headers = [], int $timeout = 20): array
    {
        return self::request('GET', $url, ['headers' => $headers, 'timeout' => $timeout]);
    }

    /** @return array{ok:bool,status:int,body:string,json:mixed,error:?string,headers:array} */
    public static function getJson(string $url, array $headers = [], int $timeout = 25): array
    {
        return self::request('GET', $url, ['headers' => array_merge(['Accept: application/json'], $headers), 'timeout' => $timeout]);
    }

    /** @return array{ok:bool,status:int,body:string,json:mixed,error:?string,headers:array} */
    public static function postJson(string $url, array $payload, array $headers = [], int $timeout = 45): array
    {
        return self::request('POST', $url, [
            'headers' => array_merge(['Content-Type: application/json', 'Accept: application/json'], $headers),
            'body'    => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'timeout' => $timeout,
            'follow'  => false,
        ]);
    }

    /** @return array{ok:bool,status:int,body:string,json:mixed,error:?string,headers:array} */
    public static function head(string $url, int $timeout = 10): array
    {
        return self::request('HEAD', $url, ['timeout' => $timeout, 'follow' => true]);
    }

    private static function failure(string $error, int $status = 0): array
    {
        return ['ok' => false, 'status' => $status, 'body' => '', 'json' => null, 'error' => $error, 'headers' => []];
    }
}
