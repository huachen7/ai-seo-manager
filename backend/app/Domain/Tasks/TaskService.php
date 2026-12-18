<?php

declare(strict_types=1);

namespace App\Domain\Tasks;

use App\Models\AutomationApproval;
use App\Models\AutomationTask;
use App\Models\GscSearchAnalytic;
use App\Models\Page;
use App\Models\PageLock;
use App\Models\Site;
use App\Models\StrategyMemory;
use App\Models\User;
use App\Support\ApiException;
use App\Domain\WordPress\WordPressAutomation;
use Illuminate\Support\Facades\DB;

final class TaskService
{
    public function __construct(private readonly WordPressAutomation $wordpress) {}

    public static function fingerprint(int $siteId, string $type, ?string $url, ?string $code): string
    {
        $path = strtolower(rtrim((string) (parse_url((string) $url, PHP_URL_PATH) ?: $url), '/'));

        return hash('sha256', $siteId.'|'.$type.'|'.$path.'|'.($code ?? ''));
    }

    /** @param array<string, mixed> $action */
    public function propose(Site $site, array $action, ?string $traceId, ?int $userId): AutomationTask
    {
        $type = (string) ($action['type'] ?? 'rescan');
        $url = $action['target_url'] ?? null;
        $code = $action['issue_code'] ?? null;
        $fingerprint = self::fingerprint($site->id, $type, is_string($url) ? $url : null, is_string($code) ? $code : null);

        $remembered = StrategyMemory::query()
            ->where('site_id', $site->id)
            ->where('fingerprint', $fingerprint)
            ->whereIn('memory_type', ['rejected_action', 'failed_action', 'executed_action'])
            ->exists();
        $open = AutomationTask::query()
            ->where('site_id', $site->id)
            ->where('fingerprint', $fingerprint)
            ->whereNotIn('status', ['cancelled', 'rejected', 'failed'])
            ->exists();
        if ($remembered || $open) {
            throw new ApiException('duplicate_strategy_suggestion', '相同建议已在待办、已执行或已否决记录中，未再次创建');
        }

        $risk = $this->risk($type);
        $status = $site->execution_mode === 'review' || in_array($risk, ['high', 'critical'], true)
            ? 'pending_approval'
            : 'suggested';
        if ($site->execution_mode === 'suggest' && ! in_array($risk, ['high', 'critical'], true)) {
            $status = 'suggested';
        }

        $page = is_string($url)
            ? Page::query()->where('site_id', $site->id)->where('url', $url)->first()
            : null;

        $task = AutomationTask::query()->create([
            'site_id' => $site->id,
            'page_id' => $page?->id,
            'type' => $type,
            'title' => (string) ($action['title'] ?? $this->title($type, $url)),
            'risk_level' => $risk,
            'execution_mode_required' => $risk === 'low' ? 'review' : 'review',
            'status' => $status,
            'payload' => $action,
            'trace_id' => $traceId,
            'fingerprint' => $fingerprint,
            'created_by' => $userId,
            'applied_to_origin' => false,
            'rollback_supported' => false,
            'attribution_note' => '效果观察不会把流量变化全部归因于这一次修改。',
        ]);

        if ($this->wordpress->canAutoApply($site, $action)) {
            $task->forceFill([
                'status' => 'approved',
                'execution_mode_required' => 'auto',
                'approved_by' => $userId,
            ])->save();
            try {
                $this->run($task, $site);
            } catch (\Throwable $e) {
                $task->forceFill([
                    'status' => 'failed',
                    'result_message' => 'WordPress 自动应用失败：'.$e->getMessage(),
                ])->save();
            }
        }

        return $task->refresh();
    }

    public function approve(AutomationTask $task, User $user, ?string $comment = null): AutomationTask
    {
        if (! in_array($task->status, ['suggested', 'pending_approval'], true)) {
            throw new ApiException('validation_error', '当前状态不能批准');
        }
        $task->status = 'approved';
        $task->approved_by = $user->id;
        $task->save();
        AutomationApproval::query()->create([
            'task_id' => $task->id,
            'user_id' => $user->id,
            'decision' => 'approved',
            'comment' => $comment,
        ]);

        return $task;
    }

