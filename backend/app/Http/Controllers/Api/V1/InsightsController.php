<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Auth\SiteAuthorizer;
use App\Domain\Gsc\GscTokenVault;
use App\Domain\Growth\CompetitorAnalyzer;
use App\Domain\Growth\PageSpeedClient;
use App\Http\Controllers\Controller;
use App\Models\Competitor;
use App\Models\Page;
use App\Models\RankingKeyword;
use App\Models\Site;
use App\Support\ApiException;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class InsightsController extends Controller
{
    public function __construct(
        private readonly SiteAuthorizer $auth,
        private readonly CompetitorAnalyzer $competitors,
    ) {}

    public function competitors(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);
        $pages = Page::query()->where('site_id', $site->id);

        return ApiResponse::ok([
            'competitors' => Competitor::query()->where('site_id', $site->id)->orderByDesc('last_checked_at')->get(),
            'own' => [
                'pages' => (clone $pages)->count(),
                'with_title' => (clone $pages)->whereNotNull('title')->where('title', '!=', '')->count(),
                'with_description' => (clone $pages)->whereNotNull('meta_description')->where('meta_description', '!=', '')->count(),
                'with_schema' => (clone $pages)->whereNotNull('schema_raw')->count(),
            ],
        ]);
    }

    public function addCompetitor(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.update', $site);
        $data = $request->validate([
            'url' => ['required', 'url', 'max:500'],
            'label' => ['nullable', 'string', 'max:120'],
        ]);
        $row = $this->competitors->analyze($site, $data['url'], $data['label'] ?? null);

        return ApiResponse::ok($row, status: 201);
    }

    public function refreshCompetitor(Request $request, Site $site, Competitor $competitor): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.update', $site);
        $this->assertSameSite($site, $competitor);

        return ApiResponse::ok($this->competitors->analyze($site, $competitor->url, $competitor->label));
    }

    public function deleteCompetitor(Request $request, Site $site, Competitor $competitor): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.update', $site);
        $this->assertSameSite($site, $competitor);
        $competitor->delete();

        return ApiResponse::ok(['deleted' => true]);
    }

    public function backlinks(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);
        $pages = Page::query()->where('site_id', $site->id)->whereNotNull('external_links')->get(['url', 'external_links']);
        $links = [];
        $domains = [];
        foreach ($pages as $page) {
            foreach ((array) $page->external_links as $link) {
                $target = is_array($link) ? ($link['url'] ?? $link['href'] ?? null) : (is_string($link) ? $link : null);
                if (! is_string($target) || $target === '') {
                    continue;
                }
                $host = strtolower((string) (parse_url($target, PHP_URL_HOST) ?: ''));
                if ($host === '') {
                    continue;
                }
                $links[] = ['from' => $page->url, 'to' => $target, 'domain' => $host];
                $domains[$host] = ($domains[$host] ?? 0) + 1;
            }
        }
        arsort($domains);
        $domainRows = [];
        foreach ($domains as $domain => $count) {
            $domainRows[] = ['domain' => $domain, 'count' => $count];
        }

        return ApiResponse::ok([
            'total' => count($links),
            'domains' => $domainRows,
            'links' => array_slice($links, 0, 300),
            'note' => '外链来自本站爬虫抓到的出站链接，不代表第三方权威外链数据。',
        ]);
    }

    public function pageSpeed(Request $request, Site $site, PageSpeedClient $client): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);
        $data = $request->validate([
            'url' => ['nullable', 'url', 'max:1000'],
            'strategy' => ['nullable', 'in:mobile,desktop'],
        ]);
        $url = $data['url'] ?? $site->url;

        return ApiResponse::ok($client->run($url, $data['strategy'] ?? 'mobile'), [
            'note' => '分数来自 Google PageSpeed Insights 实时检测。',
        ]);
    }

    public function ga4(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);
        $settings = $site->settings()->firstOrCreate(['site_id' => $site->id]);

        return ApiResponse::ok([
            'property_id' => $settings->ga4_property_id,
            'google_connected' => $site->gsc_status === 'connected',
            'configured' => filled($settings->ga4_property_id),
            'note' => '需要 Google Analytics 只读授权。若授权不含 Analytics 权限，请重新授权 Google 账号。',
        ]);
    }

    public function saveGa4(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.update', $site);
        $data = $request->validate(['property_id' => ['nullable', 'string', 'max:64']]);
        $settings = $site->settings()->firstOrCreate(['site_id' => $site->id]);
        $settings->forceFill(['ga4_property_id' => $data['property_id'] ?: null])->save();

        return $this->ga4($request, $site);
    }

    public function ga4Report(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);
        $settings = $site->settings()->firstOrCreate(['site_id' => $site->id]);
        $propertyId = (string) $settings->ga4_property_id;
        if ($propertyId === '') {
            throw new ApiException('ga4_not_configured', '请先填写 GA4 Property ID', 409);
        }
        try {
            $token = app(GscTokenVault::class)->requireActivePlaintext($site);
        } catch (ApiException) {
            throw new ApiException('ga4_authorization_required', '请先在「搜索表现」中连接 Google 账号', 409);
        }
        $response = Http::withToken($token)->timeout(20)->post(
            'https://analyticsdata.googleapis.com/v1beta/properties/'.$propertyId.':runReport',
            [
                'dateRanges' => [['startDate' => '28daysAgo', 'endDate' => 'today']],
                'metrics' => [['name' => 'sessions'], ['name' => 'totalUsers'], ['name' => 'screenPageViews']],
            ],
        );
        if (! $response->successful()) {
            $message = $response->json('error.message');
            if ($response->status() === 403) {
                throw new ApiException('ga4_scope_missing', '当前 Google 授权不含 Analytics 权限，请重新授权。', 403);
            }
            throw new ApiException(
                'ga4_failed',
                is_string($message) && $message !== '' ? $message : 'GA4 查询失败（HTTP '.$response->status().'）',
                422,
            );
        }

        return ApiResponse::ok([
            'rows' => $response->json('rows') ?? [],
            'metric_headers' => $response->json('metricHeaders') ?? [],
            'fetched_at' => now()->toIso8601String(),
        ]);
    }

    public function serp(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);
        $settings = $site->settings()->firstOrCreate(['site_id' => $site->id]);

        return ApiResponse::ok([
            'provider' => $settings->serp_provider ?: 'google_custom_search',
            'has_key' => filled($settings->serp_api_key),
            'cx' => $settings->serp_cx,
            'configured' => filled($settings->serp_api_key) && filled($settings->serp_cx),
            'keywords' => RankingKeyword::query()->where('site_id', $site->id)->get(['keyword', 'country', 'device']),
            'note' => '使用 Google Custom Search JSON API。需要在 Google Cloud 开启 API 并提供 Key 与搜索引擎 CX。',
        ]);
    }

    public function saveSerp(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.update', $site);
        $data = $request->validate([
            'provider' => ['nullable', 'in:google_custom_search'],
            'api_key' => ['nullable', 'string', 'max:255'],
            'cx' => ['nullable', 'string', 'max:64'],
        ]);
        $settings = $site->settings()->firstOrCreate(['site_id' => $site->id]);
        $fill = [
            'serp_provider' => $data['provider'] ?? 'google_custom_search',
            'serp_cx' => $data['cx'] ?? null,
        ];
        if (filled($data['api_key'] ?? null)) {
            $fill['serp_api_key'] = $data['api_key'];
        }
        $settings->forceFill($fill)->save();

        return $this->serp($request, $site);
    }

    public function serpQuery(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.view', $site);
        $data = $request->validate(['q' => ['required', 'string', 'max:120']]);
        $settings = $site->settings()->firstOrCreate(['site_id' => $site->id]);
        if (! filled($settings->serp_api_key) || ! filled($settings->serp_cx)) {
            throw new ApiException('serp_not_configured', '请先填写 Google Custom Search API Key 与 CX', 409);
        }
        $response = Http::timeout(20)->get('https://www.googleapis.com/customsearch/v1', [
            'key' => $settings->serp_api_key,
            'cx' => $settings->serp_cx,
            'q' => $data['q'],
            'num' => 10,
        ]);
        if (! $response->successful()) {
            $message = $response->json('error.message');
            throw new ApiException(
                'serp_failed',
                is_string($message) && $message !== '' ? $message : 'SERP 查询失败（HTTP '.$response->status().'）',
                422,
            );
        }
        $items = [];
        foreach ((array) ($response->json('items') ?? []) as $item) {
            $items[] = [
                'title' => (string) ($item['title'] ?? ''),
                'link' => (string) ($item['link'] ?? ''),
                'snippet' => (string) ($item['snippet'] ?? ''),
            ];
        }

        return ApiResponse::ok(['query' => $data['q'], 'items' => $items]);
    }

    private function assertSameSite(Site $site, Competitor $competitor): void
    {
        if ((int) $competitor->site_id !== (int) $site->id) {
            throw new ApiException('forbidden_site', '竞品不属于该站点', 403);
        }
    }
}
