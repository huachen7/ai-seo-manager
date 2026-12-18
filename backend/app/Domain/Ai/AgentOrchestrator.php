<?php

declare(strict_types=1);

namespace App\Domain\Ai;

use App\Domain\Content\ContentReviewService;
use App\Domain\Tasks\TaskService;
use App\Models\AiAgent;
use App\Models\AiBudget;
use App\Models\AiBudgetReservation;
use App\Models\AiModel;
use App\Models\AiTrace;
use App\Models\AiTraceStep;
use App\Models\AiUsageRecord;
use App\Models\Site;
use App\Models\StrategyMemory;
use App\Support\ApiException;
use Illuminate\Support\Str;

final class AgentOrchestrator
{
    public function __construct(
        private readonly ModelRouter $router,
        private readonly BudgetGuardian $budget,
        private readonly ResponseValidator $validator,
        private readonly ProviderFactory $providers,
        private readonly TaskService $tasks,
        private readonly ContentReviewService $reviews,
    ) {}

    /** @param array<string, mixed> $input */
    public function run(Site $site, string $role, string $priority, array $input, string $trigger, ?int $userId = null): AiTrace
    {
        $agent = AiAgent::query()->where('role', $role)->where('enabled', true)->first();
        if ($agent === null) {
            throw new ApiException('validation_error', '角色未启用：'.$role);
        }

        $trace = AiTrace::query()->create([
            'id' => (string) Str::uuid(),
            'site_id' => $site->id,
            'trigger_type' => $trigger,
            'priority' => $priority,
            'agent_role' => $role,
            'status' => 'running',
            'is_demo' => true,
        ]);
        $seq = 1;
        $step = function (string $type, array $payload) use (&$seq, $trace): void {
            AiTraceStep::query()->create([
                'trace_id' => $trace->id,
                'seq' => $seq++,
                'step_type' => $type,
                'payload' => $payload,
            ]);
        };

        $step('trigger', ['trigger' => $trigger, 'priority' => $priority]);
        $step('input_snapshot', [
            'site' => $site->name,
            'keys' => array_keys($input),
            'preview' => mb_substr(json_encode($input, JSON_UNESCAPED_UNICODE) ?: '', 0, 800),
            'untrusted_wrapped' => true,
        ]);
        $memories = StrategyMemory::query()->where('site_id', $site->id)->latest('id')->limit(20)->get(['memory_type', 'title']);
        $step('strategy_memory', ['count' => $memories->count(), 'items' => $memories->toArray()]);
        $step('agent', ['role' => $role, 'prompt_version' => $agent->prompt_version]);

        $exclude = [];
        if ($role === 'content_reviewer' && ! empty($input['writer_model_id'])) {
            $exclude[] = (int) $input['writer_model_id'];
        }
        $models = AiModel::query()->with('provider')->where('enabled', true)->get();
        $catalog = $models->map(function (AiModel $model) {
            return [
                'id' => $model->id,
                'provider_id' => $model->provider_id,
                'model_name' => $model->model_name,
                'enabled' => $model->enabled,
                'supports_json' => $model->supports_json,
                'supports_tools' => $model->supports_tools,
                'verified_capabilities' => $model->verified_capabilities,
                'is_demo' => $model->is_demo,
                'context_limit' => $model->context_limit,
                'input_price_per_mtok' => (float) $model->input_price_per_mtok,
                'output_price_per_mtok' => (float) $model->output_price_per_mtok,
                'health' => $model->provider?->health ?? 'healthy',
                'provider_enabled' => (bool) ($model->provider?->enabled),
            ];
        })->all();

        $prompt = $agent->system_prompt."\n".PromptGuard::wrap(
            json_encode($input, JSON_UNESCAPED_UNICODE) ?: '',
            $site->id,
            (string) ($input['url'] ?? $site->url),
        );
        $estimate = ModelRouter::estimateTokens($prompt);
        try {
            $decision = $this->router->route($catalog, [
                'requires_json' => true,
                'estimated_input_tokens' => $estimate,
                'max_output_tokens' => 800,
                'ceiling_cents' => 500,
                'exclude_model_ids' => $exclude,
                'complexity_score' => $priority === 'P0' ? 5 : 2,
                'prefer_different_from' => $input['writer_model_id'] ?? null,
            ]);
        } catch (ApiException $e) {
            $step('routing', ['status' => 'failed', 'code' => $e->errorCode]);
            $trace->forceFill(['status' => 'failed', 'error_code' => $e->errorCode])->save();
            throw $e;
        }
        $step('routing', [
            'selected_model_id' => $decision['selected_model_id'],
            'selected_model' => $decision['selected_model'],
            'estimated_cost_cents' => $decision['estimated_cost_cents'],
            'estimated_input_tokens' => $decision['estimated_input_tokens'],
            'rejected_candidates' => $decision['rejected_candidates'],
            'reason' => $decision['reason'],
            'is_demo' => $decision['is_demo'],
        ]);

        $scope = 'ai_monthly';
        $dbBudget = AiBudget::query()->firstOrCreate(
            ['site_id' => $site->id, 'scope' => $scope],
            ['limit_cents' => (int) ($site->settings?->ai_monthly_budget_cents ?? 2000)],
        );
        $this->budget->syncLimit($site->id, $scope, (int) $dbBudget->limit_cents);
        $reservationId = (string) Str::uuid();
        $ceiling = max(1, (int) $decision['estimated_cost_cents']);
        try {
            $this->budget->reserveOrFail($site->id, $scope, $ceiling, $reservationId);
        } catch (ApiException $e) {
            $step('budget_reserve', ['status' => 'rejected', 'code' => $e->errorCode, 'ceiling_cents' => $ceiling]);
            $trace->forceFill(['status' => 'failed', 'error_code' => 'budget_exceeded', 'is_demo' => $decision['is_demo']])->save();
            throw $e;
        }
        AiBudgetReservation::query()->create([
            'site_id' => $site->id,
            'scope' => $scope,
            'trace_id' => $trace->id,
            'reservation_id' => $reservationId,
            'ceiling_cents' => $ceiling,
            'status' => 'reserved',
        ]);
        $step('budget_reserve', ['status' => 'reserved', 'ceiling_cents' => $ceiling, 'reservation_id' => $reservationId]);

        $model = AiModel::query()->findOrFail($decision['selected_model_id']);
        $provider = $this->providers->forModel($model);
        $messages = [
            ['role' => 'system', 'content' => $agent->system_prompt],
            ['role' => 'user', 'content' => PromptGuard::wrap(json_encode($input, JSON_UNESCAPED_UNICODE) ?: '', $site->id, $site->url)],
        ];
        $response = null;
        $maxAttempts = 3;
        $last = null;
        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                $response = $provider->chat($messages, [
                    'agent_role' => $role,
                    'model' => $model->model_name,
                    'input' => $input,
                ]);
                $step('model_call', [
                    'attempt' => $attempt,
                    'model' => $model->model_name,
                    'demo' => (bool) ($response['demo'] ?? false),
                    'status' => 'ok',
                ]);
                break;
            } catch (ApiException $e) {
                $last = $e;
                $step('model_call', ['attempt' => $attempt, 'status' => 'error', 'code' => $e->errorCode]);
                if (in_array($e->errorCode, ['ai_not_configured', 'budget_exceeded', 'local_model_forbidden'], true) || $attempt === $maxAttempts) {
                    $this->budget->release($reservationId);
                    AiBudgetReservation::query()->where('reservation_id', $reservationId)->update(['status' => 'released', 'settled_at' => now()]);
                    $trace->forceFill(['status' => 'failed', 'error_code' => $attempt === $maxAttempts ? 'retry_limit_exceeded' : $e->errorCode])->save();
                    $step('result', ['status' => 'failed']);
                    throw new ApiException($attempt === $maxAttempts ? 'retry_limit_exceeded' : $e->errorCode, $e->getMessage(), $e->status);
                }
            }
        }
        if ($response === null) {
            throw $last ?? new ApiException('retry_limit_exceeded', 'AI 调用失败');
        }

        try {
            $valid = $this->validator->validate($role, (string) $response['content'], [$site->normalized_host]);
            $step('validation', ['status' => 'passed']);
        } catch (ApiException $e) {
            $this->budget->release($reservationId);
            AiBudgetReservation::query()->where('reservation_id', $reservationId)->update(['status' => 'released']);
            $step('validation', ['status' => 'failed', 'code' => $e->errorCode]);
            $trace->forceFill(['status' => 'failed', 'error_code' => 'schema_validation_failed'])->save();
            throw $e;
        }

        $taskIds = [];
        foreach ($valid['actions'] ?? [] as $action) {
            if (! is_array($action)) {
                continue;
            }
            try {
                $task = $this->tasks->propose($site, $action, $trace->id, $userId);
                $taskIds[] = $task->id;
            } catch (ApiException $e) {
                if ($e->errorCode === 'duplicate_strategy_suggestion') {
                    $step('task', ['status' => 'deduped', 'type' => $action['type'] ?? null]);
                    continue;
                }
                throw $e;
            }
        }
        $step('task', ['task_ids' => $taskIds]);

        $actual = max(1, (int) ceil((((int) ($response['usage']['input_tokens'] ?? 0)) + ((int) ($response['usage']['output_tokens'] ?? 0))) / 1000));
        if (! empty($response['demo'])) {
            $actual = 1;
        }
        $this->budget->settle($reservationId, $actual);
        AiBudgetReservation::query()->where('reservation_id', $reservationId)->update([
            'status' => 'settled',
            'actual_cents' => $actual,
            'settled_at' => now(),
        ]);
        $dbBudget->spent_cents = (int) $dbBudget->spent_cents + $actual;
        $dbBudget->save();
        AiUsageRecord::query()->create([
            'user_id' => $userId,
            'site_id' => $site->id,
            'agent_role' => $role,
            'provider_id' => $model->provider_id,
            'model_id' => $model->id,
            'trace_id' => $trace->id,
            'request_id' => $reservationId,
            'input_tokens' => (int) ($response['usage']['input_tokens'] ?? 0),
            'output_tokens' => (int) ($response['usage']['output_tokens'] ?? 0),
            'cached_tokens' => (int) ($response['usage']['cached_tokens'] ?? 0),
            'estimated_cost_cents' => $actual,
            'is_estimated' => true,
            'status' => 'succeeded',
            'prompt_version' => $agent->prompt_version,
            'model_snapshot' => ['model' => $model->model_name, 'demo' => (bool) ($response['demo'] ?? false)],
            'is_demo' => (bool) ($response['demo'] ?? false),
        ]);
        $step('result', [
            'status' => 'succeeded',
            'demo' => (bool) ($response['demo'] ?? false),
            'task_ids' => $taskIds,
            'applied_to_origin' => false,
        ]);
        $trace->forceFill([
            'status' => 'succeeded',
            'is_demo' => (bool) ($response['demo'] ?? false),
        ])->save();

        $trace->setAttribute('validated_output', $valid);

        return $trace;
    }
}
