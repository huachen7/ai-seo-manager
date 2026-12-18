<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Ai\AiPriorityQueue;
use App\Domain\Ai\BudgetGuardian;
use App\Domain\Ai\ProviderFactory;
use App\Domain\Auth\SiteAuthorizer;
use App\Http\Controllers\Controller;
use App\Models\AiAgent;
use App\Models\AiBudget;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiUsageRecord;
use App\Models\User;
use App\Support\ApiException;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

class AiAdminController extends Controller
{
    private const FORBIDDEN_DRIVERS = ['ollama', 'llama.cpp', 'llamacpp', 'local'];

    public function __construct(private readonly SiteAuthorizer $auth, private readonly ProviderFactory $providers) {}

    public function providers(Request $request): JsonResponse
    {
        $this->auth->authorize($request->user(), 'ai.manage');

        return ApiResponse::ok(AiProvider::query()->orderBy('id')->get()->map(function (AiProvider $provider) {
            return [
                'id' => $provider->id,
                'driver' => $provider->driver,
                'name' => $provider->name,
                'base_url' => $provider->base_url,
                'enabled' => $provider->enabled,
                'is_demo' => $provider->is_demo,
                'health' => $provider->health,
                'has_key' => $provider->api_key !== null && $provider->api_key !== '',
                'key_hint' => $provider->api_key !== null && $provider->api_key !== '' ? '已配置（服务端加密保存）' : '未配置密钥',
            ];
        }));
    }

    public function createProvider(Request $request): JsonResponse
    {
        $this->auth->authorize($request->user(), 'ai.manage');
        $data = $request->validate([
            'driver' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:120'],
            'base_url' => ['nullable', 'string', 'max:300'],
            'api_key' => ['nullable', 'string', 'max:400'],
            'enabled' => ['sometimes', 'boolean'],
        ]);
        $this->guardDriver($data['driver']);
        $provider = AiProvider::query()->create([
            'driver' => strtolower($data['driver']),
            'name' => $data['name'],
            'base_url' => $data['base_url'] ?? null,
            'api_key' => $data['api_key'] ?? null,
            'enabled' => (bool) ($data['enabled'] ?? false),
            'is_demo' => false,
            'health' => 'healthy',
        ]);

        return ApiResponse::ok($provider, status: 201);
    }

