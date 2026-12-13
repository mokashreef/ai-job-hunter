<?php
declare(strict_types=1);

namespace App\Services\AI;

use App\Core\Config;
use App\Core\Crypto;
use App\Core\Database;
use App\Core\Logger;
use App\Core\RateLimiter;

final class AiManager
{
    /** Test seam: replace the HTTP client with a deterministic fake. */
    private static ?ProviderInterface $providerOverride = null;

    public static function setProviderOverride(?ProviderInterface $provider): void
    {
        self::$providerOverride = $provider;
    }

    /** @return array<string,mixed> */
    public static function settings(int $userId): array
    {
        $row = Database::first('SELECT * FROM user_ai_settings WHERE user_id = ? LIMIT 1', [$userId]);
        if (!$row) {
            $row = [
                'user_id' => $userId,
                'enabled' => 0,
                'provider_slug' => 'local',
                'base_url' => null,
                'model' => null,
                'api_key_encrypted' => null,
                'consent_share_data' => 0,
            ];
        }
        return $row;
    }

    public static function isCloudEnabled(int $userId): bool
    {
        $settings = self::settings($userId);
        return (int) ($settings['enabled'] ?? 0) === 1
            && (string) ($settings['provider_slug'] ?? 'local') !== 'local'
            && !empty($settings['api_key_encrypted'])
            && (int) ($settings['consent_share_data'] ?? 0) === 1;
    }

    /** @return array<int,array<string,mixed>> */
    public static function providers(): array
    {
        return Database::select('SELECT * FROM ai_providers WHERE enabled = 1 ORDER BY id ASC');
    }

    public static function provider(string $slug): ?array
    {
        return Database::first('SELECT * FROM ai_providers WHERE slug = ? LIMIT 1', [$slug]);
    }

    /**
     * Run a chat completion using the user's own credentials. Never throws;
     * callers always fall back to local generation on failure.
     * @param array<int,array{role:string,content:string}> $messages
     * @return array{ok:bool,content:string,error:?string,provider:?string,model:?string}
     */
    public static function chat(int $userId, array $messages, array $options = []): array
    {
        $settings = self::settings($userId);
        $slug = (string) ($settings['provider_slug'] ?? 'local');
        if ((int) ($settings['enabled'] ?? 0) !== 1 || $slug === 'local') {
            return ['ok' => false, 'content' => '', 'error' => 'ai.not_configured', 'provider' => null, 'model' => null];
        }
        if ((int) ($settings['consent_share_data'] ?? 0) !== 1) {
            return ['ok' => false, 'content' => '', 'error' => 'ai.consent_required', 'provider' => null, 'model' => null];
        }
        $provider = self::provider($slug);
        if (!$provider) {
            return ['ok' => false, 'content' => '', 'error' => 'ai.unknown_provider', 'provider' => $slug, 'model' => null];
        }
        $baseUrl = trim((string) ($settings['base_url'] ?? '')) ?: (string) ($provider['base_url'] ?? '');
        $model = trim((string) ($settings['model'] ?? '')) ?: (string) ($provider['default_model'] ?? '');
        $key = Crypto::decrypt((string) ($settings['api_key_encrypted'] ?? ''));
        if ($baseUrl === '' || $model === '') {
            return ['ok' => false, 'content' => '', 'error' => 'ai.missing_endpoint', 'provider' => $slug, 'model' => null];
        }
        if ($key === null || $key === '') {
            return ['ok' => false, 'content' => '', 'error' => 'ai.missing_key', 'provider' => $slug, 'model' => null];
        }

        $limit = RateLimiter::hit('ai:' . $userId, 30, 3600);
        if (!$limit['allowed']) {
            return ['ok' => false, 'content' => '', 'error' => 'ai.rate_limited', 'provider' => $slug, 'model' => null];
        }

        $timeout = (int) Config::get('ai.timeout', 60);
        $client = self::$providerOverride ?? new OpenAiCompatibleProvider($baseUrl, $key, $model, $timeout);
        $result = $client->chat($messages, $options + ['model' => $model]);
        if (!$result['ok']) {
            Logger::warning('AI completion failed', ['provider' => $slug, 'model' => $model, 'status' => $result['status'], 'error' => $result['error']]);
        }
        return [
            'ok'       => $result['ok'],
            'content'  => $result['content'],
            'error'    => $result['error'],
            'provider' => $slug,
            'model'    => $model,
        ];
    }

    public static function test(int $userId): array
    {
        $result = self::chat($userId, [
            ['role' => 'system', 'content' => 'You are a connection test. Reply with the single word: OK'],
            ['role' => 'user', 'content' => 'Connection test'],
        ], ['max_tokens' => 10, 'temperature' => 0]);
        try {
            Database::update('user_ai_settings', [
                'last_test_at' => now(),
                'last_test_status' => $result['ok'] ? 'ok' : mb_substr((string) $result['error'], 0, 30),
                'updated_at' => now(),
            ], 'user_id = ?', [$userId]);
        } catch (\Throwable) {
            // ignore
        }
        return $result;
    }
}
