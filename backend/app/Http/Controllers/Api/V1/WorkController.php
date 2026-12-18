<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Ai\AgentOrchestrator;
use App\Domain\Auth\SiteAuthorizer;
use App\Domain\Content\ContentReviewService;
use App\Domain\Crawl\CrawlDispatcher;
use App\Domain\Keywords\OpportunityEngine;
use App\Domain\Keywords\OpportunityService;
use App\Domain\Seo\AuditService;
use App\Domain\Tasks\TaskService;
use App\Domain\WordPress\WordPressAutomation;
use App\Http\Controllers\Controller;
use App\Models\AutomationTask;
use App\Models\ContentDraft;
use App\Models\ContentReview;
use App\Models\CrawlJob;
use App\Models\KeywordOpportunity;
use App\Models\Page;
use App\Models\RankingKeyword;
use App\Models\SeoAudit;
use App\Models\SeoIssue;
use App\Models\Site;
use App\Models\SiteIntegration;
use App\Models\SiteSeoStrategy;
use App\Models\StrategyMemory;
use App\Models\UserNotification;
use App\Support\ApiException;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class WorkController extends Controller
{
    public function __construct(
        private readonly SiteAuthorizer $auth,
        private readonly CrawlDispatcher $crawls,
        private readonly AuditService $audits,
        private readonly OpportunityService $opportunities,
        private readonly TaskService $tasks,
        private readonly ContentReviewService $reviews,
        private readonly AgentOrchestrator $orchestrator,
        private readonly WordPressAutomation $wordpress,
    ) {}

    public function dashboard(Request $request): JsonResponse
    {
        $user = $request->user();
        $siteIds = $user->system_role === 'super_admin'
            ? Site::query()->pluck('id')
            : \App\Models\SiteMember::query()->where('user_id', $user->id)->pluck('site_id');
        $sites = Site::query()->whereIn('id', $siteIds)->get();
        $items = [];
        foreach ($sites as $site) {
            if ($site->gsc_status === 'unbound') {
                $items[] = ['level' => 'high', 'site_id' => $site->id, 'kind' => 'gsc_missing', 'title' => $site->name.' 缺少搜索表现数据', 'body' => '可以先验证后扫描，但机会分析需要 GSC。'];
            }
            if ($site->gsc_status === 'revoked') {
                $items[] = ['level' => 'critical', 'site_id' => $site->id, 'kind' => 'gsc_revoked', 'title' => $site->name.' 的 Google 授权已撤销', 'body' => 'Token 已销毁。请查看清理状态。'];
            }
        }
        $pending = AutomationTask::query()->whereIn('site_id', $siteIds)->where('status', 'pending_approval')->count();
        if ($pending > 0) {
            $items[] = ['level' => 'high', 'kind' => 'approvals', 'title' => $pending.' 个任务等待审核', 'body' => '高风险需审核；低风险标题/摘要可按 WordPress 集成配置自动写回。'];
        }
        $truncated = \App\Models\GscSyncLog::query()->whereIn('site_id', $siteIds)->where('is_truncated', true)->count();
        if ($truncated > 0) {
            $items[] = ['level' => 'medium', 'kind' => 'gsc_truncated', 'title' => '有同步触达行数上限', 'body' => '看板会标明数据可能不完整。'];
        }
        $failedCrawl = CrawlJob::query()->whereIn('site_id', $siteIds)->where('status', 'failed')->count();
        if ($failedCrawl > 0) {
            $items[] = ['level' => 'high', 'kind' => 'crawl_failed', 'title' => '有失败的抓取任务', 'body' => '打开站点扫描页查看错误。'];
        }

        return ApiResponse::ok([
            'todos' => $items,
            'sites' => $sites->count(),
            'open_issues' => SeoIssue::query()->whereIn('site_id', $siteIds)->where('status', 'open')->count(),
            'pending_tasks' => $pending,
            'notifications' => UserNotification::query()->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)->orWhereNull('user_id');
            })->latest('id')->limit(8)->get(),
            'copy' => [
                'gsc' => 'GSC 平均排名不是实时 SERP。GSC 未见 ≠ 无需求。',
                'facts' => '内容检查不保证属实，发布必须人工确认。',
            ],
        ]);
    }

    public function notifications(Request $request): JsonResponse
    {
        return ApiResponse::ok(UserNotification::query()->latest('id')->limit(30)->get());
    }

    public function readNotifications(Request $request): JsonResponse
    {
        UserNotification::query()->whereNull('read_at')->update(['read_at' => now()]);

        return ApiResponse::ok(['read' => true]);
    }

    public function crawlJobs(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);

        return ApiResponse::ok(CrawlJob::query()->where('site_id', $site->id)->latest('id')->limit(20)->get());
    }

    public function startCrawl(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'crawl.start', $site);
        $job = $this->crawls->enqueue($site);

        return ApiResponse::ok($job, status: 201);
    }

    public function pages(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);
        $rows = Page::query()->where('site_id', $site->id)->orderBy('url')->paginate(50);

        return ApiResponse::ok($rows->items(), [
            'current_page' => $rows->currentPage(),
            'per_page' => $rows->perPage(),
            'total' => $rows->total(),
        ]);
    }

    public function runAudit(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'audit.run', $site);

        return ApiResponse::ok($this->audits->run($site));
    }

    public function issues(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);
        $query = SeoIssue::query()->where('site_id', $site->id)->where('status', 'open');
        if ($request->filled('severity')) {
            $query->where('severity', $request->string('severity'));
        }
        if ($request->filled('code')) {
            $query->where('code', $request->string('code'));
        }

        return ApiResponse::ok($query->orderBy('id')->limit(200)->get());
    }

    public function report(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);

        return ApiResponse::ok(SeoAudit::query()->where('site_id', $site->id)->latest('id')->first());
    }

    public function keywordOpportunities(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);

        return ApiResponse::ok(KeywordOpportunity::query()->where('site_id', $site->id)->orderByDesc('score')->get(), [
            'note' => '机会分只用已观察到的 GSC 指标。搜索量未知，不会编造。GSC 未见 ≠ 无需求。位置是平均排名，不是实时 SERP。',
        ]);
    }

    public function research(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'tasks.suggest', $site);
        $count = $this->opportunities->refresh($site);

        return ApiResponse::ok(['opportunities' => $count]);
    }

    public function rankings(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);

        return ApiResponse::ok([
            'monitor' => RankingKeyword::query()->where('site_id', $site->id)->get(),
            'serp' => null,
            'note' => '未接入付费 SERP。这里只保留监控词名单。展示中的名次如果出现，只能是 GSC 平均排名。',
        ]);
    }

    public function monitor(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'tasks.suggest', $site);
        $data = $request->validate(['keyword' => ['required', 'string', 'max:120']]);
        $row = RankingKeyword::query()->updateOrCreate(
            ['site_id' => $site->id, 'keyword' => $data['keyword'], 'country' => $site->country, 'device' => 'DESKTOP'],
            ['source' => 'user', 'active' => true, 'note' => '用户勾选。未查询第三方 SERP。'],
        );

        return ApiResponse::ok($row);
    }

    public function tasks(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);

        return ApiResponse::ok(AutomationTask::query()->where('site_id', $site->id)->latest('id')->limit(100)->get());
    }

    public function createTask(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'tasks.suggest', $site);
        $data = $request->validate([
            'type' => ['required', 'string', 'max:64'],
            'target_url' => ['nullable', 'string', 'max:1000'],
            'issue_code' => ['nullable', 'string', 'max:64'],
            'title' => ['nullable', 'string', 'max:200'],
            'new_value' => ['nullable', 'string', 'max:500'],
            'value' => ['nullable', 'string', 'max:500'],
        ]);
        $task = $this->tasks->propose($site, $data, null, $request->user()->id);

        return ApiResponse::ok($task, status: 201);
    }

    public function showTask(Request $request, AutomationTask $task): JsonResponse
    {
        $site = Site::query()->findOrFail($task->site_id);
        $this->auth->authorize($request->user(), 'sites.view', $site);

        return ApiResponse::ok($task);
    }

    public function approve(Request $request, AutomationTask $task): JsonResponse
    {
        $site = Site::query()->findOrFail($task->site_id);
        $this->auth->authorize($request->user(), 'tasks.approve', $site);

        return ApiResponse::ok($this->tasks->approve($task, $request->user(), $request->string('comment')->toString() ?: null));
    }

    public function reject(Request $request, AutomationTask $task): JsonResponse
    {
        $site = Site::query()->findOrFail($task->site_id);
        $this->auth->authorize($request->user(), 'tasks.approve', $site);

        return ApiResponse::ok($this->tasks->reject($task, $request->user(), $request->string('comment')->toString() ?: null));
    }

    public function execute(Request $request, AutomationTask $task): JsonResponse
    {
        $site = Site::query()->findOrFail($task->site_id);
        $this->auth->authorize($request->user(), 'tasks.execute', $site);

        return ApiResponse::ok($this->tasks->execute($task, $request->user()));
    }

    public function rollbackTask(Request $request, AutomationTask $task): JsonResponse
    {
        $site = Site::query()->findOrFail($task->site_id);
        $this->auth->authorize($request->user(), 'tasks.execute', $site);

        return ApiResponse::ok($this->tasks->rollback($task));
    }

    public function effects(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);
        $tasks = AutomationTask::query()->where('site_id', $site->id)->whereNotNull('observation_until')->latest('id')->get();

        return ApiResponse::ok([
            'tasks' => $tasks,
            'note' => '观察窗口默认 14 天，并考虑 GSC 2～3 天延迟。变化不是「AI 导致提升」的绝对结论。同期多次改动会降低追因可信度。转化结论需要 GA4，当前未接入。',
        ]);
    }

    public function strategy(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);

        return ApiResponse::ok([
            'current' => SiteSeoStrategy::query()->where('site_id', $site->id)->where('status', 'active')->latest('id')->first(),
            'memories' => StrategyMemory::query()->where('site_id', $site->id)->latest('id')->limit(50)->get(),
            'note' => '这是轻量策略记忆，用来去重和注入摘要，不是完整长期策略档案。',
        ]);
    }

    public function saveStrategy(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'strategy.edit', $site);
        $data = $request->validate([
            'stage_label' => ['required', 'string', 'max:80'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'goals' => ['nullable', 'array'],
        ]);
        SiteSeoStrategy::query()->where('site_id', $site->id)->where('status', 'active')->update([
            'status' => 'archived',
            'effective_to' => now(),
        ]);
        $row = SiteSeoStrategy::query()->create([
            'site_id' => $site->id,
            'stage_label' => $data['stage_label'],
            'summary' => $data['summary'] ?? null,
            'goals_json' => $data['goals'] ?? [],
            'status' => 'active',
            'effective_from' => now(),
            'created_by' => $request->user()->id,
        ]);

        return ApiResponse::ok($row);
    }

    public function dedupeCheck(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'tasks.suggest', $site);
        $data = $request->validate([
            'type' => ['required', 'string'],
            'target_url' => ['nullable', 'string'],
            'issue_code' => ['nullable', 'string'],
        ]);
        try {
            $task = $this->tasks->propose($site, $data, null, $request->user()->id);
        } catch (ApiException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::ok(['created' => true, 'task_id' => $task->id]);
    }

    public function drafts(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);
        $drafts = ContentDraft::query()->where('site_id', $site->id)->latest('id')->get();
        $reviews = ContentReview::query()->whereIn('draft_id', $drafts->pluck('id'))->get()->groupBy('draft_id');

        return ApiResponse::ok($drafts->map(function (ContentDraft $draft) use ($reviews) {
            $draft->setAttribute('reviews', $reviews[$draft->id] ?? []);

            return $draft;
        }));
    }

    public function generate(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'content.generate', $site);
        $data = $request->validate(['keyword' => ['required', 'string', 'max:80']]);
        $trace = $this->orchestrator->run($site, 'content_writer', 'P3', [
            'keyword' => $data['keyword'],
            'url' => $site->url,
        ], 'content_generate', $request->user()->id);
        $output = $trace->getAttribute('validated_output');
        $draft = ContentDraft::query()->create([
            'site_id' => $site->id,
            'title' => $output['title'] ?? null,
            'meta_description' => $output['meta_description'] ?? null,
            'h1' => $output['h1'] ?? null,
            'body' => $output['body'] ?? null,
            'primary_keyword' => $data['keyword'],
            'status' => 'draft',
            'publication_status' => 'not_published',
            'auto_publish' => false,
            'writer_model_id' => \App\Models\AiUsageRecord::query()->where('trace_id', $trace->id)->value('model_id'),
            'writer_trace_id' => $trace->id,
            'is_demo' => (bool) $trace->is_demo,
        ]);

        return ApiResponse::ok(['draft' => $draft, 'trace_id' => $trace->id], status: 201);
    }

    public function reviewDraft(Request $request, Site $site, ContentDraft $draft): JsonResponse
    {
        $this->auth->authorize($request->user(), 'content.review', $site);
        if ((int) $draft->site_id !== (int) $site->id) {
            throw new ApiException('forbidden_site', '草稿不属于该站点', 403);
        }
        $rules = $this->reviews->ruleFindings($site, $draft);
        $reviewer = $this->reviews->pickReviewerModel($draft->writer_model_id ? (int) $draft->writer_model_id : null);
        $verdict = 'revise';
        $findings = [];
        $traceId = null;
        if ($reviewer !== null) {
            $trace = $this->orchestrator->run($site, 'content_reviewer', 'P2', [
                'rule_findings' => $rules,
                'writer_model_id' => $draft->writer_model_id,
                'title' => $draft->title,
                'url' => $site->url,
            ], 'content_review', $request->user()->id);
            $output = $trace->getAttribute('validated_output');
            $verdict = (string) ($output['verdict'] ?? 'revise');
            $findings[] = [
                'code' => 'reviewer_note',
                'message' => (string) ($output['notes'] ?? ''),
                'from_model' => true,
            ];
            $traceId = $trace->id;
        }
        $review = $this->reviews->store($site, $draft, $reviewer?->id, $verdict, $findings, $traceId);

        return ApiResponse::ok($review);
    }

    public function confirmDraft(Request $request, Site $site, ContentDraft $draft): JsonResponse
    {
        $this->auth->authorize($request->user(), 'content.publish_confirm', $site);
        $review = ContentReview::query()->where('draft_id', $draft->id)->latest('id')->first();
        if ($review === null) {
            throw new ApiException('content_review_required', '需要先完成规则检测和独立审核', 409);
        }
        $draft->forceFill([
            'human_confirmed_at' => now(),
            'human_confirmed_by' => $request->user()->id,
            'publication_status' => 'awaiting_manual_publish',
            'auto_publish' => false,
        ])->save();

        $integration = SiteIntegration::query()->where('site_id', $site->id)->where('enabled', true)->first();
        if ($integration !== null && $integration->auto_publish && $integration->isConfigured()) {
            $result = $this->wordpress->publishDraft($draft, $site);

            return ApiResponse::ok([
                'draft' => $draft->refresh(),
                'auto_publish' => true,
                'publish' => $result,
                'message' => '已人工确认，并已自动发布到 WordPress。',
            ]);
        }

        return ApiResponse::ok([
            'draft' => $draft,
            'auto_publish' => false,
            'message' => '已记录人工确认。未开启 WordPress 自动发布，可手动点击发布。',
        ]);
    }

    public function publishDraft(Request $request, Site $site, ContentDraft $draft): JsonResponse
    {
        $this->auth->authorize($request->user(), 'content.publish_confirm', $site);
        if ((int) $draft->site_id !== (int) $site->id) {
            throw new ApiException('forbidden_site', '草稿不属于该站点', 403);
        }
        $integration = SiteIntegration::query()->where('site_id', $site->id)->where('enabled', true)->first();
        $auto = $integration !== null && $integration->auto_publish && $integration->isConfigured();
        if ($draft->human_confirmed_at === null && ! $auto) {
            throw new ApiException('content_review_required', '发布前需要人工确认。', 409);
        }
        $result = $this->wordpress->publishDraft($draft, $site);

        return ApiResponse::ok([
            'draft' => $draft->refresh(),
            'publish' => $result,
            'message' => '已发布到 WordPress。',
        ]);
    }

    public function exportDraft(Request $request, Site $site, ContentDraft $draft): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);
        $markdown = '# '.$draft->title."\n\n".$draft->body."\n";

        return ApiResponse::ok(['format' => 'markdown', 'body' => $markdown, 'auto_publish' => false]);
    }

    public function analyze(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'tasks.suggest', $site);
        $issues = SeoIssue::query()->where('site_id', $site->id)->where('status', 'open')->limit(8)->get()->toArray();
        $opps = KeywordOpportunity::query()->where('site_id', $site->id)->orderByDesc('score')->limit(5)->get()->toArray();
        $priority = collect($issues)->contains(fn ($issue) => ($issue['severity'] ?? '') === 'critical') ? 'P0' : 'P2';
        $trace = $this->orchestrator->run($site, 'seo_analyst', $priority, [
            'issues' => $issues,
            'opportunities' => $opps,
            'url' => $site->url,
            'note' => 'GSC 未见 ≠ 无需求',
        ], 'manual_analyze', $request->user()->id);

        return ApiResponse::ok(['trace_id' => $trace->id, 'priority' => $priority, 'demo' => (bool) $trace->is_demo]);
    }

    public function traces(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);

        return ApiResponse::ok(\App\Models\AiTrace::query()->where('site_id', $site->id)->latest('created_at')->limit(40)->get());
    }

    public function trace(Request $request, Site $site, string $trace): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);
        $row = \App\Models\AiTrace::query()->where('site_id', $site->id)->where('id', $trace)->first();
        if ($row === null) {
            throw new ApiException('not_found', '找不到执行链', 404);
        }
        $steps = \App\Models\AiTraceStep::query()->where('trace_id', $row->id)->orderBy('seq')->get();
        $tasks = AutomationTask::query()->where('trace_id', $row->id)->get();

        return ApiResponse::ok(['trace' => $row, 'steps' => $steps, 'tasks' => $tasks]);
    }
}