    public function updateProvider(Request $request, AiProvider $provider): JsonResponse
    {
        $this->auth->authorize($request->user(), 'ai.manage');
        $data = $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'base_url' => ['nullable', 'string', 'max:300'],
            'api_key' => ['nullable', 'string', 'max:400'],
        ]);
        $this->guardDriver($provider->driver);
        if (array_key_exists('api_key', $data) && $data['api_key'] === '') {
            unset($data['api_key']);
        }
        $provider->fill($data)->save();

        return ApiResponse::ok(['id' => $provider->id, 'enabled' => $provider->enabled]);
    }

    public function deleteProvider(Request $request, AiProvider $provider): JsonResponse
    {
        $this->auth->authorize($request->user(), 'ai.manage');
        if (AiModel::query()->where('provider_id', $provider->id)->exists()) {
            throw new ApiException('provider_in_use', '请先删除该供应商下的模型再删除供应商', 409);
        }
        $provider->delete();

        return ApiResponse::ok(['deleted' => true]);
    }

    public function testProvider(Request $request, AiProvider $provider): JsonResponse
    {
        $this->auth->authorize($request->user(), 'ai.manage');
        $result = $this->providers->forProvider($provider)->testConnection();

        return ApiResponse::ok($result);
    }

    public function models(Request $request): JsonResponse
    {
        $this->auth->authorize($request->user(), 'ai.manage');

        return ApiResponse::ok(AiModel::query()->with('provider:id,name,driver')->orderBy('id')->get());
    }

    public function createModel(Request $request): JsonResponse
    {
        $this->auth->authorize($request->user(), 'ai.manage');
        $data = $request->validate([
            'provider_id' => ['required', 'integer', 'exists:ai_providers,id'],
            'model_name' => ['required', 'string', 'max:120'],
            'display_name' => ['required', 'string', 'max:120'],
            'model_type' => ['sometimes', 'string', 'max:32'],
            'context_limit' => ['sometimes', 'integer', 'min:1'],
            'max_output_tokens' => ['sometimes', 'integer', 'min:1'],
            'supports_json' => ['sometimes', 'boolean'],
            'supports_tools' => ['sometimes', 'boolean'],
            'supports_vision' => ['sometimes', 'boolean'],
            'verified_capabilities' => ['sometimes', 'boolean'],
            'input_price_per_mtok' => ['sometimes', 'numeric', 'min:0'],
            'output_price_per_mtok' => ['sometimes', 'numeric', 'min:0'],
            'enabled' => ['sometimes', 'boolean'],
        ]);
        $model = AiModel::query()->create($data + [
            'model_type' => 'chat',
            'is_demo' => false,
            'enabled' => (bool) ($data['enabled'] ?? false),
        ]);

        return ApiResponse::ok($model, status: 201);
    }

    public function updateModel(Request $request, AiModel $model): JsonResponse
    {
        $this->auth->authorize($request->user(), 'ai.manage');
        $data = $request->validate([
            'display_name' => ['sometimes', 'string', 'max:120'],
            'enabled' => ['sometimes', 'boolean'],
            'supports_json' => ['sometimes', 'boolean'],
            'verified_capabilities' => ['sometimes', 'boolean'],
            'input_price_per_mtok' => ['sometimes', 'numeric', 'min:0'],
            'output_price_per_mtok' => ['sometimes', 'numeric', 'min:0'],
        ]);
        $model->fill($data)->save();

        return ApiResponse::ok($model);
    }

    public function routes(Request $request): JsonResponse
    {
        $this->auth->authorize($request->user(), 'ai.manage');

        return ApiResponse::ok([
            'routes' => DB::table('ai_routes')->orderBy('role')->get(),
            'models' => AiModel::query()->orderBy('id')->get(['id', 'display_name', 'model_name', 'supports_json', 'verified_capabilities', 'enabled']),
            'agents' => AiAgent::query()->orderBy('id')->get(['role', 'label']),
        ]);
    }

    public function saveRoutes(Request $request): JsonResponse
    {
        $this->auth->authorize($request->user(), 'ai.manage');
        $data = $request->validate([
            'routes' => ['required', 'array'],
            'routes.*.role' => ['required', 'string', 'max:64'],
            'routes.*.primary_model_id' => ['nullable', 'integer', 'exists:ai_models,id'],
            'routes.*.fallback_model_id' => ['nullable', 'integer', 'exists:ai_models,id'],
            'routes.*.require_json' => ['sometimes', 'boolean'],
        ]);
        foreach ($data['routes'] as $route) {
            DB::table('ai_routes')->updateOrInsert(
                ['role' => $route['role']],
                [
                    'primary_model_id' => $route['primary_model_id'] ?? null,
                    'fallback_model_id' => $route['fallback_model_id'] ?? null,
                    'require_json' => (bool) ($route['require_json'] ?? true),
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        }

        return ApiResponse::ok(DB::table('ai_routes')->orderBy('role')->get());
    }

    public function agents(Request $request): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view');

        return ApiResponse::ok(AiAgent::query()->orderBy('id')->get(['id', 'role', 'label', 'description', 'prompt_version', 'enabled', 'mvp']));
    }

    public function saveAgent(Request $request, ?AiAgent $agent = null): JsonResponse
    {
        $this->auth->authorize($request->user(), 'ai.manage');
        $data = $request->validate([
            'role' => ['required', 'string', 'max:64'],
            'label' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'system_prompt' => ['required', 'string'],
            'prompt_version' => ['sometimes', 'string', 'max:32'],
            'enabled' => ['sometimes', 'boolean'],
            'mvp' => ['sometimes', 'boolean'],
        ]);
        $record = AiAgent::query()->updateOrCreate(
            ['role' => $agent?->role ?? $data['role']],
            $data,
        );

        return ApiResponse::ok($record);
    }

    public function prompts(Request $request): JsonResponse
    {
        $this->auth->authorize($request->user(), 'ai.manage');

        return ApiResponse::ok(AiAgent::query()->orderBy('id')->get(['id', 'role', 'label', 'system_prompt', 'prompt_version', 'enabled']));
    }

    public function updatePrompt(Request $request, AiAgent $agent): JsonResponse
    {
        $this->auth->authorize($request->user(), 'ai.manage');
        $data = $request->validate([
            'system_prompt' => ['required', 'string'],
            'prompt_version' => ['sometimes', 'string', 'max:32'],
            'enabled' => ['sometimes', 'boolean'],
        ]);
        $agent->fill($data)->save();

        return ApiResponse::ok($agent);
    }

    public function usage(Request $request): JsonResponse
    {
        $this->auth->authorize($request->user(), 'ai.manage');

        return ApiResponse::ok(AiUsageRecord::query()->latest('id')->limit(50)->get());
    }

    public function logs(Request $request): JsonResponse
    {
        $this->auth->authorize($request->user(), 'ai.manage');

        return ApiResponse::ok(AiUsageRecord::query()->latest('id')->limit(200)->get());
    }

    public function costs(Request $request): JsonResponse
    {
        $this->auth->authorize($request->user(), 'ai.manage');
        $byDay = AiUsageRecord::query()
            ->selectRaw('DATE(created_at) as day, SUM(estimated_cost_cents) as cost_cents, SUM(input_tokens) as input_tokens, SUM(output_tokens) as output_tokens, COUNT(*) as calls')
            ->groupBy('day')
            ->orderBy('day')
            ->get();
        $total = AiUsageRecord::query()->selectRaw('COALESCE(SUM(estimated_cost_cents),0) as cost_cents, COALESCE(SUM(input_tokens),0) as input_tokens, COALESCE(SUM(output_tokens),0) as output_tokens, COUNT(*) as calls')->first();

        return ApiResponse::ok(['by_day' => $byDay, 'total' => $total]);
    }

    public function budgets(Request $request): JsonResponse
    {
        $this->auth->authorize($request->user(), 'ai.manage');

        return ApiResponse::ok(DB::table('ai_budgets')
            ->join('sites', 'sites.id', '=', 'ai_budgets.site_id')
            ->select('ai_budgets.*', 'sites.name as site_name')
            ->orderBy('ai_budgets.site_id')
            ->get());
    }

    public function updateBudget(Request $request): JsonResponse
    {
        $this->auth->authorize($request->user(), 'ai.manage');
        $data = $request->validate([
            'site_id' => ['required', 'integer', 'exists:sites,id'],
            'scope' => ['required', 'string', 'max:32'],
            'limit_cents' => ['required', 'integer', 'min:0'],
        ]);
        $budget = AiBudget::query()->updateOrCreate(
            ['site_id' => $data['site_id'], 'scope' => $data['scope']],
            ['limit_cents' => $data['limit_cents']],
        );

        return ApiResponse::ok($budget);
    }

    public function clearCache(): JsonResponse
    {
        Cache::flush();

        return ApiResponse::ok(['cleared' => true]);
    }

    public function testRun(Request $request): JsonResponse
    {
        $this->auth->authorize($request->user(), 'ai.manage');
        $data = $request->validate([
            'model_id' => ['required', 'integer', 'exists:ai_models,id'],
            'prompt' => ['required', 'string', 'max:2000'],
        ]);
        $model = AiModel::query()->findOrFail($data['model_id']);
        if (! $model->verified_capabilities) {
            throw new ApiException('model_unverified', '该模型能力尚未验证，不能用于测试运行', 422);
        }
        $result = $this->providers->forModel($model)->chat([
            ['role' => 'user', 'content' => $data['prompt']],
        ]);

        return ApiResponse::ok(['model' => $model->display_name, 'result' => $result]);
    }

    public function queue(Request $request): JsonResponse
    {
        $this->auth->authorize($request->user(), 'ai.manage');

        return ApiResponse::ok(['depth' => (new AiPriorityQueue)->depth()]);
    }

    public function exerciseQueue(Request $request): JsonResponse
    {
        $this->auth->authorize($request->user(), 'ai.manage');
        $queue = new AiPriorityQueue;
        $queue->flush();
        for ($i = 0; $i < 30; $i++) {
            $queue->push('P3', ['id' => 'p3-'.$i, 'site_id' => 0, 'kind' => 'content']);
        }
        $queue->push('P0', ['id' => 'p0-critical', 'site_id' => 0, 'kind' => 'outage']);
        $order = array_map(fn ($job) => $job['priority'].':'.$job['id'], $queue->drain());

        return ApiResponse::ok([
            'first' => $order[0] ?? null,
            'order_head' => array_slice($order, 0, 5),
            'p0_index' => array_search('P0:p0-critical', $order, true),
            'note' => '等待中的 P0 会先于已经排队的 P3 被取出。已经开始的模型调用不会被中断。',
        ]);
    }

    public function exerciseBudget(Request $request): JsonResponse
    {
        $this->auth->authorize($request->user(), 'ai.manage');
        $siteId = 900000 + random_int(1, 9999);
        $guardian = app(BudgetGuardian::class);
        $guardian->syncLimit($siteId, 'ai_monthly', 500);
        $script = base_path('tests/Bin/reserve_once.php');
        $processes = [];
        for ($i = 0; $i < 20; $i++) {
            $process = new Process([PHP_BINARY, $script, (string) $siteId, '100', 'adm-'.$i]);
            $process->setTimeout(30);
            $process->start();
            $processes[] = $process;
        }
        $ok = 0;
        $fail = 0;
        foreach ($processes as $process) {
            $process->wait();
            if (trim($process->getOutput()) === '1') {
                $ok++;
            } else {
                $fail++;
            }
        }
        $snap = $guardian->snapshot($siteId, 'ai_monthly');

        return ApiResponse::ok([
            'accepted' => $ok,
            'rejected' => $fail,
            'snapshot' => $snap,
            'note' => '预算只够 5 次 100 美分预留。并发 20 个请求不能全部通过。',
        ]);
    }

    public function users(Request $request): JsonResponse
    {
        $this->auth->authorize($request->user(), 'settings.manage');

        return ApiResponse::ok(User::query()->get(['id', 'name', 'email', 'system_role']));
    }

    public function modules(): JsonResponse
    {
        return ApiResponse::ok([
            ['key' => 'competitors', 'label' => '竞品', 'state' => '已上线', 'note' => '在站点「竞品」中添竞品 URL，实时抓取标题、描述、H1、字数和 Schema。'],
            ['key' => 'backlinks', 'label' => '外链', 'state' => '已上线', 'note' => '外链来自本站爬虫抓到的出站链接，按目标域名汇总。'],
            ['key' => 'pagespeed', 'label' => 'PageSpeed', 'state' => '已上线', 'note' => '调用 Google PageSpeed Insights 实时检测性能与 SEO 分数。'],
            ['key' => 'ga4', 'label' => 'GA4', 'state' => '已上线', 'note' => '填写 GA4 Property ID 并授权 Google Analytics 后拉取近 28 天数据。'],
            ['key' => 'serp', 'label' => 'SERP 查询', 'state' => '已上线', 'note' => '支持 Google Custom Search JSON API，配置 Key 与 CX 后查询。'],
            ['key' => 'wordpress', 'label' => 'WordPress 自动发布', 'state' => '已上线', 'note' => '在站点「WordPress 自动化」中配置应用密码与发布开关。'],
            ['key' => 'level3', 'label' => 'Level 3 自动改站', 'state' => '可配置', 'note' => '低风险标题/摘要可按 WordPress 集成开关自动写回；高风险仍需审核。'],
        ]);
    }

    private function guardDriver(string $driver): void
    {
        if (in_array(strtolower($driver), self::FORBIDDEN_DRIVERS, true)) {
            throw new ApiException('local_model_forbidden', '不支持本地模型');
        }
    }
}
