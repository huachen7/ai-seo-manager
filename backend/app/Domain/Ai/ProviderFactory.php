<?php

declare(strict_types=1);

namespace App\Domain\Ai;

use App\Domain\Ai\Providers\AIProviderInterface;
use App\Domain\Ai\Providers\ClaudeProvider;
use App\Domain\Ai\Providers\DemoProvider;
use App\Domain\Ai\Providers\GeminiProvider;
use App\Domain\Ai\Providers\OpenAiCompatibleProvider;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Support\ApiException;

final class ProviderFactory
{
    public function forModel(AiModel $model): AIProviderInterface
    {
        $provider = $model->provider ?? AiProvider::query()->findOrFail($model->provider_id);

        return $this->forProvider($provider);
    }

    public function forProvider(AiProvider $provider): AIProviderInterface
    {
        $driver = strtolower($provider->driver);
        if (in_array($driver, ['ollama', 'llama.cpp', 'llamacpp', 'local'], true)) {
            throw new ApiException('local_model_forbidden', '不支持本地模型或本地推理服务', 422);
        }
        if ($provider->is_demo || $driver === 'demo') {
            return new DemoProvider;
        }

        return match ($driver) {
            'anthropic', 'claude' => new ClaudeProvider($provider),
            'gemini', 'google' => new GeminiProvider($provider),
            default => new OpenAiCompatibleProvider($provider),
        };
    }
}
