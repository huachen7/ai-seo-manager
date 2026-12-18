<?php

declare(strict_types=1);

namespace App\Domain\Ai\Providers;

use App\Models\AiProvider;
use App\Support\ApiException;
use Illuminate\Support\Facades\Http;

final class OpenAiCompatibleProvider implements AIProviderInterface
{
    public function __construct(private readonly AiProvider $provider) {}

    public function chat(array $messages, array $options = []): array
    {
        $key = (string) $this->provider->api_key;
        if ($key === '') {
            throw new ApiException('ai_not_configured', '供应商没有 API Key');
        }
        $base = rtrim((string) ($this->provider->base_url ?: 'https://api.openai.com/v1'), '/');
        $response = Http::withToken($key)
            ->timeout((int) $this->provider->timeout_seconds)
            ->post($base.'/chat/completions', [
                'model' => $options['model'] ?? 'gpt-4o-mini',
                'messages' => $messages,
                'response_format' => ['type' => 'json_object'],
            ]);
        if (! $response->successful()) {
            throw new ApiException('ai_provider_error', 'AI 供应商请求失败', 502, ['status' => $response->status()]);
        }
        $usage = $response->json('usage') ?? [];

        return [
            'content' => (string) $response->json('choices.0.message.content'),
            'usage' => [
                'input_tokens' => (int) ($usage['prompt_tokens'] ?? 0),
                'output_tokens' => (int) ($usage['completion_tokens'] ?? 0),
                'cached_tokens' => (int) ($usage['prompt_tokens_details']['cached_tokens'] ?? 0),
            ],
            'model' => (string) ($options['model'] ?? ''),
            'demo' => false,
        ];
    }

    public function testConnection(): array
    {
        return ['ok' => $this->provider->api_key !== null && $this->provider->api_key !== '', 'demo' => false];
    }
}
