<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Auth\SiteAuthorizer;
use App\Domain\Security\SsrfGuard;
use App\Http\Controllers\Controller;
use App\Models\AiBudget;
use App\Models\AutomationTask;
use App\Models\CrawlJob;
use App\Models\GscDataRetentionJob;
use App\Models\GscSearchAnalytic;
use App\Models\GscSyncLog;
use App\Models\KeywordOpportunity;
use App\Models\SeoAudit;
use App\Models\SeoIssue;
use App\Models\Site;
use App\Models\SiteMember;
use App\Models\SiteSetting;
use App\Models\SiteVerification;
use App\Models\User;
use App\Support\ApiException;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SiteController extends Controller
{
    public function __construct(private readonly SiteAuthorizer $auth, private readonly SsrfGuard $ssrf) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = Site::query()->orderBy('id');
        if ($user->system_role !== 'super_admin') {
            $ids = SiteMember::query()->where('user_id', $user->id)->pluck('site_id');
            $query->whereIn('id', $ids);
        }

        return ApiResponse::ok($query->get());
    }

    public function store(Request $request): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.create');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'url' => ['required', 'url', 'max:500'],
            'country' => ['nullable', 'string', 'max:8'],
            'language' => ['nullable', 'string', 'max:16'],
            'execution_mode' => ['nullable', 'in:suggest,review'],
            'site_type' => ['nullable', 'string', 'max:32'],
        ]);
        if (($data['execution_mode'] ?? 'suggest') === 'auto') {
            throw new ApiException('validation_error', '新站不能默认开启 Level 3');
        }
        $host = strtolower((string) parse_url($data['url'], PHP_URL_HOST));
        $fixture = $host === config('aiseo.fixture_host');
        if (! $fixture) {
            $this->ssrf->assertPublicHttpUrl($data['url']);
        }
        $site = Site::query()->create([
            'owner_user_id' => $request->user()->id,
            'name' => $data['name'],
            'url' => $data['url'],
            'normalized_host' => $host,
            'country' => $data['country'] ?? 'cn',
            'language' => $data['language'] ?? 'zh-CN',
            'execution_mode' => $data['execution_mode'] ?? 'suggest',
            'site_type' => $data['site_type'] ?? null,
            'is_fixture' => $fixture,
            'level3_enabled' => false,
            'auto_publish_enabled' => false,
            'gsc_status' => 'unbound',
        ]);
        SiteSetting::query()->create(['site_id' => $site->id]);
        AiBudget::query()->create([
            'site_id' => $site->id,
            'scope' => 'ai_monthly',
            'limit_cents' => 2000,
        ]);
        SiteMember::query()->create([
            'site_id' => $site->id,
            'user_id' => $request->user()->id,
            'role' => 'owner',
        ]);

        return ApiResponse::ok($site->load('settings'), status: 201);
    }

    public function show(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);

        return ApiResponse::ok($site->load('settings'));
    }

    public function update(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.update', $site);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'execution_mode' => ['sometimes', 'in:suggest,review'],
            'country' => ['sometimes', 'string', 'max:8'],
            'language' => ['sometimes', 'string', 'max:16'],
        ]);
        if ($request->exists('level3_enabled') || $request->input('execution_mode') === 'auto') {
            throw new ApiException('validation_error', 'MVP 不开启 Level 3 自动改站');
        }
        $site->fill($data)->save();

        return ApiResponse::ok($site);
    }

    public function updateSettings(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.update', $site);
        $data = $request->validate([
            'crawl_max_pages' => ['sometimes', 'integer', 'min:1', 'max:5000'],
            'ai_monthly_budget_cents' => ['sometimes', 'integer', 'min:0'],
            'gsc_row_limit' => ['sometimes', 'integer', 'min:10', 'max:25000'],
            'retention_days' => ['sometimes', 'integer', 'min:7', 'max:30'],
            'content_concurrency' => ['sometimes', 'integer', 'min:1', 'max:4'],
        ]);
        $settings = $site->settings()->firstOrCreate(['site_id' => $site->id]);
        $settings->fill($data)->save();
        if (isset($data['ai_monthly_budget_cents'])) {
            AiBudget::query()->updateOrCreate(
                ['site_id' => $site->id, 'scope' => 'ai_monthly'],
                ['limit_cents' => $data['ai_monthly_budget_cents']],
            );
        }

        return ApiResponse::ok($settings);
    }

    public function overview(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);
        $since = now()->subDays(31)->toDateString();
        $analytics = GscSearchAnalytic::query()->where('site_id', $site->id)->where('date', '>=', $since);
        $clicks = (int) (clone $analytics)->sum('clicks');
        $impressions = (int) (clone $analytics)->sum('impressions');
        $audit = SeoAudit::query()->where('site_id', $site->id)->latest('id')->first();
        $crawl = CrawlJob::query()->where('site_id', $site->id)->latest('id')->first();
        $budget = AiBudget::query()->where('site_id', $site->id)->where('scope', 'ai_monthly')->first();
        $sync = GscSyncLog::query()->where('site_id', $site->id)->latest('id')->first();
        $retention = GscDataRetentionJob::query()->where('site_id', $site->id)->latest('id')->first();

        return ApiResponse::ok([
            'site' => $site,
            'gsc' => [
                'status' => $site->gsc_status,
                'demo' => (bool) $site->gsc_demo,
                'clicks' => $clicks,
                'impressions' => $impressions,
                'ctr' => $impressions > 0 ? round($clicks / $impressions, 4) : null,
                'sync' => $sync,
                'retention' => $retention,
                'disclaimer' => 'GSC 点击/展示/平均排名通常延迟 2～3 天。平均排名不是实时 SERP 位次。GSC 未见 ≠ 无需求。',
            ],
            'crawl' => $crawl,
            'score' => $audit,
            'top_issues' => SeoIssue::query()->where('site_id', $site->id)->where('status', 'open')->orderByRaw("case severity when 'critical' then 1 when 'high' then 2 when 'medium' then 3 else 4 end")->limit(8)->get(),
            'opportunities' => KeywordOpportunity::query()->where('site_id', $site->id)->orderByDesc('score')->limit(6)->get(),
            'tasks' => AutomationTask::query()->where('site_id', $site->id)->latest('id')->limit(6)->get(),
            'budget' => $budget,
        ]);
    }

    public function members(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);
        $rows = SiteMember::query()->where('site_id', $site->id)->get();
        $users = User::query()->whereIn('id', $rows->pluck('user_id'))->get()->keyBy('id');

        return ApiResponse::ok($rows->map(fn ($row) => [
            'user_id' => $row->user_id,
            'name' => $users[$row->user_id]->name ?? '',
            'email' => $users[$row->user_id]->email ?? '',
            'role' => $row->role,
        ]));
    }

    public function addMember(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'members.manage', $site);
        $data = $request->validate([
            'email' => ['required', 'email'],
            'role' => ['required', 'in:site_admin,member,readonly'],
        ]);
        $user = User::query()->where('email', $data['email'])->first();
        if ($user === null) {
            throw new ApiException('validation_error', '找不到该用户');
        }
        SiteMember::query()->updateOrCreate(
            ['site_id' => $site->id, 'user_id' => $user->id],
            ['role' => $data['role']],
        );

        return ApiResponse::ok(['added' => true]);
    }

    public function removeMember(Request $request, Site $site, User $user): JsonResponse
    {
        $this->auth->authorize($request->user(), 'members.manage', $site);
        SiteMember::query()->where('site_id', $site->id)->where('user_id', $user->id)->where('role', '!=', 'owner')->delete();

        return ApiResponse::ok(['removed' => true]);
    }

    public function startVerification(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.update', $site);
        $data = $request->validate(['method' => ['required', 'in:dns_txt,html_file']]);
        $token = 'aiseo-verify-'.Str::lower(Str::random(12));
        $instructions = $data['method'] === 'dns_txt'
            ? '添加 TXT 记录，主机名 @ ，值为 '.$token
            : '在网站根目录放置 /.well-known/aiseo-verify.txt ，文件内容为 '.$token;
        $row = SiteVerification::query()->create([
            'site_id' => $site->id,
            'method' => $data['method'],
            'token' => $token,
            'status' => 'pending',
            'instructions' => $instructions,
        ]);

        return ApiResponse::ok($row, status: 201);
    }

    public function checkVerification(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.update', $site);
        $row = SiteVerification::query()->where('site_id', $site->id)->latest('id')->first();
        if ($row === null) {
            throw new ApiException('validation_error', '还没有验证请求');
        }
        $ok = false;
        if ($row->method === 'html_file') {
            $url = rtrim($site->url, '/').'/.well-known/aiseo-verify.txt';
            $this->ssrf->assertPublicHttpUrl($url);
            try {
                $body = Http::timeout(8)->get($url)->body();
                $ok = str_contains($body, $row->token);
            } catch (\Throwable) {
                $ok = false;
            }
        } else {
            $host = $site->normalized_host;
            $records = @dns_get_record($host, DNS_TXT) ?: [];
            foreach ($records as $record) {
                $txt = $record['txt'] ?? '';
                if (is_string($txt) && str_contains($txt, $row->token)) {
                    $ok = true;
                }
            }
        }
        if ($ok) {
            $row->forceFill(['status' => 'verified', 'verified_at' => now()])->save();
            $site->forceFill(['ownership_method' => $row->method])->save();
        }

        return ApiResponse::ok(['verified' => $ok, 'verification' => $row]);
    }
}
