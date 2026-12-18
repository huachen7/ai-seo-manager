<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Auth\SiteAuthorizer;
use App\Domain\WordPress\WordPressAutomation;
use App\Domain\WordPress\WordPressClient;
use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Models\SiteIntegration;
use App\Support\ApiException;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WordPressIntegrationController extends Controller
{
    public function __construct(
        private readonly SiteAuthorizer $auth,
        private readonly WordPressAutomation $wordpress,
    ) {}

    public function show(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.update', $site);
        $row = SiteIntegration::query()->where('site_id', $site->id)->first();

        return ApiResponse::ok($this->serialize($row, $site));
    }

    public function update(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.update', $site);
        $data = $request->validate([
            'base_url' => ['nullable', 'url', 'max:500'],
            'username' => ['nullable', 'string', 'max:120'],
            'app_password' => ['nullable', 'string', 'max:255'],
            'enabled' => ['sometimes', 'boolean'],
            'auto_apply_low_risk' => ['sometimes', 'boolean'],
            'auto_publish' => ['sometimes', 'boolean'],
            'auto_internal_links' => ['sometimes', 'boolean'],
            'auto_schema' => ['sometimes', 'boolean'],
            'auto_submit_index' => ['sometimes', 'boolean'],
            'indexnow_key' => ['nullable', 'string', 'max:128'],
        ]);
        if (array_key_exists('app_password', $data) && $data['app_password'] === '') {
            unset($data['app_password']);
        }
        if (filled($data['base_url'] ?? null)) {
            $data['base_url'] = rtrim((string) $data['base_url'], '/');
        }

        $row = SiteIntegration::query()->firstOrNew(['site_id' => $site->id]);
        $row->fill(['provider' => 'wordpress'] + $data);
        if ($row->enabled && ! $row->isConfigured()) {
            throw new ApiException('validation_error', '启用前请填写站点地址、用户名和应用密码');
        }
        $row->save();

        return ApiResponse::ok($this->serialize($row->refresh(), $site));
    }

    public function test(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.update', $site);
        $row = SiteIntegration::query()->where('site_id', $site->id)->first();
        if ($row === null || ! $row->isConfigured()) {
            throw new ApiException('wordpress_not_configured', '请先填写并保存 WordPress 连接信息', 409);
        }
        try {
            $result = (new WordPressClient($row))->test();
        } catch (\Throwable $e) {
            $row->forceFill(['status' => 'error', 'last_checked_at' => now()])->save();
            throw $e;
        }
        $row->forceFill(['status' => 'connected', 'last_checked_at' => now()])->save();

        return ApiResponse::ok($result + ['status' => 'connected']);
    }

    public function submitIndex(Request $request, Site $site): JsonResponse
    {
        $this->auth->authorize($request->user(), 'sites.update', $site);
        $data = $request->validate(['url' => ['required', 'url', 'max:1000']]);
        $row = SiteIntegration::query()->where('site_id', $site->id)->first();
        if ($row === null) {
            throw new ApiException('wordpress_not_configured', '尚未配置 WordPress 集成', 409);
        }

        return ApiResponse::ok($this->wordpress->submitIndex($row, $data['url']));
    }

    /** @return array<string, mixed> */
    private function serialize(?SiteIntegration $row, Site $site): array
    {
        return [
            'provider' => 'wordpress',
            'base_url' => $row?->base_url,
            'username' => $row?->username,
            'app_password_set' => $row !== null && filled($row->app_password),
            'enabled' => (bool) ($row?->enabled ?? false),
            'auto_apply_low_risk' => (bool) ($row?->auto_apply_low_risk ?? false),
            'auto_publish' => (bool) ($row?->auto_publish ?? false),
            'auto_internal_links' => (bool) ($row?->auto_internal_links ?? true),
            'auto_schema' => (bool) ($row?->auto_schema ?? true),
            'auto_submit_index' => (bool) ($row?->auto_submit_index ?? false),
            'indexnow_key' => $row?->indexnow_key,
            'status' => $row?->status ?? 'unconfigured',
            'last_checked_at' => $row?->last_checked_at,
            'configured' => $row?->isConfigured() ?? false,
            'site_url' => $site->url,
        ];
    }
}
