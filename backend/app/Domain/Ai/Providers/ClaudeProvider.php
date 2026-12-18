<?php

declare(strict_types=1);

namespace App\Domain\Ai\Providers;

use App\Models\AiProvider;
use App\Support\ApiException;
use Illuminate\Support\Facades\Http;

final class ClaudeProvider implements AIProviderInterface
{
    public function __construct(private readonly AiProvider $provider) {}

    public function chat(array $messages, array $options = []): array
    {
        $key = (string) $this->provider->api_key;
        if ($key === '') {
            throw new ApiException('ai_not_configured', 'Anthropic 没有 API Key');
        }
        $system = '';
        $turns = [];
        foreach ($messages as $message) {
            if (($message['role'] ?? '') === 'system') {
                $system .= $message['content']."\n";
                continue;
            }
            $turns[] = ['role' => $message['role'], 'content' => $message['content']];
        }
        $response = Http::withHeaders([
            'x-api-key' => $key,
            'anthropic-version' => '2023-06-01',
        ])->timeout((int) $this->provider->timeout_seconds)
            ->post('https://api.anthropic.com/v1/messages', [
                'model' => $options['model'] ?? 'claude-3-5-haiku-latest',
                'max_tokens' => 2000,
                'system' => $system,
                'messages' => $turns,
            ]);
        if (! $response->successful()) {
            throw new ApiException('ai_provider_error', 'Claude 请求失败', 502);
        }

        return [
            'content' => (string) $response->json('content.0.text'),
            'usage' => [
                'input_tokens' => (int) $response->json('usage.input_tokens'),
                'output_tokens' => (int) $response->json('usage.output_tokens'),
                'cached_tokens' => 0,
            ],
            'model' => (string) ($options['model'] ?? ''),
            'demo' => false,
        ];
    }

    public function testConnection(): array
    {
        return ['ok' => $this->provider->api_key !== null && $this->provider->api_key !== ''];
    }
}
