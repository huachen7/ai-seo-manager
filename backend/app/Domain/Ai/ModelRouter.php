<?php

declare(strict_types=1);

namespace App\Domain\Ai;

use App\Support\ApiException;

final class ModelRouter
{
    /**
     * @param list<array<string, mixed>> $models
     * @param array<string, mixed> $task
     * @return array<string, mixed>
     */
    public function route(array $models, array $task): array
    {
        $requiresJson = (bool) ($task['requires_json'] ?? true);
        $requiresTools = (bool) ($task['requires_tools'] ?? false);
        $minContext = (int) ($task['min_context'] ?? 0);
        $estimateTokens = (int) ($task['estimated_input_tokens'] ?? 0);
        $ceilingCents = (int) ($task['ceiling_cents'] ?? 0);
        $excludeIds = array_map('intval', $task['exclude_model_ids'] ?? []);
        $preferDifferentFrom = isset($task['prefer_different_from']) ? (int) $task['prefer_different_from'] : null;

        $rejected = [];
        $eligible = [];
        foreach ($models as $model) {
            $id = (int) ($model['id'] ?? 0);
            $reason = $this->rejectReason($model, $requiresJson, $requiresTools, $minContext, $excludeIds);
            if ($reason !== null) {
                $rejected[] = [
                    'model_id' => $id,
                    'model' => $model['model_name'] ?? '',
                    'reason' => $reason,
                ];
                continue;
            }
            $cost = $this->estimateCostCents($model, $estimateTokens, (int) ($task['max_output_tokens'] ?? 800));
            $model['estimated_cost_cents'] = $cost;
            $model['estimated_input_tokens'] = $estimateTokens;
            $eligible[] = $model;
        }

        if ($eligible === []) {
            throw new ApiException('model_capability_mismatch', '没有满足能力要求的可用模型', 409, [
                'rejected' => $rejected,
            ]);
        }

        usort($eligible, function (array $a, array $b) use ($preferDifferentFrom): int {
            $aDiff = $preferDifferentFrom !== null && (int) $a['id'] !== $preferDifferentFrom ? 0 : 1;
            $bDiff = $preferDifferentFrom !== null && (int) $b['id'] !== $preferDifferentFrom ? 0 : 1;
            if ($aDiff !== $bDiff) {
                return $aDiff <=> $bDiff;
            }
            $aDemo = ! empty($a['is_demo']) ? 1 : 0;
            $bDemo = ! empty($b['is_demo']) ? 1 : 0;
            if ($aDemo !== $bDemo) {
                return $aDemo <=> $bDemo;
            }

            return ((int) $a['estimated_cost_cents']) <=> ((int) $b['estimated_cost_cents']);
        });

        $affordable = array_values(array_filter(
            $eligible,
            fn (array $model) => $ceilingCents <= 0 || (int) $model['estimated_cost_cents'] <= $ceilingCents
        ));
        if ($affordable === []) {
            throw new ApiException('budget_exceeded', '预估费用超过本次可预留上限，未发起调用', 409, [
                'rejected' => $rejected,
                'ceiling_cents' => $ceilingCents,
            ]);
        }

        $selected = $affordable[0];

        return [
            'selected_model_id' => (int) $selected['id'],
            'selected_provider_id' => (int) ($selected['provider_id'] ?? 0),
            'selected_model' => $selected['model_name'] ?? '',
            'is_demo' => (bool) ($selected['is_demo'] ?? false),
            'complexity_score' => (int) ($task['complexity_score'] ?? 1),
            'estimated_input_tokens' => $estimateTokens,
            'estimated_cost_cents' => (int) $selected['estimated_cost_cents'],
            'rejected_candidates' => $rejected,
            'reason' => ! empty($selected['is_demo'])
                ? '未配置可用的真实供应商密钥，路由到已标注的演示模型'
                : '按能力、健康状态与预估成本选择',
            'model' => $selected,
        ];
    }

    public static function estimateTokens(string $text): int
    {
        $length = mb_strlen($text);

        return max(1, (int) ceil($length / 4));
    }

    /** @param array<string, mixed> $model */
    private function rejectReason(array $model, bool $requiresJson, bool $requiresTools, int $minContext, array $excludeIds): ?string
    {
        if (empty($model['enabled'])) {
            return 'disabled';
        }
        if (isset($model['provider_enabled']) && $model['provider_enabled'] === false) {
            return 'provider_disabled';
        }
        if (($model['health'] ?? 'healthy') === 'open') {
            return 'provider_unhealthy';
        }
        if (in_array((int) ($model['id'] ?? 0), $excludeIds, true)) {
            return 'excluded';
        }
        if ($requiresJson && empty($model['supports_json'])) {
            return 'missing_json';
        }
        if ($requiresJson && empty($model['verified_capabilities']) && empty($model['is_demo'])) {
            return 'capabilities_unverified';
        }
        if ($requiresTools && empty($model['supports_tools'])) {
            return 'missing_tools';
        }
        if ($minContext > 0 && (int) ($model['context_limit'] ?? 0) < $minContext) {
            return 'context_too_small';
        }

        return null;
    }

    /** @param array<string, mixed> $model */
    private function estimateCostCents(array $model, int $inputTokens, int $outputTokens): int
    {
        $inPrice = (float) ($model['input_price_per_mtok'] ?? 0);
        $outPrice = (float) ($model['output_price_per_mtok'] ?? 0);
        $dollars = ($inputTokens / 1_000_000) * $inPrice + ($outputTokens / 1_000_000) * $outPrice;

        return max(1, (int) ceil($dollars * 100));
    }
}
