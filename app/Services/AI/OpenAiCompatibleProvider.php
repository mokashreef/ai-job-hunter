<?php
declare(strict_types=1);

namespace App\Services\AI;

use App\Core\Http;

final class OpenAiCompatibleProvider implements ProviderInterface
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiKey,
        private readonly string $model,
        private readonly int $timeout = 60
    ) {
    }

    public function name(): string
    {
        return 'openai-compatible';
    }

    public function chat(array $messages, array $options = []): array
    {
        $base = rtrim($this->baseUrl, '/');
        if (!str_ends_with($base, '/chat/completions')) {
            $base .= '/chat/completions';
        }
        $payload = [
            'model'       => $options['model'] ?? $this->model,
            'messages'    => array_values($messages),
            'temperature' => (float) ($options['temperature'] ?? 0.3),
            'max_tokens'  => (int) ($options['max_tokens'] ?? 1400),
            'stream'      => false,
        ];
        $response = Http::postJson($base, $payload, [
            'Authorization: Bearer ' . $this->apiKey,
            'HTTP-Referer: ' . (string) \App\Core\Config::get('app.url', 'https://localhost'),
            'X-Title: AI Job Hunter',
        ], $this->timeout);

        if ($response['json'] === null) {
            $error = $response['error'] ?? 'Empty response from AI provider';
            if ($response['status'] === 401) {
                $error = 'Unauthorized (401): the API key was rejected by the provider.';
            } elseif ($response['status'] === 429) {
                $error = 'Rate limited (429): the provider quota or free tier limit was reached.';
            } elseif ($response['status'] >= 500) {
                $error = 'Provider error (' . $response['status'] . '). Try again later.';
            }
            return ['ok' => false, 'content' => '', 'error' => $error, 'status' => $response['status'], 'raw' => mb_substr($response['body'], 0, 2000)];
        }
        if (isset($response['json']['error'])) {
            $message = is_array($response['json']['error']) ? (string) ($response['json']['error']['message'] ?? 'Provider error') : (string) $response['json']['error'];
            return ['ok' => false, 'content' => '', 'error' => $message, 'status' => $response['status'], 'raw' => mb_substr($response['body'], 0, 2000)];
        }
        $content = (string) ($response['json']['choices'][0]['message']['content'] ?? '');
        if (trim($content) === '') {
            return ['ok' => false, 'content' => '', 'error' => 'The provider returned an empty completion.', 'status' => $response['status'], 'raw' => mb_substr($response['body'], 0, 2000)];
        }
        return ['ok' => true, 'content' => $content, 'error' => null, 'status' => $response['status'], 'raw' => ''];
    }
}