    public function reject(AutomationTask $task, User $user, ?string $comment = null): AutomationTask
    {
        $task->status = 'rejected';
        $task->save();
        AutomationApproval::query()->create([
            'task_id' => $task->id,
            'user_id' => $user->id,
            'decision' => 'rejected',
            'comment' => $comment,
        ]);
        $this->remember($task, 'rejected_action');

        return $task;
    }

    public function execute(AutomationTask $task, User $user): AutomationTask
    {
        if ($task->status !== 'approved') {
            throw new ApiException('content_review_required', '默认需要审核后才能执行。', 409);
        }
        $site = Site::query()->findOrFail($task->site_id);

        return $this->run($task, $site);
    }

    public function rollback(AutomationTask $task): AutomationTask
    {
        $site = Site::query()->findOrFail($task->site_id);
        $task = $this->wordpress->rollback($task, $site);
        $this->remember($task, 'executed_action');

        return $task;
    }

    private function run(AutomationTask $task, Site $site): AutomationTask
    {
        return DB::transaction(function () use ($task, $site) {
            if ($task->page_id) {
                $locked = PageLock::query()->where('site_id', $site->id)->where('page_id', $task->page_id)->exists();
                if ($locked) {
                    throw new ApiException('page_locked', '该页面已有进行中的修改', 409);
                }
                PageLock::query()->create([
                    'site_id' => $site->id,
                    'page_id' => $task->page_id,
                    'task_id' => $task->id,
                    'acquired_at' => now(),
                ]);
            }

            $page = $task->page_id ? Page::query()->find($task->page_id) : null;
            $baseline = $this->baseline($site->id, $page?->url);
            $applied = $this->wordpress->applyLowRisk($task, $site);
            $task->forceFill([
                'status' => 'succeeded',
                'baseline_metrics' => $baseline,
                'observation_until' => now()->addDays((int) config('aiseo.observation_days')),
                'observation_status' => 'watching',
                'applied_to_origin' => $applied || (bool) $task->applied_to_origin,
                'result_message' => $applied
                    ? '已写回 WordPress，并保存了可回滚的原始标题/摘要。'
                    : '已记录批准后的变更意图与观察窗口。未配置 WordPress 自动写回，或该动作没有可写回的新值。',
            ])->save();
            $this->remember($task, 'executed_action');
            if ($task->page_id) {
                PageLock::query()->where('site_id', $site->id)->where('page_id', $task->page_id)->delete();
            }

            return $task->refresh();
        });
    }

    private function remember(AutomationTask $task, string $type): void
    {
        StrategyMemory::query()->updateOrCreate(
            [
                'site_id' => $task->site_id,
                'memory_type' => $type,
                'fingerprint' => $task->fingerprint,
            ],
            [
                'title' => $task->title,
                'payload' => $task->payload,
                'source_trace_id' => $task->trace_id,
                'source_task_id' => $task->id,
                'occurred_at' => now(),
            ],
        );
    }

    /** @return array<string, mixed> */
    private function baseline(int $siteId, ?string $url): array
    {
        if ($url === null) {
            return ['source' => 'gsc', 'note' => '没有关联 URL'];
        }
        $base = GscSearchAnalytic::query()->where('site_id', $siteId)->where('page', $url);
        $clicks = (int) (clone $base)->sum('clicks');
        $impressions = (int) (clone $base)->sum('impressions');

        return [
            'source' => 'gsc_average',
            'clicks' => $clicks,
            'impressions' => $impressions,
            'note' => '基线来自已入库的 GSC 汇总，不是实时排名。',
        ];
    }

    private function risk(string $type): string
    {
        return match ($type) {
            'add_alt', 'add_internal_links', 'rescan' => 'low',
            'update_title', 'update_description', 'update_h1' => 'medium',
            'expand_content', 'create_draft' => 'high',
            'fix_canonical', 'review_robots', 'fix_redirect' => 'critical',
            default => 'medium',
        };
    }

    private function title(string $type, mixed $url): string
    {
        return $type.' '.(is_string($url) ? $url : '');
    }
}
