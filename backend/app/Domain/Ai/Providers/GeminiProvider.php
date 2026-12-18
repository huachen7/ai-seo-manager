<?php

declare(strict_types=1);

namespace App\Domain\Ai\Providers;

use App\Models\AiProvider;
use App\Support\ApiException;
use Illuminate\Support\Facades\Http;

final class GeminiProvider implements AIProviderInterface
{
    public function __construct(private readonly AiProvider $provider) {}

    public function chat(array $messages, array $options = []): array
    {
        $key = (string) $this->provider->api_key;
        if ($key === '') {
            throw new ApiException('ai_not_configured', 'Gemini 没有 API Key');
        }
        $model = $options['model'] ?? 'gemini-2.0-flash';
        $text = '';
        foreach ($messages as $message) {
            $text .= strtoupper((string) $message['role']).":\n".$message['content']."\n";
        }
        $response = Http::timeout((int) $this->provider->timeout_seconds)
            ->post('https://generativelanguage.googleapis.com/v1beta/models/'.$model.':generateContent?key='.$key, [
                'contents' => [['parts' => [['text' => $text]]]],
            ]);
        if (! $response->successful()) {
            throw new ApiException('ai_provider_error', 'Gemini 请求失败', 502);
        }
        $content = (string) $response->json('candidates.0.content.parts.0.text');

        return [
            'content' => $content,
            'usage' => [
                'input_tokens' => (int) $response->json('usageMetadata.promptTokenCount'),
                'output_tokens' => (int) $response->json('usageMetadata.candidatesTokenCount'),
                'cached_tokens' => 0,
            ],
            'model' => (string) $model,
            'demo' => false,
        ];
    }

    public function testConnection(): array
    {
        return ['ok' => $this->provider->api_key !== null && $this->provider->api_key !== ''];
    }
}
