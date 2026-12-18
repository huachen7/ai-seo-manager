<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Auth\SiteAuthorizer;
use App\Domain\Gsc\GscSyncService;
use App\Domain\Gsc\GscTokenVault;
use App\Domain\Gsc\GoogleGscClient;
use App\Domain\Keywords\OpportunityService;
use App\Http\Controllers\Controller;
use App\Models\GscAccount;
use App\Models\GscDataRetentionJob;
use App\Models\GscOauthToken;
use App\Models\GscProperty;
use App\Models\GscSearchAnalytic;
use App\Models\GscSyncLog;
use App\Models\Site;
use App\Support\ApiException;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GscController extends Controller
{
    public function __construct(
        private readonly SiteAuthorizer $auth,
        private readonly GscTokenVault $vault,
        private readonly GscSyncService $sync,
        private readonly OpportunityService $opportunities,
    ) {}

    public function status(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);
        $log = GscSyncLog::query()->where('site_id', $site->id)->latest('id')->first();

        return ApiResponse::ok([
            'gsc_status' => $site->gsc_status,
            'demo' => (bool) $site->gsc_demo,
            'property' => $site->gscProperty,
            'latest_sync' => $log,
            'disclaimer' => 'Search Console 不是完整关键词全集。GSC 未见 ≠ 无需求。平均排名不是实时 SERP。',
            'oauth_configured' => ! blank(config('aiseo.google_client_id')),
            'scope' => config('aiseo.google_scopes'),
        ]);
    }

    public function properties(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'gsc.bind', $site);
        if (blank(config('aiseo.google_client_id'))) {
            return ApiResponse::ok([
                'configured' => false,
                'properties' => [],
                'message' => '未配置 Google OAuth 客户端，无法读取 Search Console Property。',
            ]);
        }

        $list = app(GoogleGscClient::class)->listSites($site);
        $bound = $site->gscProperty?->property_uri;

        return ApiResponse::ok([
            'configured' => true,
            'bound' => $bound,
            'properties' => array_map(fn (array $item) => [
                'property_uri' => $item['site_url'],
                'property_type' => str_starts_with($item['site_url'], 'sc-domain:') ? 'domain' : 'url_prefix',
                'permission_level' => $item['permission_level'],
                'is_bound' => $bound !== null && $bound === $item['site_url'],
            ], $list),
        ]);
    }

    public function bindProperty(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'gsc.bind', $site);
        $data = $request->validate([
            'property_uri' => ['required', 'string', 'max:300'],
        ]);
        $token = GscOauthToken::query()
            ->where('site_id', $site->id)
            ->where('status', 'active')
            ->first();
        if ($token === null) {
            throw new ApiException('gsc_not_connected', '请先完成 Google 授权，再绑定 Property', 409);
        }
        $propertyUri = $data['property_uri'];
        $property = GscProperty::query()->updateOrCreate(
            ['site_id' => $site->id, 'property_uri' => $propertyUri],
            [
                'gsc_account_id' => $token->gsc_account_id,
                'property_type' => str_starts_with($propertyUri, 'sc-domain:') ? 'domain' : 'url_prefix',
                'status' => 'bound',
                'is_demo' => false,
                'bound_at' => now(),
                'unbound_at' => null,
            ],
        );
        $site->forceFill([
            'gsc_property_id' => $property->id,
            'gsc_status' => 'connected',
            'gsc_demo' => false,
            'ownership_method' => 'gsc_property',
        ])->save();

        $log = null;
        try {
            $log = $this->sync->sync($site->fresh('settings'));
            $this->opportunities->refresh($site->fresh('settings'));
        } catch (ApiException $e) {
            return ApiResponse::ok([
                'property' => $property,
                'sync' => null,
                'warning' => $e->getMessage(),
            ]);
        }

        return ApiResponse::ok(['property' => $property, 'sync' => $log]);
    }

    public function unbind(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'gsc.unbind', $site);
        $job = $this->vault->destroyForSite($site, $request->user());

        return ApiResponse::ok(['retention' => $job, 'gsc_status' => $site->fresh()->gsc_status]);
    }

    public function syncNow(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'gsc.bind', $site);
        $log = $this->sync->sync($site, $request->boolean('simulate_truncation'));
        $this->opportunities->refresh($site);

        return ApiResponse::ok($log);
    }

    public function analytics(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);
        $rows = GscSearchAnalytic::query()
            ->where('site_id', $site->id)
            ->select('date', DB::raw('sum(clicks) as clicks'), DB::raw('sum(impressions) as impressions'))
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        return ApiResponse::ok([
            'series' => $rows,
            'demo' => (bool) $site->gsc_demo,
            'position_kind' => 'gsc_average_position',
            'disclaimer' => '曲线来自已入库的 GSC 日汇总。平均排名不是实时 SERP。数据通常延迟 2～3 天，后续同步会 upsert 修正。',
        ]);
    }

    public function queries(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);
        $rows = GscSearchAnalytic::query()
            ->where('site_id', $site->id)
            ->select(
                'query',
                'page',
                DB::raw('sum(clicks) as clicks'),
                DB::raw('sum(impressions) as impressions'),
                DB::raw('sum(position * impressions) / nullif(sum(impressions),0) as position'),
                DB::raw('max(revision_count) as revision_count'),
                DB::raw('max(is_demo) as is_demo'),
            )
            ->groupBy('query', 'page')
            ->orderByDesc('impressions')
            ->limit(100)
            ->get()
            ->map(function ($row) {
                $impr = (int) $row->impressions;
                $clicks = (int) $row->clicks;
                $row->ctr = $impr > 0 ? round($clicks / $impr, 4) : null;
                $row->position = $row->position !== null ? round((float) $row->position, 2) : null;
                $row->search_volume = null;
                $row->volume_status = 'unknown';
                $row->position_kind = 'gsc_average_position';

                return $row;
            });

        return ApiResponse::ok($rows, [
            'note' => '当前列表只是 GSC 可见查询。库中没有的词不等于没有搜索需求。搜索量未接入，显示为未知。',
        ]);
    }

    public function syncLogs(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);

        return ApiResponse::ok(GscSyncLog::query()->where('site_id', $site->id)->latest('id')->limit(20)->get());
    }

    public function retention(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);

        return ApiResponse::ok(GscDataRetentionJob::query()->where('site_id', $site->id)->latest('id')->get());
    }

    public function runRetention(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'gsc.unbind', $site);
        $job = GscDataRetentionJob::query()->where('site_id', $site->id)->latest('id')->first();
        if ($job === null) {
            throw new ApiException('validation_error', '没有清理任务');
        }
        if ($request->boolean('simulate_due')) {
            $job->purge_after = now()->subMinute();
            $job->save();
        }
        if ($job->purge_after !== null && now()->lt($job->purge_after)) {
            return ApiResponse::ok([
                'job' => $job,
                'message' => '仍在保留期内。历史搜索数据将于 '.$job->purge_after->toDateString().' 清理。',
            ]);
        }
        $deleted = GscSearchAnalytic::query()->where('site_id', $site->id)->delete();
        $job->forceFill([
            'status' => 'completed',
            'rows_deleted' => $deleted,
            'started_at' => now(),
            'finished_at' => now(),
            'audit_note' => '保留期已到，搜索明细已删除。Token 此前已销毁，未再调用 Google。',
        ])->save();

        return ApiResponse::ok($job);
    }
}
